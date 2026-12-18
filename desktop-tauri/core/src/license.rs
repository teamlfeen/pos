//! قرار الترخيص (نقل license.js كما هو): نتيجة فحص الخادم + آخر نجاح → ما تعرضه النسخة.
//! 200 active → التطبيق، 402 locked → شاشة القفل (دون مسح)، 410 revoked → مسح البيانات وشاشة الإلغاء،
//! تعذّر الاتصال → التطبيق ما دامت المهلة دون اتصال لم تنته، ثم شاشة «تحقق من الاتصال».

use serde_json::Value;
use url::Url;

pub const DEFAULT_OFFLINE_HOURS: f64 = 72.0;
pub const DEFAULT_CHECK_MINUTES: f64 = 30.0;
const HOUR_MS: i64 = 3_600_000;

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Kind {
    Ok,
    Locked,
    Revoked,
    Network,
}

#[derive(Debug, Clone, PartialEq)]
pub struct CheckResult {
    pub kind: Kind,
    pub body: Value,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Screen {
    App,
    Locked,
    Revoked,
    Offline,
}

impl Screen {
    pub fn name(self) -> &'static str {
        match self {
            Screen::App => "app",
            Screen::Locked => "locked",
            Screen::Revoked => "revoked",
            Screen::Offline => "offline",
        }
    }
}

#[derive(Debug, Clone, PartialEq)]
pub struct Decision {
    pub screen: Screen,
    pub wipe: bool,
    pub last_ok: Option<i64>,
    pub offline_hours: f64,
    pub check_minutes: f64,
    pub message: Option<String>,
}

/// يحوّل رد الخادم (أو خطأ الشبكة: status 0) إلى نتيجة موحّدة
pub fn classify(status: u16, body: Option<Value>) -> CheckResult {
    let body = body.unwrap_or(Value::Null);
    let kind = match status {
        200 if body.get("status").and_then(Value::as_str) == Some("active") => Kind::Ok,
        402 => Kind::Locked,
        410 => Kind::Revoked,
        _ => Kind::Network, // 5xx أو رد غير مفهوم: لا يُبطل النسخة
    };
    let body = if kind == Kind::Network { Value::Null } else { body };
    CheckResult { kind, body }
}

fn num(v: &Value, key: &str) -> Option<f64> {
    let n = match v.get(key)? {
        Value::Number(n) => n.as_f64(),
        Value::String(s) => s.trim().parse().ok(),
        _ => None,
    }?;
    (n > 0.0 && n.is_finite()).then_some(n)
}

pub fn evaluate(last_ok: Option<i64>, state_offline_hours: Option<f64>, result: &CheckResult, now: i64) -> Decision {
    let body = &result.body;
    let offline_hours = num(body, "offline_hours").or(state_offline_hours.filter(|h| *h > 0.0)).unwrap_or(DEFAULT_OFFLINE_HOURS);
    let check_minutes = num(body, "check_minutes").unwrap_or(DEFAULT_CHECK_MINUTES);
    let message = body.get("message").and_then(Value::as_str).filter(|s| !s.is_empty()).map(str::to_owned);
    let d = |screen, wipe, last_ok| Decision { screen, wipe, last_ok, offline_hours, check_minutes, message: message.clone() };
    match result.kind {
        Kind::Ok => d(Screen::App, false, Some(now)),
        Kind::Locked => d(Screen::Locked, false, last_ok),
        Kind::Revoked => d(Screen::Revoked, true, None),
        Kind::Network => {
            let left = offline_left_ms(last_ok, offline_hours, now);
            d(if left > 0 { Screen::App } else { Screen::Offline }, false, last_ok)
        }
    }
}

/// ما بقي من المهلة دون اتصال بالمللي ثانية (0 إن انتهت أو لم يُتحقق قط)
pub fn offline_left_ms(last_ok: Option<i64>, offline_hours: f64, now: i64) -> i64 {
    let Some(last) = last_ok else { return 0 };
    if last > now + 5 * 60 * 1000 {
        return 0; // ساعة الجهاز أُرجعت للخلف: لا يُوثق بالمهلة
    }
    (last + (offline_hours * HOUR_MS as f64) as i64 - now).max(0)
}

/// انتقال الخادم إلى نطاق جديد: تحويل من أصل الخادم الحالي إلى أصل https آخر بالمسار نفسه
/// (مثل pos.roydigi.com/pos ← pos.lfeen.com/pos). يُعاد الأصل الجديد، وإلا None.
pub fn domain_move(server_origin: &str, from: &str, to: &str) -> Option<String> {
    let (from, to) = (Url::parse(from).ok()?, Url::parse(to).ok()?);
    let (fo, to_origin) = (origin_of(&from), origin_of(&to));
    if fo != server_origin || to_origin == server_origin || to.scheme() != "https" {
        return None;
    }
    (from.path() == to.path()).then_some(to_origin)
}

