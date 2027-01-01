//! إعدادات النسخة في مجلد بيانات التطبيق (config.json)، ورمز الترخيص في مخزن النظام الآمن (Keychain في ماك،
//! وCredential Manager في ويندوز)، وإن تعذّر ففي ملف بصلاحية المستخدم وحده. وأول تشغيل بعد نسخة Electron
//! ينقل إعداداتها وفواتيرها المحفوظة (migrate.rs).

use std::path::{Path, PathBuf};
use std::sync::Mutex;

use lfeen_core::migrate::Config;
use tauri::{AppHandle, Manager};

use crate::Shared;

const SERVICE: &str = "com.roydigi.lfeen.pos";
static CACHE: Mutex<Option<Option<String>>> = Mutex::new(None);

fn config_file(dir: &Path) -> PathBuf {
    dir.join("config.json")
}

fn token_file(dir: &Path) -> PathBuf {
    dir.join("license")
}

/// مجلد بيانات نسخة Electron (userData = <AppData>/LFEEN POS)
fn electron_dir(app: &AppHandle) -> Option<PathBuf> {
    app.path().data_dir().ok().map(|d| d.join("LFEEN POS"))
}

pub fn load(app: &AppHandle, dir: &Path) -> Config {
    let saved = std::fs::read_to_string(config_file(dir)).ok();
    let mut cfg = match saved.as_deref() {
        Some(json) => Config::parse(Some(json), new_id),
        None => migrate_from_electron(app, dir).unwrap_or_else(|| Config::parse(None, new_id)),
    };
    if let Ok(server) = std::env::var("LFEEN_POS_SERVER") {
        if let Some(o) = lfeen_core::nav::server_origin(&server) {
            cfg.server = o;
        }
    }
    cfg
}

fn new_id() -> String {
    uuid::Uuid::new_v4().to_string()
}

fn migrate_from_electron(app: &AppHandle, dir: &Path) -> Option<Config> {
    if std::env::var_os("LFEEN_POS_USERDATA").is_some() && std::env::var_os("LFEEN_POS_ELECTRON_DIR").is_none() {
        return None; // الفحص الآلي بمجلد منفصل لا يقرأ نسخة الجهاز
    }
    let old = std::env::var_os("LFEEN_POS_ELECTRON_DIR").map(PathBuf::from).or_else(|| electron_dir(app))?;
    let cfg = Config::from_electron(&std::fs::read_to_string(old.join("config.json")).ok()?)?;
    let moved = lfeen_core::queue::import(&old.join("offline-sales"), &dir.join("offline-sales"));
    crate::log("MIGRATED", serde_json::json!({"from": old, "device": cfg.device_id, "sales_files": moved}));
    Some(cfg)
}

pub fn save(s: &Shared) {
    let json = serde_json::to_string_pretty(&*s.cfg.lock().unwrap()).unwrap_or_default();
    let f = config_file(&s.data_dir);
    let tmp = f.with_extension("json.tmp");
    if write_private(&tmp, &json).is_ok() {
        let _ = std::fs::rename(tmp, f);
    }
}

fn write_private(path: &Path, text: &str) -> std::io::Result<()> {
    use std::io::Write;
    let mut o = std::fs::OpenOptions::new();
    o.write(true).create(true).truncate(true);
    #[cfg(unix)]
    std::os::unix::fs::OpenOptionsExt::mode(&mut o, 0o600);
    let mut f = o.open(path)?;
    f.write_all(text.as_bytes())?;
    f.sync_all()
}

/// الفحص الآلي (مجلد بيانات منفصل) يحفظ الرمز في ملف، فلا يلمس مخزن النظام
fn use_keyring(s: &Shared) -> bool {
    std::env::var_os("LFEEN_POS_USERDATA").is_none() && !s.dry
}

fn entry(s: &Shared) -> Option<keyring::Entry> {
    let device = s.cfg.lock().unwrap().device_id.clone();
    keyring::Entry::new(SERVICE, &device).ok()
}

pub fn get_license(s: &Shared) -> Option<String> {
    if let Some(v) = CACHE.lock().unwrap().clone() {
        return v;
    }
    let from_keyring = use_keyring(s).then(|| entry(s).and_then(|e| e.get_password().ok())).flatten();
    let v = from_keyring.or_else(|| std::fs::read_to_string(token_file(&s.data_dir)).ok().map(|t| t.trim().to_string())).filter(|t| t.len() == 48);
    *CACHE.lock().unwrap() = Some(v.clone());
    v
}

pub fn set_license(s: &Shared, token: Option<&str>) {
    *CACHE.lock().unwrap() = Some(token.map(str::to_owned));
    let file = token_file(&s.data_dir);
    match token {
        Some(t) => {
            let stored = use_keyring(s) && entry(s).is_some_and(|e| e.set_password(t).is_ok());
            if stored {
                let _ = std::fs::remove_file(&file);
            } else {
                let _ = write_private(&file, t);
            }
        }
        None => {
            if use_keyring(s) {
                if let Some(e) = entry(s) {
                    let _ = e.delete_credential();
                }
            }
            let _ = std::fs::remove_file(&file);
        }
    }
}
