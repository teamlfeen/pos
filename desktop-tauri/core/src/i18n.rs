//! نصوص التطبيق بالعربية والإنجليزية (نُقلت من i18n.js). اللغة من لغة النظام (العربية لأي لغة تبدأ بـ ar)،
//! ويغيّرها المستخدم من القائمة.

use std::sync::OnceLock;

use serde_json::{Map, Value};

const JSON: &str = include_str!("i18n.json");

fn dict() -> &'static Map<String, Value> {
    static D: OnceLock<Map<String, Value>> = OnceLock::new();
    D.get_or_init(|| serde_json::from_str::<Value>(JSON).ok().and_then(|v| v.as_object().cloned()).unwrap_or_default())
}

pub fn pick(locale: &str) -> &'static str {
    if locale.to_lowercase().starts_with("ar") { "ar" } else { "en" }
}

pub fn lang(l: &str) -> &'static str {
    if l == "en" { "en" } else { "ar" }
}

/// كل نصوص لغة (للشاشات المحلية)
pub fn strings(lang: &str) -> Value {
    dict().get(lang).or_else(|| dict().get("ar")).cloned().unwrap_or(Value::Null)
}

pub fn t(lang: &str, key: &str) -> String {
    tv(lang, key, &[])
}

/// النص مع استبدال :name بقيمته
pub fn tv(lang: &str, key: &str, vars: &[(&str, &str)]) -> String {
    let get = |l: &str| dict().get(l).and_then(|m| m.get(key)).and_then(Value::as_str);
    let mut s = get(lang).or_else(|| get("ar")).unwrap_or(key).to_string();
    for (k, v) in vars {
        s = s.replace(&format!(":{k}"), v);
    }
    s
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn both_languages_have_the_same_keys_and_placeholders_are_filled() {
        let (ar, en) = (strings("ar"), strings("en"));
        let keys = |v: &Value| v.as_object().unwrap().keys().cloned().collect::<Vec<_>>();
        assert_eq!(keys(&ar), keys(&en));
        assert!(keys(&ar).len() > 80);
        assert_eq!(tv("en", "updateTitle", &[("v", "2.0.0")]), "Version 2.0.0 is ready to install");
        assert_eq!(t("xx", "appName"), "لفين نقطة البيع");
        assert_eq!(t("en", "missing-key"), "missing-key");
        assert_eq!((pick("ar-SA"), pick("en-US"), pick("")), ("ar", "en", "en"));
    }
}