/// أصل الرابط بصيغة المتصفح (https://host[:port])
pub fn origin_of(u: &Url) -> String {
    u.origin().ascii_serialization()
}

pub fn origin_str(url: &str) -> Option<String> {
    Url::parse(url).ok().map(|u| origin_of(&u)).filter(|o| o != "null")
}

/// إصدار أحدث من الحالي (أرقام مفصولة بنقاط)
pub fn newer(latest: &str, current: &str) -> bool {
    let parse = |s: &str| s.split('.').map(|p| p.trim().parse::<u64>()).collect::<Result<Vec<_>, _>>();
    let (Ok(a), b) = (parse(latest), parse(current).unwrap_or_default()) else { return false };
    if latest.trim().is_empty() {
        return false;
    }
    for i in 0..a.len().max(b.len()) {
        let (x, y) = (a.get(i).copied().unwrap_or(0), b.get(i).copied().unwrap_or(0));
        if x != y {
            return x > y;
        }
    }
    false
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    const H: i64 = HOUR_MS;
    const NOW: i64 = 1_796_547_600_000; // 2026-12-06 09:00Z

    #[test]
    fn active_license_opens_the_app_and_records_the_check_time() {
        let d = evaluate(None, None, &classify(200, Some(json!({"status":"active","check_minutes":30,"offline_hours":72}))), NOW);
        assert_eq!((d.screen, d.wipe, d.last_ok, d.check_minutes, d.offline_hours), (Screen::App, false, Some(NOW), 30.0, 72.0));
    }

    #[test]
    fn revoked_license_wipes_the_copy() {
        let d = evaluate(Some(NOW - H), None, &classify(410, Some(json!({"status":"revoked","reason":"subscription_cancelled","message":"x"}))), NOW);
        assert_eq!((d.screen, d.wipe, d.last_ok, d.message.as_deref()), (Screen::Revoked, true, None, Some("x")));
    }

    #[test]
    fn expired_or_suspended_store_locks_without_wiping() {
        let d = evaluate(Some(NOW - H), None, &classify(402, Some(json!({"status":"locked","state":"expired"}))), NOW);
        assert_eq!((d.screen, d.wipe, d.last_ok), (Screen::Locked, false, Some(NOW - H)));
    }

    #[test]
    fn offline_keeps_working_within_the_grace_window_then_stops() {
        let net = classify(0, None);
        assert_eq!(evaluate(Some(NOW - 71 * H), Some(72.0), &net, NOW).screen, Screen::App);
        assert_eq!(evaluate(Some(NOW - 73 * H), Some(72.0), &net, NOW).screen, Screen::Offline);
        assert_eq!(evaluate(None, None, &net, NOW).screen, Screen::Offline);
        // المهلة التي أرسلها الخادم آخر مرة تبقى دون اتصال
        assert_eq!(evaluate(Some(NOW - 30 * H), Some(24.0), &net, NOW).screen, Screen::Offline);
        // خطأ الخادم لا يُبطل النسخة، ولا رد «active» غير صريح
        assert_eq!(classify(500, Some(json!({"message":"x"}))).kind, Kind::Network);
        assert_eq!(classify(200, Some(json!({"status":"weird"}))).kind, Kind::Network);
    }

    #[test]
    fn a_clock_moved_backwards_does_not_extend_the_offline_window() {
        assert_eq!(offline_left_ms(Some(NOW + 2 * H), 72.0, NOW), 0);
        assert_eq!(offline_left_ms(Some(NOW - 2 * H), 72.0, NOW), 70 * H);
    }

    #[test]
    fn a_same_path_redirect_to_another_https_domain_is_a_domain_move() {
        let o = "https://pos.roydigi.com";
        assert_eq!(domain_move(o, "https://pos.roydigi.com/pos", "https://pos.lfeen.com/pos").as_deref(), Some("https://pos.lfeen.com"));
        assert_eq!(domain_move(o, "https://pos.roydigi.com/pos", "https://pos.lfeen.com/login"), None);
        assert_eq!(domain_move(o, "https://evil.test/pos", "https://pos.lfeen.com/pos"), None);
        assert_eq!(domain_move(o, "https://pos.roydigi.com/pos", "http://pos.lfeen.com/pos"), None);
        assert_eq!(domain_move(o, "https://pos.roydigi.com/login", "https://pos.roydigi.com/pos"), None);
    }

    #[test]
    fn newer_version_prompts_an_update_the_same_or_older_does_not() {
        assert!(newer("1.1.0", "1.0.0"));
        assert!(newer("1.10.0", "1.9.3"));
        assert!(newer("2", "1.9.9"));
        assert!(newer("2.0.0", "1.2.1"));
        assert!(!newer("1.1.0", "1.1.0"));
        assert!(!newer("1.0.9", "1.1.0"));
        assert!(!newer("", "1.0.0"));
        assert!(!newer("beta", "1.0.0"));
    }
}
