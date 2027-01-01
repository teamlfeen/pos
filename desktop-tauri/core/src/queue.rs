//! نسخة احتياطية لفواتير البيع دون اتصال: نقطة البيع تحفظ طابورها في localStorage وتنسخه هنا إلى ملف في مجلد
//! بيانات التطبيق. الملف يبقى بعد مسح التخزين أو إلغاء الربط، وتُستعاد منه الفواتير إن فرغ التخزين المحلي.
//! الخادم يرفض تكرار الفاتورة نفسها (client_uuid)، فالاستعادة آمنة. اسم الملف كما في Electron، فتنتقل ملفاته كما هي.

use std::fs;
use std::io::Write;
use std::path::{Path, PathBuf};

use sha2::{Digest, Sha256};

pub const MAX_BYTES: usize = 20 * 1024 * 1024;

/// pos.queue.<رقم الصندوق>
pub fn valid_key(key: &str) -> bool {
    key.strip_prefix("pos.queue.").is_some_and(|n| (1..=10).contains(&n.len()) && n.bytes().all(|b| b.is_ascii_digit()))
}

pub fn file_name(origin: &str, key: &str) -> String {
    let h = Sha256::digest(format!("{origin}|{key}").as_bytes());
    let hex: String = h.iter().map(|b| format!("{b:02x}")).collect();
    format!("{}.json", &hex[..24])
}

/// يكتب الطابور كاملًا أو لا شيء (ملف مؤقت ثم إعادة تسمية)، والطابور الفارغ يحذف الملف
pub fn save(dir: &Path, origin: &str, key: &str, json: &str) -> std::io::Result<()> {
    if !valid_key(key) || json.len() > MAX_BYTES {
        return Err(std::io::Error::new(std::io::ErrorKind::InvalidInput, "queue"));
    }
    fs::create_dir_all(dir)?;
    let f = dir.join(file_name(origin, key));
    if json.trim() == "[]" {
        return match fs::remove_file(&f) {
            Err(e) if e.kind() != std::io::ErrorKind::NotFound => Err(e),
            _ => Ok(()),
        };
    }
    let tmp = f.with_extension("json.tmp");
    {
        let mut o = fs::OpenOptions::new();
        o.write(true).create(true).truncate(true);
        #[cfg(unix)]
        std::os::unix::fs::OpenOptionsExt::mode(&mut o, 0o600);
        let mut w = o.open(&tmp)?;
        w.write_all(json.as_bytes())?;
        w.sync_all()?; // على القرص قبل إعادة التسمية: انقطاع الكهرباء لا يترك ملفًا ناقصًا
    }
    fs::rename(&tmp, &f)
}

pub fn load(dir: &Path, origin: &str, key: &str) -> Option<String> {
    valid_key(key).then(|| fs::read_to_string(dir.join(file_name(origin, key))).ok()).flatten()
}

/// عدد الفواتير المحفوظة على الجهاز ولم تصل للخادم (كل الصناديق)
pub fn pending(dir: &Path) -> usize {
    let Ok(rd) = fs::read_dir(dir) else { return 0 };
    rd.flatten()
        .map(|e| e.path())
        .filter(|p| p.extension().is_some_and(|x| x == "json"))
        .filter_map(|p| fs::read_to_string(p).ok())
        .filter_map(|s| serde_json::from_str::<serde_json::Value>(&s).ok())
        .map(|v| v.as_array().map_or(0, Vec::len))
        .sum()
}

/// ينسخ ملفات الطابور من مجلد Electron (الانتقال)، دون الكتابة فوق ملف أحدث موجود
pub fn import(from: &Path, to: &Path) -> usize {
    let Ok(rd) = fs::read_dir(from) else { return 0 };
    let _ = fs::create_dir_all(to);
    rd.flatten()
        .map(|e| e.path())
        .filter(|p| p.extension().is_some_and(|x| x == "json"))
        .filter(|p| {
            let dst: PathBuf = to.join(p.file_name().unwrap_or_default());
            !dst.exists() && fs::copy(p, dst).is_ok()
        })
        .count()
}

#[cfg(test)]
mod tests {
    use super::*;

    fn tmp(name: &str) -> PathBuf {
        let d = std::env::temp_dir().join(format!("lfeen-q-{name}-{}", std::process::id()));
        let _ = fs::remove_dir_all(&d);
        d
    }

    #[test]
    fn the_file_name_matches_the_electron_app() {
        // node -e "crypto.createHash('sha256').update('https://pos.lfeen.com|pos.queue.3').digest('hex').slice(0,24)"
        assert_eq!(file_name("https://pos.lfeen.com", "pos.queue.3"), "e50eb4e4b895de3ad90cbd23.json");
        assert_ne!(file_name("https://pos.lfeen.com", "pos.queue.3"), file_name("https://pos.lfeen.com", "pos.queue.4"));
    }

    #[test]
    fn only_register_queues_are_saved_and_an_empty_queue_removes_the_file() {
        let d = tmp("save");
        let o = "https://pos.lfeen.com";
        assert!(valid_key("pos.queue.12") && !valid_key("pos.queue.") && !valid_key("pos.queue.1/../x") && !valid_key("other"));
        assert!(save(&d, o, "../evil", "[1]").is_err());
        save(&d, o, "pos.queue.1", r#"[{"uuid":"a"},{"uuid":"b"}]"#).unwrap();
        save(&d, o, "pos.queue.2", r#"[{"uuid":"c"}]"#).unwrap();
        assert_eq!(pending(&d), 3);
        assert_eq!(load(&d, o, "pos.queue.2").as_deref(), Some(r#"[{"uuid":"c"}]"#));
        assert_eq!(load(&d, "https://other.test", "pos.queue.2"), None); // خادم آخر لا يرى طابور هذا
        save(&d, o, "pos.queue.1", "[]").unwrap();
        assert_eq!(pending(&d), 1);
        save(&d, o, "pos.queue.9", "[]").unwrap(); // حذف ملف غير موجود لا يفشل
        assert!(fs::read_dir(&d).unwrap().flatten().all(|e| !e.file_name().to_string_lossy().ends_with(".tmp")));
        fs::remove_dir_all(&d).unwrap();
    }

    #[test]
    fn electron_queue_files_are_imported_without_overwriting() {
        let (a, b) = (tmp("from"), tmp("to"));
        fs::create_dir_all(&a).unwrap();
        fs::create_dir_all(&b).unwrap();
        fs::write(a.join("x.json"), "[1]").unwrap();
        fs::write(a.join("y.json"), "[2]").unwrap();
        fs::write(b.join("y.json"), "[3,4]").unwrap();
        assert_eq!(import(&a, &b), 1);
        assert_eq!(pending(&b), 3);
        fs::remove_dir_all(&a).unwrap();
        fs::remove_dir_all(&b).unwrap();
    }
}
