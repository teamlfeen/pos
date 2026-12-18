//! قرارات الطباعة (نقل printing.js كما هو، BUG-3716): أي طابعة تُطبع عليها الإيصالات وتذاكر المطبخ، وما مقاس الصفحة.
//! الإيصال يكتب مقاسه على <html data-print-page="72x183"> (partials/thermal-page)، فيُرسل إلى الطابعة صراحة
//! بدل ورق تعريفها (لفة بطول أمتار أو A4)، وما لا مقاس له يُطبع بمقاس الطابعة الافتراضي.

use serde::{Deserialize, Serialize};

#[derive(Debug, Clone, Default, PartialEq, Serialize, Deserialize)]
pub struct Printer {
    pub name: String,
    #[serde(default)]
    pub display_name: String,
    /// الوصف والطراز كما يعرضهما النظام (CUPS make-and-model، أو اسم التعريف في ويندوز)
    #[serde(default)]
    pub model: String,
    #[serde(default)]
    pub is_default: bool,
}

impl Printer {
    pub fn new(name: &str) -> Self {
        Printer { name: name.into(), display_name: name.into(), ..Default::default() }
    }
    pub fn label(&self) -> &str {
        if self.display_name.is_empty() { &self.name } else { &self.display_name }
    }
    fn text(&self) -> String {
        format!("{} {} {}", self.name, self.display_name, self.model).to_lowercase()
    }
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "lowercase")]
pub enum Role {
    Receipt,
    Kitchen,
}

/// كلمة كاملة (لا يسبقها ولا يليها حرف لاتيني): «pos» لا تطابق «purpose»
fn word(text: &str, needle: &str, digits_after: bool) -> bool {
    let b = text.as_bytes();
    let mut from = 0;
    while let Some(i) = text[from..].find(needle) {
        let s = from + i;
        let e = s + needle.len();
        let before_ok = s == 0 || !b[s - 1].is_ascii_alphabetic();
        let after_ok = if digits_after {
            // xp-80 / tm-t20 / rp326: يلي البادئة رقم (مع شرطة اختيارية)
            let rest = text[e..].trim_start_matches('-');
            rest.chars().next().is_some_and(|c| c.is_ascii_digit())
        } else {
            e >= b.len() || !b[e].is_ascii_alphabetic()
        };
        if before_ok && after_ok {
            return true;
        }
        from = s + 1;
    }
    false
}

/// أسماء الطابعات الحرارية الشائعة (Xprinter وEpson TM وStar وRongta وGprinter وSunmi وطابعات 80/58 ملم)
pub fn is_thermal(p: &Printer) -> bool {
    let t = p.text();
    if is_virtual(p) {
        return false;
    }
    const WORDS: [&str; 11] = ["pos", "thermal", "receipt", "xprinter", "gprinter", "rongta", "sunmi", "star", "bixolon", "hprt", "munbyn"];
    const PREFIX: [&str; 6] = ["xp", "gp", "rp", "tsp", "srp", "tm"];
    WORDS.iter().any(|w| word(&t, w, false))
        || PREFIX.iter().any(|w| word(&t, w, true))
        || tm_model(&t)
        || ["80mm", "58mm", "80 mm", "58 mm"].iter().any(|w| word(&t, w, false))
        || ["حرارية", "إيصال", "ايصال", "كاشير"].iter().any(|w| t.contains(w))
}

/// Epson TM-T20 / TM-m30: «tm-» ثم حرف ثم رقم
fn tm_model(t: &str) -> bool {
    let b = t.as_bytes();
    let mut from = 0;
    while let Some(i) = t[from..].find("tm") {
        let s = from + i;
        if s == 0 || !b[s - 1].is_ascii_alphabetic() {
            let rest = t[s + 2..].trim_start_matches('-');
            let mut c = rest.chars();
            if c.next().is_some_and(|x| x.is_ascii_alphabetic()) && c.next().is_some_and(|x| x.is_ascii_digit()) {
                return true;
            }
        }
        from = s + 1;
    }
    false
}

