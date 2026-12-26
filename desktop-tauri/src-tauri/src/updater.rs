//! التحديث التلقائي: إصدار أحدث على الخادم يُنزَّل في الخلفية برمز الجهاز، ويُتحقق من توقيعه، ثم يُسأل الكاشير مرة:
//! «ثبّت الآن» يغلق التطبيق ويثبّت ويعيد فتحه، و«لاحقًا» يثبّت عند الخروج. تعذّر التنزيل يُعاد في الفحص التالي.
//! ويندوز: المثبّت بصمت (/S --force-run). ماك: سكربت ينسخ التطبيق من dmg فوق الحالي بعد الخروج ويفتحه.

use std::path::{Path, PathBuf};

use futures_util::StreamExt;
use lfeen_core::update::{self, Rejected};
use serde_json::json;
use tauri::AppHandle;

use crate::{log, shared, VERSION};

/// المفتاح العام لتوقيع المثبّتات (ed25519). الخاص خارج المستودع: سر UPDATE_SIGNING_KEY في CI ونسخة عند حسن
pub const PUBLIC_KEY: &str = include_str!("../update-key.pub");

pub fn notify(app: &AppHandle, latest: String) {
    let s = shared(app);
    if !lfeen_core::license::newer(&latest, VERSION) || s.dry || std::env::var("LFEEN_POS_NO_UPDATE").as_deref() == Ok("1") {
        return;
    }
    {
        let mut u = s.updating.lock().unwrap();
        if *u || s.install_on_quit.lock().unwrap().is_some() {
            return;
        }
        *u = true;
    }
    let a = app.clone();
    tauri::async_runtime::spawn(async move {
        let s = shared(&a);
        let r = download(&a, &latest).await;
        *s.updating.lock().unwrap() = false;
        match r {
            Ok(file) => {
                log("UPDATE", json!({"latest": latest, "file": file}));
                *s.install_on_quit.lock().unwrap() = Some(file);
                let lang = s.lang();
                let now = crate::confirm(
                    &a,
                    &lfeen_core::i18n::tv(&lang, "updateTitle", &[("v", &latest)]),
                    &lfeen_core::i18n::tv(&lang, "updateBody", &[("v", &latest), ("cur", VERSION)]),
                    &s.t("updateNow"),
                    &s.t("later"),
                )
                .await;
                if now {
                    a.exit(0); // RunEvent::Exit يبدأ التثبيت
                }
            }
            Err(e) => log("UPDATE", json!({"latest": latest, "error": e})),
        }
    });
}

async fn download(app: &AppHandle, version: &str) -> Result<PathBuf, String> {
    let s = shared(app);
    let platform = crate::platform();
    let name = update::file_for(platform).ok_or("platform")?;
    let token = s.license().ok_or("license")?;
    let res = crate::http()
        .get(format!("{}/api/v1/desktop/update/{platform}", s.origin()))
        .bearer_auth(token)
        .header("Cache-Control", "no-store")
        .timeout(std::time::Duration::from_secs(600))
        .send()
        .await
        .map_err(|e| e.to_string())?;
    let status = res.status().as_u16();
    let served = res.headers().get("x-desktop-version").and_then(|v| v.to_str().ok()).map(str::to_owned);
    let sig = res.headers().get("x-desktop-signature").and_then(|v| v.to_str().ok()).map(str::to_owned);
    let expected = res.content_length();
    let mut body = Vec::with_capacity(expected.unwrap_or(0) as usize);
    let mut stream = res.bytes_stream();
    while let Some(chunk) = stream.next().await {
        body.extend_from_slice(&chunk.map_err(|e| e.to_string())?);
        if body.len() > 500 * 1024 * 1024 {
            return Err("too large".into());
        }
    }
    update::accept(status, served.as_deref(), version, expected, &body, sig.as_deref(), PUBLIC_KEY).map_err(|r: Rejected| format!("{r:?}"))?;
    let dir = s.data_dir.join("updates");
    let _ = std::fs::remove_dir_all(&dir); // ملفات الإصدارات السابقة لا تبقى
    std::fs::create_dir_all(&dir).map_err(|e| e.to_string())?;
    let file = dir.join(format!("{version}-{name}"));
    std::fs::write(&file, &body).map_err(|e| e.to_string())?;
    Ok(file)
}

/// يبدأ التثبيت في عملية منفصلة تعمل بعد خروج التطبيق
pub fn run_installer(app: &AppHandle) {
    let Some(file) = shared(app).install_on_quit.lock().unwrap().take() else { return };
    let _ = install(&file);
}

fn install(file: &Path) -> std::io::Result<()> {
    if cfg!(windows) {
        std::process::Command::new(file).args(["/S", "--force-run"]).spawn()?;
        return Ok(());
    }
    let exe = std::env::current_exe()?;
    let bundle = update::mac_bundle(&exe.to_string_lossy());
    let writable = bundle.as_deref().is_some_and(|b| {
        let p = Path::new(b);
        p.parent().is_some_and(|d| std::fs::metadata(d).is_ok_and(|m| !m.permissions().readonly())) && std::fs::metadata(p).is_ok_and(|m| !m.permissions().readonly())
    });
    match bundle.filter(|_| writable) {
        Some(b) => {
            let script = file.with_file_name("install.sh");
            std::fs::write(&script, update::mac_script(&file.to_string_lossy(), &b, std::process::id()))?;
            std::process::Command::new("/bin/sh").arg(script).spawn()?;
        }
        None => {
            std::process::Command::new("open").arg(file).spawn()?; // يثبّته الكاشير
        }
    }
    Ok(())
}
