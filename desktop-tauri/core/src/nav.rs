//! التنقل (main.js guard): البوابة داخل التطبيق، وبوابات الدفع كذلك، وما عداها في المتصفح.
//! قبل ربط الجهاز تُحصر الصفحات في الدخول والربط والاشتراك.

use url::Url;

use crate::license::origin_of;

#[derive(Debug, Clone, PartialEq, Eq)]
pub enum Nav {
    /// يُحمَّل داخل التطبيق
    Allow,
    /// صفحة من البوابة قبل الربط: تُستبدل بصفحة الربط
    Relink,
    /// يُفتح في متصفح النظام (https وmailto وtel)
    External,
    /// يُمنع بصمت
    Block,
}

/// صفحات يُسمح بها قبل ربط الجهاز، وصفحة الاشتراك (متجر منتهي الاشتراك يُحوَّل إليها من صفحة الربط فيجدد منها)
const BEFORE_LINK: [&str; 8] = ["login", "logout", "forgot-password", "reset-password", "password", "two-factor", "desktop-link", "settings/subscription"];
/// بوابات الدفع تُفتح داخل التطبيق ليكمل التاجر تجديد الاشتراك
const PAY_HOSTS: [&str; 4] = ["oppwa.com", "hyperpay.com", "tabby.ai", "tamara.co"];

pub fn allowed_before_link(path: &str) -> bool {
    let p = path.trim_start_matches('/');
    BEFORE_LINK.iter().any(|b| p == *b || p.starts_with(&format!("{b}/")))
}

fn pay_host(host: &str) -> bool {
    PAY_HOSTS.iter().any(|h| host == *h || host.ends_with(&format!(".{h}")))
}

pub fn navigate(server_origin: &str, licensed: bool, url: &str) -> Nav {
    let Ok(u) = Url::parse(url) else { return Nav::Block };
    match u.scheme() {
        "tauri" | "asset" | "about" | "blob" | "data" => return Nav::Allow, // الشاشات المحلية وما تولده الصفحة نفسها
        "http" if u.host_str().is_some_and(|h| h == "tauri.localhost") => return Nav::Allow, // الشاشات المحلية في ويندوز
        _ => {}
    }
    if origin_of(&u) == server_origin {
        return if licensed || allowed_before_link(u.path()) { Nav::Allow } else { Nav::Relink };
    }
    if u.scheme() == "https" && u.host_str().is_some_and(pay_host) {
        return Nav::Allow;
    }
    if matches!(u.scheme(), "https" | "mailto" | "tel") { Nav::External } else { Nav::Block }
}

/// صفحة نقطة البيع لصندوق (الصندوق وحده دون طلب أو أمر محمّل): يبدأ التطبيق عليها في التشغيل التالي
pub fn last_pos(server_origin: &str, url: &str) -> Option<String> {
    let u = Url::parse(url).ok()?;
    if origin_of(&u) != server_origin || u.path().trim_end_matches('/') != "/pos" {
        return None;
    }
    let reg = u.query_pairs().find(|(k, _)| k == "register")?.1.into_owned();
    (!reg.is_empty() && reg.len() <= 10 && reg.bytes().all(|b| b.is_ascii_digit())).then(|| format!("{server_origin}/pos?register={reg}"))
}

/// عنوان خادم يكتبه المستخدم: https، أو http محلي للتجربة. يُعاد أصله
pub fn server_origin(value: &str) -> Option<String> {
    let u = Url::parse(value.trim()).ok()?;
    let local = u.scheme() == "http" && matches!(u.host_str(), Some("127.0.0.1" | "localhost"));
    (u.scheme() == "https" || local).then(|| origin_of(&u)).filter(|o| o != "null")
}

#[cfg(test)]
mod tests {
    use super::*;
    const O: &str = "https://pos.lfeen.com";

    #[test]
    fn the_portal_stays_inside_and_the_rest_opens_in_the_browser() {
        assert_eq!(navigate(O, true, "https://pos.lfeen.com/pos?register=3"), Nav::Allow);
        assert_eq!(navigate(O, true, "https://eu-test.oppwa.com/v1/paymentWidgets.js"), Nav::Allow);
        assert_eq!(navigate(O, true, "https://checkout.tabby.ai/x"), Nav::Allow);
        assert_eq!(navigate(O, true, "https://faketabby.ai/x"), Nav::External);
        assert_eq!(navigate(O, true, "https://wa.me/966500000000"), Nav::External);
        assert_eq!(navigate(O, true, "mailto:a@b.c"), Nav::External);
        assert_eq!(navigate(O, true, "http://pos.lfeen.com/pos"), Nav::Block); // أصل آخر (http)
        assert_eq!(navigate(O, true, "file:///etc/passwd"), Nav::Block);
        assert_eq!(navigate(O, true, "javascript:alert(1)"), Nav::Block);
        assert_eq!(navigate(O, true, "tauri://localhost/index.html"), Nav::Allow);
    }

    #[test]
    fn before_linking_only_login_link_and_subscription_pages_open() {
        assert_eq!(navigate(O, false, "https://pos.lfeen.com/login"), Nav::Allow);
        assert_eq!(navigate(O, false, "https://pos.lfeen.com/desktop-link?device=x"), Nav::Allow);
        assert_eq!(navigate(O, false, "https://pos.lfeen.com/settings/subscription"), Nav::Allow);
        assert_eq!(navigate(O, false, "https://pos.lfeen.com/pos"), Nav::Relink);
        assert_eq!(navigate(O, false, "https://pos.lfeen.com/loginx"), Nav::Relink);
    }

    #[test]
    fn the_last_register_is_remembered_without_its_loaded_order() {
        assert_eq!(last_pos(O, "https://pos.lfeen.com/pos?register=12&order=5").as_deref(), Some("https://pos.lfeen.com/pos?register=12"));
        assert_eq!(last_pos(O, "https://pos.lfeen.com/pos"), None);
        assert_eq!(last_pos(O, "https://pos.lfeen.com/pos?register=x"), None);
        assert_eq!(last_pos(O, "https://other.test/pos?register=1"), None);
    }

    #[test]
    fn server_address_must_be_https_or_local() {
        assert_eq!(server_origin(" https://pos.example.sa/x ").as_deref(), Some("https://pos.example.sa"));
        assert_eq!(server_origin("http://127.0.0.1:8095").as_deref(), Some("http://127.0.0.1:8095"));
        assert_eq!(server_origin("http://pos.example.sa"), None);
        assert_eq!(server_origin("ftp://x"), None);
    }
}