fn is_kitchen(p: &Printer) -> bool {
    let t = p.text();
    t.contains("kitchen") || t.contains("مطبخ") || t.contains("kds")
}

/// طابعات افتراضية (ملف أو فاكس) لا تُختار تلقائيًا
pub fn is_virtual(p: &Printer) -> bool {
    let t = p.text();
    ["pdf", "xps", "onenote", "fax", "فاكس"].iter().any(|w| t.contains(w))
}

/// اختيار الكاشير إن كانت موجودة، وإلا التلقائي: الإيصال = أول حرارية، والمطبخ = حرارية باسم المطبخ.
/// None = طابعة النظام الافتراضية.
pub fn choose_printer(list: &[Printer], role: Role, chosen: Option<&str>) -> Option<String> {
    if let Some(c) = chosen.filter(|c| !c.is_empty()) {
        if list.is_empty() || list.iter().any(|p| p.name == c) {
            return Some(c.into()); // أو تعذّرت قراءة الطابعات: يبقى اختيار الكاشير
        }
    }
    let thermal: Vec<&Printer> = list.iter().filter(|p| is_thermal(p)).collect();
    if role == Role::Kitchen {
        if let Some(k) = thermal.iter().find(|p| is_kitchen(p)) {
            return Some(k.name.clone());
        }
    }
    thermal.iter().find(|p| !is_kitchen(p)).or(thermal.first()).map(|p| p.name.clone())
}

#[derive(Debug, Clone, PartialEq, Eq)]
pub enum Resolved {
    /// اطبع على هذه الطابعة (None = طابعة النظام، حين تعذّرت قراءة القائمة)
    Use(Option<String>),
    /// اسأل الكاشير مرة واحدة واحفظ اختياره: الحقيقية أولًا والافتراضية للنظام أولها، وPDF آخرًا
    Ask(Vec<String>),
}

/// لا يُرسل تلقائيًا إلى PDF أو OneNote أو الفاكس، ولا إلى «طابعة النظام» المجهولة (BUG-3716).
/// fallback = اختيار دور آخر يُستعمل قبل السؤال (المطبخ يأخذ طابعة الإيصالات).
pub fn resolve_printer(list: &[Printer], role: Role, chosen: Option<&str>, fallback: Option<&str>) -> Resolved {
    if let Some(name) = choose_printer(list, role, chosen) {
        return Resolved::Use(Some(name));
    }
    if let Some(f) = fallback.filter(|f| list.iter().any(|p| p.name == *f)) {
        return Resolved::Use(Some(f.into()));
    }
    if list.is_empty() {
        return Resolved::Use(None);
    }
    let real: Vec<&Printer> = list.iter().filter(|p| !is_virtual(p)).collect();
    if real.len() == 1 {
        return Resolved::Use(Some(real[0].name.clone()));
    }
    let order = |p: &Printer| if is_virtual(p) { 2 } else if p.is_default { 0 } else { 1 };
    let mut sorted: Vec<&Printer> = list.iter().collect();
    sorted.sort_by_key(|p| order(p)); // ترتيب مستقر: يبقى ترتيب النظام داخل كل فئة
    Resolved::Ask(sorted.into_iter().map(|p| p.name.clone()).collect())
}

/// مقاس صفحة بالملم
#[derive(Debug, Clone, Copy, PartialEq)]
pub struct PageMm {
    pub width: f64,
    pub height: f64,
}

/// "72x183" (ملم) → المقاس، أو None لقيمة غير صالحة. الطول بين 20 ملم و5 أمتار
pub fn page_size(value: &str) -> Option<PageMm> {
    let (w, h) = value.trim().split_once('x')?;
    let ok = |s: &str, int_min: usize, int_max: usize| {
        let (i, f) = s.split_once('.').unwrap_or((s, "0"));
        (int_min..=int_max).contains(&i.len()) && i.bytes().all(|c| c.is_ascii_digit()) && !f.is_empty() && f.bytes().all(|c| c.is_ascii_digit())
    };
    if !ok(w, 2, 3) || !ok(h, 1, 5) {
        return None;
    }
    let (w, h): (f64, f64) = (w.parse().ok()?, h.parse().ok()?);
    if !(20.0..=120.0).contains(&w) || h < 1.0 {
        return None;
    }
    Some(PageMm { width: w, height: h.clamp(20.0, 5000.0) })
}

