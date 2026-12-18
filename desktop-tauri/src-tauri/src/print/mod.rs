//! الطباعة: window.print في أي صفحة أو إطار من البوابة يصل هنا (bridge.js). الصفحة تُطبع مباشرة، والإطار المخفي
//! (إيصال أو تذكرة مطبخ تطبع نفسها) يُحمَّل في نافذة مخفية ويُقاس فيها ثم يُطبع على طابعة دوره دون نافذة الطباعة،
//! بمقاس data-print-page (حراري 80 أو 58 ملم بطول المحتوى) أو بمقاس الطابعة الافتراضي (A4 وغيره).
//! المنصة: WebView2 PrintAsync في ويندوز، وNSPrintOperation في ماك. وأوامر ESC/POS خام (الدرج) عبر مخزن الطباعة.

use std::time::Duration;

use lfeen_core::printing::{self, PrintJob, Printer, Role};
use serde_json::json;
use tauri::{AppHandle, Url, Webview};

use crate::{log, shared};

#[cfg(target_os = "macos")]
mod macos;
#[cfg(target_os = "macos")]
use macos as platform;
#[cfg(windows)]
mod windows;
#[cfg(windows)]
use windows as platform;

/// الفحص الآلي فقط: طابعات وهمية بدل طابعات الجهاز (LFEEN_POS_FAKE_PRINTERS='[{"name":"…"}]')
fn fake_printers() -> Option<Vec<Printer>> {
    let raw = std::env::var("LFEEN_POS_FAKE_PRINTERS").ok()?;
    let v: Vec<serde_json::Value> = serde_json::from_str(&raw).ok()?;
    Some(
        v.iter()
            .filter_map(|p| {
                let name = p.get("name")?.as_str()?;
                Some(Printer {
                    name: name.into(),
                    display_name: p.get("displayName").and_then(|x| x.as_str()).unwrap_or(name).into(),
                    model: p.get("model").and_then(|x| x.as_str()).unwrap_or("").into(),
                    is_default: p.get("isDefault").and_then(|x| x.as_bool()).unwrap_or(false),
                })
            })
            .collect(),
    )
}

pub fn list() -> Vec<Printer> {
    if let Some(f) = fake_printers().filter(|_| std::env::var("LFEEN_POS_PRINT_DRYRUN").as_deref() == Ok("1")) {
        return f;
    }
    platform::list()
}

pub fn refresh_printers(app: &AppHandle) {
    let list = list();
    *shared(app).printers.lock().unwrap() = list;
}

fn role_of(url: &str) -> Role {
    Url::parse(url).map(|u| printing::role_of(u.path())).unwrap_or(Role::Receipt)
}

/// اسم العرض للطابعة (ماك يطبع بالاسم الظاهر، وCUPS بالاسم الداخلي)
fn display_of(app: &AppHandle, name: &str) -> String {
    shared(app).printers.lock().unwrap().iter().find(|p| p.name == name).map(|p| p.label().to_string()).unwrap_or_else(|| name.into())
}

/// يطبع الصفحة نفسها. «printed» أو «cancelled» (ألغى الكاشير اختيار الطابعة)
pub async fn print_webview(app: &AppHandle, webview: &Webview, url: &str, page: &str) -> Result<String, ()> {
    let s = shared(app);
    let role = role_of(url);
    let Some(printer) = crate::printer_for(app, role).await else {
        if s.dry {
            log("PRINT", json!({"url": url, "page": page, "cancelled": true}));
        }
        return Ok("cancelled".into());
    };
    let silent = s.cfg.lock().unwrap().silent;
    let job = printing::print_job(silent, printer, page);
    if s.dry {
        let size = job.page.map(|p| json!({"width_mm": p.width, "height_mm": p.height}));
        let printers: Vec<String> = s.printers.lock().unwrap().iter().map(|p| p.name.clone()).collect();
        log("PRINT", json!({"url": url, "top": !webview.label().starts_with("print-"), "page": page, "silent": job.silent, "deviceName": job.printer, "pageSize": size, "printers": printers}));
        return Ok("printed".into());
    }
    let display = job.printer.as_deref().map(|n| display_of(app, n));
    match platform::print(webview, &job, display.as_deref()).await {
        Ok(()) => Ok("printed".into()),
        Err(why) => {
            failed(app, &why);
            Err(())
        }
    }
}

