//! إعدادات النسخة (config.json في مجلد بيانات التطبيق) والانتقال من نسخة Electron (1.2.x).
//! عند أول تشغيل بعد التحديث تُقرأ إعدادات Electron: الخادم، ومعرّف الجهاز (فيبقى صف الجهاز نفسه في الخادم)،
//! والطابعات، والطباعة الصامتة، واللغة، وآخر صندوق. رمز الترخيص لا يُنقل: جلسة الدخول لا تنتقل بين محرّكي الويب،
//! وبعد أول دخول تربط صفحة الربط الجهاز نفسه تلقائيًا (ويُبطل رمزه القديم)، وفواتير الجهاز تُنقل من ملفاتها.

use serde::{Deserialize, Serialize};
use serde_json::Value;

pub const DEFAULT_SERVER: &str = "https://pos.lfeen.com";

#[derive(Debug, Clone, Default, PartialEq, Serialize, Deserialize)]
#[serde(rename_all = "camelCase", default)]
pub struct Config {
    pub server: String,
    pub device_id: String,
    pub silent: bool,
    pub lang: Option<String>,
    pub last_ok: Option<i64>,
    pub offline_hours: Option<f64>,
    pub store: Option<String>,
    pub last_pos: Option<String>,
    pub receipt_printer: Option<String>,
    pub kitchen_printer: Option<String>,
    /// انتقلت من Electron ولم يُدخل بعد: تظهر شاشة شرح قبل صفحة الدخول
    pub migrated: bool,
}

impl Config {
    /// إعدادات محفوظة أو جديدة، بقيم افتراضية لما ينقص
    pub fn parse(json: Option<&str>, new_device_id: impl FnOnce() -> String) -> Config {
        let v: Value = json.and_then(|s| serde_json::from_str(s).ok()).unwrap_or(Value::Null);
        let mut c: Config = serde_json::from_value(v.clone()).unwrap_or_default();
        if v.get("silent").is_none() {
            c.silent = true;
        }
        if c.server.is_empty() {
            c.server = DEFAULT_SERVER.into();
        }
        if c.device_id.is_empty() {
            c.device_id = new_device_id();
        }
        c
    }

    /// إعدادات نسخة Electron (المفاتيح نفسها بأسماء camelCase)، دون الرمز وآخر تحقق
    pub fn from_electron(json: &str) -> Option<Config> {
        let v: Value = serde_json::from_str(json).ok()?;
        let s = |k: &str| v.get(k).and_then(Value::as_str).filter(|x| !x.is_empty()).map(str::to_owned);
        let device_id = s("deviceId")?;
        let valid_id = device_id.len() <= 64 && device_id.bytes().all(|b| b.is_ascii_alphanumeric() || b == b'-');
        if !valid_id {
            return None;
        }
        let server = s("server").and_then(|x| crate::nav::server_origin(&x)).unwrap_or_else(|| DEFAULT_SERVER.into());
        let last_pos = s("lastPos").filter(|p| crate::nav::last_pos(&server, p).as_deref() == Some(p.as_str()));
        Some(Config {
            device_id,
            silent: v.get("silent").and_then(Value::as_bool).unwrap_or(true),
            lang: s("lang").filter(|l| l == "ar" || l == "en"),
            store: s("store"),
            last_pos,
            receipt_printer: s("receiptPrinter"),
            kitchen_printer: s("kitchenPrinter"),
            offline_hours: v.get("offlineHours").and_then(Value::as_f64),
            migrated: v.get("licenseEnc").or(v.get("license")).is_some(),
            server,
            last_ok: None,
        })
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn a_new_install_gets_defaults_and_a_device_id() {
        let c = Config::parse(None, || "dev-1".into());
        assert_eq!((c.server.as_str(), c.device_id.as_str(), c.silent), (DEFAULT_SERVER, "dev-1", true));
        let c = Config::parse(Some(r#"{"server":"https://x.sa","deviceId":"d","silent":false,"lastOk":5}"#), || unreachable!());
        assert_eq!((c.server.as_str(), c.device_id.as_str(), c.silent, c.last_ok), ("https://x.sa", "d", false, Some(5)));
    }

    #[test]
    fn electron_settings_move_without_the_token() {
        let old = r#"{"server":"https://pos.lfeen.com","deviceId":"6f1c2c1e-0b7a-4c1e-9d3a-111111111111","silent":true,
            "licenseEnc":"djEw...","lastOk":1796547600000,"offlineHours":72,"store":"مقهى حبة","lang":"ar",
            "lastPos":"https://pos.lfeen.com/pos?register=7","receiptPrinter":"XP-80C","kitchenPrinter":null}"#;
        let c = Config::from_electron(old).unwrap();
        assert_eq!(c.device_id, "6f1c2c1e-0b7a-4c1e-9d3a-111111111111");
        assert_eq!(c.last_pos.as_deref(), Some("https://pos.lfeen.com/pos?register=7"));
        assert_eq!((c.receipt_printer.as_deref(), c.kitchen_printer, c.lang.as_deref()), (Some("XP-80C"), None, Some("ar")));
        assert_eq!((c.last_ok, c.migrated), (None, true));
        // قيم غير صالحة لا تنتقل
        assert!(Config::from_electron(r#"{"deviceId":"../../x"}"#).is_none());
        assert!(Config::from_electron("not json").is_none());
        let c = Config::from_electron(r#"{"deviceId":"abc","server":"http://evil.test","lastPos":"https://evil.test/pos?register=1"}"#).unwrap();
        assert_eq!((c.server.as_str(), c.last_pos, c.migrated), (DEFAULT_SERVER, None, false));
    }
}