/// طلب طباعة جاهز للمنصة
#[derive(Debug, Clone, PartialEq)]
pub struct PrintJob {
    pub silent: bool,
    pub printer: Option<String>,
    /// None = مقاس الطابعة الافتراضي (لا A4)
    pub page: Option<PageMm>,
}

pub fn print_job(silent: bool, printer: Option<String>, page: &str) -> PrintJob {
    PrintJob { silent, printer: printer.filter(|p| !p.is_empty()), page: page_size(page) }
}

/// الدور من مسار الصفحة: تذاكر المطبخ إلى طابعة المطبخ، والباقي إلى طابعة الإيصالات
pub fn role_of(path: &str) -> Role {
    let p = path.trim_start_matches('/');
    let is = |prefix: &str| p == prefix || p.starts_with(&format!("{prefix}/"));
    if is("kitchen") || is("restaurant/tickets") { Role::Kitchen } else { Role::Receipt }
}

#[cfg(test)]
mod tests {
    use super::*;

    fn p(name: &str, display: &str) -> Printer {
        Printer { name: name.into(), display_name: display.into(), ..Default::default() }
    }
    fn office() -> Printer { p("HP_LaserJet_M404", "HP LaserJet Pro M404") }
    fn pdf() -> Printer { p("Microsoft Print to PDF", "Microsoft Print to PDF") }
    fn xp() -> Printer { p("XP-80C", "XP-80C") }
    fn epson() -> Printer { p("EPSON_TM_T20III", "EPSON TM-T20III Receipt") }
    fn kitchen() -> Printer { p("POS-80 Kitchen", "POS-80 Kitchen") }
    fn by_model() -> Printer { Printer { model: "Generic 80mm Series".into(), ..p("printer_2", "Counter") } }
    fn unnamed() -> Printer { p("Printer_USB", "USB Printer") }
    fn s(v: &str) -> Option<String> { Some(v.into()) }

    #[test]
    fn the_receipt_printer_is_the_thermal_one_never_office_or_pdf() {
        assert_eq!(choose_printer(&[office(), pdf(), xp()], Role::Receipt, None), s("XP-80C"));
        assert_eq!(choose_printer(&[pdf(), office(), epson()], Role::Receipt, None), s("EPSON_TM_T20III"));
        assert_eq!(choose_printer(&[office(), by_model()], Role::Receipt, None), s("printer_2"));
        assert_eq!(choose_printer(&[office(), pdf()], Role::Receipt, None), None);
        assert_eq!(choose_printer(&[], Role::Receipt, None), None);
        // كلمات تشبه أسماء الحرارية ولا تعنيها
        assert!(!is_thermal(&p("Purpose Laser", "")));
        assert!(!is_thermal(&p("Microsoft Print to PDF (POS)", "")));
        for name in ["Rongta RP326", "GP-5890X", "Star TSP143", "SRP-350", "Sunmi Cloud", "طابعة الكاشير", "80mm Series Printer"] {
            assert!(is_thermal(&p(name, "")), "{name}");
        }
    }

    #[test]
    fn kitchen_tickets_go_to_the_kitchen_thermal_printer_else_receipt() {
        assert_eq!(choose_printer(&[kitchen(), xp()], Role::Receipt, None), s("XP-80C"));
        assert_eq!(choose_printer(&[xp(), kitchen()], Role::Kitchen, None), s("POS-80 Kitchen"));
        assert_eq!(choose_printer(&[office(), xp()], Role::Kitchen, None), s("XP-80C"));
    }

    #[test]
    fn the_cashier_choice_wins_while_that_printer_exists() {
        assert_eq!(choose_printer(&[office(), xp()], Role::Receipt, Some("HP_LaserJet_M404")), s("HP_LaserJet_M404"));
        assert_eq!(choose_printer(&[office(), xp()], Role::Receipt, Some("Removed printer")), s("XP-80C"));
        assert_eq!(choose_printer(&[], Role::Receipt, Some("XP-80C")), s("XP-80C"));
    }