/// الإطار المخفي يُحمَّل في نافذة مخفية؛ الجسر فيها يطلب print_ready بعد تحميل الخطوط وقياس الإيصال
pub fn print_url(app: &AppHandle, url: &str, _page: &str) {
    let s = shared(app);
    let label = format!("print-{}", s.seq.fetch_add(1, std::sync::atomic::Ordering::Relaxed));
    s.print_windows.lock().unwrap().insert(label.clone(), url.to_string());
    if crate::new_window(app, &label, url, false).is_err() {
        s.print_windows.lock().unwrap().remove(&label);
        return;
    }
    // يتسع لسؤال الكاشير عن الطابعة أول مرة
    let a = app.clone();
    tauri::async_runtime::spawn(async move {
        tokio::time::sleep(Duration::from_secs(180)).await;
        if shared(&a).print_windows.lock().unwrap().remove(&label).is_some() {
            if let Some(w) = tauri::Manager::get_webview_window(&a, &label) {
                let _ = w.destroy();
            }
        }
    });
}

/// صفحة اختبار الطابعة من القائمة: صفحة محلية بعرض 72 ملم تُطبع بالطريقة نفسها
pub fn test_print(app: &AppHandle, role: Role) {
    let a = app.clone();
    tauri::async_runtime::spawn(async move {
        refresh_printers(&a);
        let Some(printer) = crate::printer_for(&a, role).await else { return };
        let s = shared(&a);
        let label = format!("ptest-{}", s.seq.fetch_add(1, std::sync::atomic::Ordering::Relaxed));
        let lang = s.lang();
        let name = printer.as_deref().map(|n| display_of(&a, n)).unwrap_or_else(|| s.t("defaultPrinter"));
        let when = chrono::Local::now().format("%Y-%m-%d %H:%M").to_string();
        let mut u = Url::parse(&format!("{}/test.html", crate::local_base())).unwrap();
        u.query_pairs_mut()
            .append_pair("lang", &lang)
            .append_pair("role", if role == Role::Kitchen { "kitchen" } else { "receipt" })
            .append_pair("printer", &name)
            .append_pair("when", &when);
        s.print_windows.lock().unwrap().insert(label.clone(), printer.unwrap_or_default());
        let _ = crate::new_window(&a, &label, u.as_str(), false);
    });
}

/// صفحة الاختبار حُمّلت: تُطبع ثم تُغلق
pub fn print_test_window(app: &AppHandle, label: &str) {
    let a = app.clone();
    let label = label.to_string();
    tauri::async_runtime::spawn(async move {
        let s = shared(&a);
        let Some(printer) = s.print_windows.lock().unwrap().remove(&label) else { return };
        let Some(w) = tauri::Manager::get_webview_window(&a, &label) else { return };
        let silent = s.cfg.lock().unwrap().silent;
        let job = printing::print_job(silent, Some(printer).filter(|p| !p.is_empty()), "72x60");
        if s.dry {
            log("PRINT", json!({"test": true, "deviceName": job.printer, "silent": job.silent}));
        } else {
            let display = job.printer.as_deref().map(|n| display_of(&a, n));
            let webview: &Webview = w.as_ref();
            if let Err(why) = platform::print(webview, &job, display.as_deref()).await {
                failed(&a, &why);
            }
        }
        tokio::time::sleep(Duration::from_millis(800)).await;
        let _ = w.destroy();
    });
}

/// أوامر خام إلى طابعة الدور (فتح الدرج): تعمل على أي حرارية ESC/POS
pub async fn raw(app: &AppHandle, role: Role, bytes: Vec<u8>) -> Result<(), String> {
    let s = shared(app);
    let printer = crate::printer_for(app, role).await.ok_or("cancelled")?;
    if s.dry {
        log("RAW", json!({"deviceName": printer, "bytes": bytes.len()}));
        return Ok(());
    }
    let name = match printer {
        Some(n) => n,
        None => s.printers.lock().unwrap().iter().find(|p| p.is_default).map(|p| p.name.clone()).ok_or("no printer")?,
    };
    platform::raw(&name, &bytes).await
}

pub fn open_drawer(app: &AppHandle) {
    let a = app.clone();
    tauri::async_runtime::spawn(async move {
        if let Err(why) = raw(&a, Role::Receipt, lfeen_core::escpos::drawer_kick()).await {
            if why != "cancelled" {
                let s = shared(&a);
                crate::message(&a, &s.t("appName"), &format!("{}\n{why}", s.t("drawerFailed")), tauri_plugin_dialog::MessageDialogKind::Warning);
            }
        }
    });
}

/// فشل الطباعة (لا ورق، أو الطابعة مفصولة): تنبيه واحد بدل صمت
fn failed(app: &AppHandle, why: &str) {
    if why.is_empty() || why.to_lowercase().contains("cancel") {
        return;
    }
    let s = shared(app);
    crate::message(app, &s.t("appName"), &format!("{}\n{why}", s.t("printFailed")), tauri_plugin_dialog::MessageDialogKind::Warning);
}

#[allow(dead_code)]
pub fn job_summary(job: &PrintJob) -> String {
    format!("{:?}", job)
}