    #[test]
    fn the_measured_page_size_is_kept_in_mm_and_bounded() {
        assert_eq!(page_size("72x183"), Some(PageMm { width: 72.0, height: 183.0 }));
        assert_eq!(page_size("48x96"), Some(PageMm { width: 48.0, height: 96.0 }));
        assert_eq!(page_size("72x5"), Some(PageMm { width: 72.0, height: 20.0 }));
        assert_eq!(page_size("72x99999"), Some(PageMm { width: 72.0, height: 5000.0 }));
        assert_eq!(page_size("72.5x100.25"), Some(PageMm { width: 72.5, height: 100.25 }));
        for bad in ["", "auto", "72mm", "300x100", "10x100", "72x", "x183", "72x183;", "7x100", "1000x100"] {
            assert_eq!(page_size(bad), None, "{bad}");
        }
    }

    #[test]
    fn print_job_is_silent_with_an_explicit_page_else_printer_default() {
        assert_eq!(print_job(true, s("XP-80C"), "72x183"), PrintJob { silent: true, printer: s("XP-80C"), page: Some(PageMm { width: 72.0, height: 183.0 }) });
        let a4 = print_job(false, None, "");
        assert_eq!((a4.silent, a4.printer, a4.page), (false, None, None));
    }

    #[test]
    fn an_unknown_receipt_printer_is_asked_once_bug_3716() {
        let onenote = p("OneNote (Desktop)", "OneNote (Desktop)");
        let ask = Resolved::Ask(vec!["Printer_USB".into(), "HP_LaserJet_M404".into(), "Microsoft Print to PDF".into()]);
        assert_eq!(resolve_printer(&[office(), xp()], Role::Receipt, None, None), Resolved::Use(s("XP-80C")));
        assert_eq!(resolve_printer(&[pdf(), unnamed(), office()], Role::Receipt, None, None), ask);
        assert_eq!(resolve_printer(&[pdf(), onenote, unnamed()], Role::Receipt, None, None), Resolved::Use(s("Printer_USB")));
        assert_eq!(resolve_printer(&[pdf(), unnamed(), office()], Role::Receipt, Some("Printer_USB"), None), Resolved::Use(s("Printer_USB")));
        assert_eq!(resolve_printer(&[pdf(), unnamed(), office()], Role::Receipt, Some("Gone"), None), ask);
        assert_eq!(resolve_printer(&[], Role::Receipt, None, None), Resolved::Use(None));
        // الافتراضية للنظام أولًا في السؤال
        let def = Printer { is_default: true, ..office() };
        assert_eq!(resolve_printer(&[pdf(), unnamed(), def], Role::Receipt, None, None), Resolved::Ask(vec!["HP_LaserJet_M404".into(), "Printer_USB".into(), "Microsoft Print to PDF".into()]));
    }

    #[test]
    fn kitchen_tickets_use_the_saved_receipt_printer_before_asking() {
        assert_eq!(resolve_printer(&[unnamed(), office()], Role::Kitchen, None, Some("Printer_USB")), Resolved::Use(s("Printer_USB")));
        assert_eq!(resolve_printer(&[unnamed(), office()], Role::Kitchen, Some("HP_LaserJet_M404"), Some("Printer_USB")), Resolved::Use(s("HP_LaserJet_M404")));
        assert!(matches!(resolve_printer(&[unnamed(), office()], Role::Kitchen, None, None), Resolved::Ask(_)));
    }

    #[test]
    fn the_role_comes_from_the_path() {
        assert_eq!(role_of("/kitchen"), Role::Kitchen);
        assert_eq!(role_of("/restaurant/tickets/5/print"), Role::Kitchen);
        assert_eq!(role_of("/kitchenware"), Role::Receipt);
        assert_eq!(role_of("/invoices/1/receipt"), Role::Receipt);
    }
}
