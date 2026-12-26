//! «LFEEN POS» لسطح المكتب بـ Tauri 2 (TAS-3610، بدل Electron): نافذة لبوابة المتجر مرتبطة بترخيص جهاز يتحقق منه
//! الخادم دوريًا. الإلغاء يمسح بيانات النسخة ويقفلها، والانتهاء يقفلها، وانقطاع الاتصال مسموح حتى offline_hours.
//! القرارات نفسها في lfeen-core (مختبرة)، وهنا ربطها بالنوافذ والقوائم والطابعات.

use std::collections::HashMap;
use std::path::PathBuf;
use std::sync::atomic::{AtomicU64, Ordering};
use std::sync::{Arc, Mutex};
use std::time::{Duration, Instant};

use lfeen_core::i18n::{self, t, tv};
use lfeen_core::license::{self, Screen};
use lfeen_core::migrate::Config;
use lfeen_core::nav::{self, Nav};
use lfeen_core::printing::{self, Printer, Resolved, Role};
use lfeen_core::queue;
use serde_json::{json, Value};
use tauri::ipc::CapabilityBuilder;
use tauri::webview::PageLoadEvent;
use tauri::{AppHandle, Manager, RunEvent, Url, Webview, WebviewUrl, WebviewWindow, WebviewWindowBuilder};
use tauri_plugin_dialog::{DialogExt, MessageDialogButtons, MessageDialogKind};
use tauri_plugin_opener::OpenerExt;

mod menu;
mod print;
mod store;
mod updater;

pub const VERSION: &str = env!("CARGO_PKG_VERSION");
const CHECK_TIMEOUT: Duration = Duration::from_secs(15);
const BRIDGE: &str = include_str!("bridge.js");

pub fn platform() -> &'static str {
    if cfg!(target_os = "macos") { "darwin" } else { "win32" }
}

/// أصل الشاشات المحلية (ui/) في محرّك كل نظام
pub fn local_base() -> &'static str {
    if cfg!(windows) { "http://tauri.localhost" } else { "tauri://localhost" }
}

#[derive(Default)]
struct NavWatch {
    url: String,
    started: Option<Instant>,
    finished: Option<Instant>,
    alive: bool,
    gen: u64,
}

pub struct Shared {
    pub cfg: Mutex<Config>,
    pub data_dir: PathBuf,
    pub dry: bool,
    pub lang: Mutex<String>,
    pub screen: Mutex<Option<String>>,
    failed_url: Mutex<Option<String>>,
    /// آخر رابط طُلب في الإطار الرئيسي، لمعرفة مصدر التحويل (انتقال النطاق)
    requested: Mutex<String>,
    watch: Mutex<NavWatch>,
    pub printers: Mutex<Vec<Printer>>,
    pub install_on_quit: Mutex<Option<PathBuf>>,
    updating: Mutex<bool>,
    checking: tokio::sync::Mutex<()>,
    timer_gen: AtomicU64,
    wait_gen: AtomicU64,
    seq: AtomicU64,
    /// نوافذ الطباعة المخفية: الاسم → الرابط
    pub print_windows: Mutex<HashMap<String, String>>,
    asking: tokio::sync::Mutex<()>,
    pub ask_reply: Mutex<Option<tokio::sync::oneshot::Sender<Option<String>>>>,
    pub zoom: Mutex<f64>,
}

impl Shared {
    pub fn origin(&self) -> String {
        license::origin_str(&self.cfg.lock().unwrap().server).unwrap_or_else(|| lfeen_core::migrate::DEFAULT_SERVER.into())
    }
    pub fn license(&self) -> Option<String> {
        store::get_license(self)
    }
    pub fn persist(&self) {
        store::save(self);
    }
    pub fn lang(&self) -> String {
        self.lang.lock().unwrap().clone()
    }
    pub fn t(&self, key: &str) -> String {
        t(&self.lang(), key)
    }
    pub fn same_origin(&self, url: &str) -> bool {
        license::origin_str(url).is_some_and(|o| o == self.origin())
    }
    pub fn queue_dir(&self) -> PathBuf {
        self.data_dir.join("offline-sales")
    }
}

pub fn shared(app: &AppHandle) -> Arc<Shared> {
    app.state::<Arc<Shared>>().inner().clone()
}

fn main_window(app: &AppHandle) -> Option<WebviewWindow> {
    app.get_webview_window("main")
}

/// سجل للفحص الآلي (stdout): LFEEN_<نوع> {json}
pub fn log(kind: &str, v: Value) {
    println!("LFEEN_{kind} {v}");
}

pub fn run() {
    let app = tauri::Builder::default()
        .plugin(tauri_plugin_single_instance::init(|app, _args, _cwd| {
            if let Some(w) = main_window(app) {
                let _ = w.unminimize();
                let _ = w.set_focus();
            }
        }))
        .plugin(tauri_plugin_dialog::init())
        .plugin(tauri_plugin_opener::init())
        .invoke_handler(tauri::generate_handler![alive, activated, queue_save, queue_load, print, print_ready, drawer, raw_print, ui_info, ui_action])
        .on_menu_event(menu::on_event)
        .setup(|app| {
            boot(app.handle())?;
            Ok(())
        })
        .build(tauri::generate_context!())
        .expect("LFEEN POS");
    app.run(|app, event| {
        if let RunEvent::Exit = event {
            updater::run_installer(app); // تحديث نُزّل: يُثبَّت بعد خروج التطبيق
        }
    });
}

fn boot(app: &AppHandle) -> tauri::Result<()> {
    let data_dir = std::env::var_os("LFEEN_POS_USERDATA").map(PathBuf::from).unwrap_or(app.path().app_data_dir()?);
    std::fs::create_dir_all(&data_dir)?;
    let dry = std::env::var("LFEEN_POS_PRINT_DRYRUN").as_deref() == Ok("1");
    let cfg = store::load(app, &data_dir);
    let sys_lang = sys_locale();
    let lang = cfg.lang.clone().unwrap_or_else(|| i18n::pick(&sys_lang).into());
    let s = Arc::new(Shared {
        cfg: Mutex::new(cfg),
        data_dir,
        dry,
        lang: Mutex::new(lang),
        screen: Mutex::new(None),
        failed_url: Mutex::new(None),
        requested: Mutex::new(String::new()),
        watch: Mutex::new(NavWatch::default()),
        printers: Mutex::new(Vec::new()),
        install_on_quit: Mutex::new(None),
        updating: Mutex::new(false),
        checking: tokio::sync::Mutex::new(()),
        timer_gen: AtomicU64::new(0),
        wait_gen: AtomicU64::new(0),
        seq: AtomicU64::new(0),
        print_windows: Mutex::new(HashMap::new()),
        asking: tokio::sync::Mutex::new(()),
        ask_reply: Mutex::new(None),
        zoom: Mutex::new(1.0),
    });
    app.manage(s.clone());
    s.persist();

    // أوامر البوابة لأصل الخادم وحده (والأوامر تتحقق من الأصل مرة أخرى)
    let mut cap = CapabilityBuilder::new("portal").remote(format!("{}/*", s.origin())).window("*");
    for cmd in ["alive", "activated", "queue-save", "queue-load", "print", "print-ready", "drawer", "raw-print"] {
        cap = cap.permission(format!("allow-{cmd}"));
    }
    app.add_capability(cap)?;

    print::refresh_printers(app);
    let migrated = s.cfg.lock().unwrap().migrated;
    let start = if s.license().is_some() {
        local_url(&s, "checking", &[])
    } else if migrated {
        local_url(&s, "migrated", &[])
    } else {
        // أول تشغيل: صفحة الدخول مباشرة، وبعدها يُربط الجهاز تلقائيًا. دون اتصال تظهر شاشة الترحيب
        link_url(&s)
    };
    new_window(app, "main", &start, true)?;
    menu::build(app);
    if s.license().is_some() {
        *s.screen.lock().unwrap() = Some("checking".into());
        let a = app.clone();
        tauri::async_runtime::spawn(async move { check(&a, true).await });
    } else if migrated {
        *s.screen.lock().unwrap() = Some("migrated".into());
    }
    Ok(())
}

fn sys_locale() -> String {
    std::env::var("LANG").ok().filter(|l| !l.is_empty()).or_else(sys_locale_native).unwrap_or_default()
}

#[cfg(target_os = "macos")]
fn sys_locale_native() -> Option<String> {
    let o = std::process::Command::new("defaults").args(["read", "-g", "AppleLocale"]).output().ok()?;
    Some(String::from_utf8_lossy(&o.stdout).trim().to_string())
}

#[cfg(windows)]
fn sys_locale_native() -> Option<String> {
    let o = std::process::Command::new("powershell").args(["-NoProfile", "-Command", "(Get-UICulture).Name"]).output().ok()?;
    Some(String::from_utf8_lossy(&o.stdout).trim().to_string())
}

fn hostname() -> String {
    let h = std::env::var("COMPUTERNAME").ok().or_else(|| {
        let o = std::process::Command::new(if cfg!(target_os = "macos") { "scutil" } else { "hostname" })
            .args(if cfg!(target_os = "macos") { &["--get", "ComputerName"][..] } else { &[][..] })
            .output()
            .ok()?;
        Some(String::from_utf8_lossy(&o.stdout).trim().to_string())
    });
    h.unwrap_or_default().chars().take(80).collect()
}

pub fn link_url(s: &Shared) -> String {
    let device = s.cfg.lock().unwrap().device_id.clone();
    let mut u = Url::parse(&format!("{}/desktop-link", s.origin())).unwrap();
    u.query_pairs_mut().append_pair("device", &device).append_pair("name", &hostname()).append_pair("platform", platform()).append_pair("version", VERSION);
    u.to_string()
}

pub fn local_url(s: &Shared, screen: &str, extra: &[(&str, &str)]) -> String {
    let mut u = Url::parse(&format!("{}/index.html", local_base())).unwrap();
    {
        let mut q = u.query_pairs_mut();
        q.append_pair("screen", screen).append_pair("lang", &s.lang());
        for (k, v) in extra {
            q.append_pair(k, v);
        }
    }
    u.to_string()
}

/// نافذة بالجسر وحراسة التنقل. main: النافذة الرئيسية (مكبّرة)، وغيرها نوافذ البوابة (المطبخ، وwindow.open)
pub fn new_window(app: &AppHandle, label: &str, url: &str, main: bool) -> tauri::Result<WebviewWindow> {
    let s = shared(app);
    let bridge = BRIDGE
        .replace("__ORIGIN__", &serde_json::to_string(&s.origin()).unwrap())
        .replace("__VERSION__", &serde_json::to_string(VERSION).unwrap())
        .replace("__PLATFORM__", &serde_json::to_string(platform()).unwrap());
    // الفحص الآلي فقط (مجلد بيانات منفصل): سكربت يُحقن بعد الجسر يقود الصفحات (الدخول والبيع)، فلا WebDriver لـ WKWebView
    let bridge = match (std::env::var_os("LFEEN_POS_USERDATA"), std::env::var_os("LFEEN_POS_TEST_SCRIPT")) {
        (Some(_), Some(f)) => format!("{bridge}\n{}", std::fs::read_to_string(f).unwrap_or_default()),
        _ => bridge,
    };
    let parsed = Url::parse(url).map_err(std::io::Error::other)?;
    // الشاشات المحلية (tauri://localhost أو http://tauri.localhost) بعنوانها الكامل مع الاستعلام
    // الشاشة المحلية: تُفتح النافذة على ملفها ثم يُنتقل إلى عنوانها الكامل باستعلامه (العنوان الكامل عند الإنشاء لا يُحمَّل في WKWebView)
    let local = url.starts_with(local_base());
    let target = if local { WebviewUrl::App(PathBuf::from(parsed.path().trim_start_matches('/'))) } else { WebviewUrl::External(parsed.clone()) };
    let nav_app = app.clone();
    let load_app = app.clone();
    let open_app = app.clone();
    let is_print = label.starts_with("print-") || label.starts_with("ptest-");
    let mut b = WebviewWindowBuilder::new(app, label, target)
        .title(s.t("appName"))
        .inner_size(1366.0, 860.0)
        .min_inner_size(900.0, 600.0)
        .visible(!is_print)
        .initialization_script_for_all_frames(&bridge)
        .on_navigation(move |u| on_navigate(&nav_app, u))
        .on_page_load(move |w, p| on_page_load(&load_app, &w, p.event(), p.url()))
        .on_new_window(move |u, _features| on_new_window(&open_app, &u));
    if main {
        b = b.maximized(true);
    }
    if is_print {
        b = b.inner_size(420.0, 900.0).skip_taskbar(true).focused(false);
    }
    #[cfg(windows)]
    {
        b = b.data_directory(s.data_dir.join("webview"));
    }
    let w = b.build()?;
    if local {
        w.navigate(parsed)?;
    }
    Ok(w)
}

/// التنقل: البوابة داخل التطبيق، وبوابات الدفع، وما عداها في المتصفح. قبل الربط تُحصر الصفحات في الدخول والربط
fn on_navigate(app: &AppHandle, url: &Url) -> bool {
    let s = shared(app);
    let origin = s.origin();
    let licensed = s.license().is_some();
    match nav::navigate(&origin, licensed, url.as_str()) {
        Nav::Allow => {
            if s.same_origin(url.as_str()) {
                *s.requested.lock().unwrap() = url.to_string();
            }
            true
        }
        Nav::Relink => {
            let a = app.clone();
            let link = link_url(&s);
            tauri::async_runtime::spawn(async move { go(&a, &link) });
            false
        }
        Nav::External => {
            // الخادم نقل البوابة إلى نطاق جديد بالمسار نفسه: يُعتمد النطاق الجديد ويُعاد التشغيل مرة واحدة
            let requested = s.requested.lock().unwrap().clone();
            if let Some(moved) = license::domain_move(&origin, &requested, url.as_str()) {
                move_domain(app, moved);
                return false;
            }
            let _ = app.opener().open_url(url.as_str(), None::<&str>);
            false
        }
        Nav::Block => false,
    }
}

fn move_domain(app: &AppHandle, moved: String) {
    let s = shared(app);
    s.cfg.lock().unwrap().server = moved;
    s.persist();
    app.restart();
}

/// window.open: صفحات البوابة في نافذة من التطبيق، وما عداها في المتصفح
fn on_new_window(app: &AppHandle, url: &Url) -> tauri::webview::NewWindowResponse<tauri::Wry> {
    let s = shared(app);
    if s.same_origin(url.as_str()) && s.license().is_some() {
        let label = format!("w-{}", s.seq.fetch_add(1, Ordering::Relaxed));
        let (a, u) = (app.clone(), url.to_string());
        tauri::async_runtime::spawn(async move {
            let _ = new_window(&a, &label, &u, false);
        });
    } else if url.scheme() == "https" {
        let _ = app.opener().open_url(url.as_str(), None::<&str>);
    }
    tauri::webview::NewWindowResponse::Deny
}

/// تحميل صفحة في النافذة الرئيسية: آخر صندوق، وما قبل الربط، وصفحة لم تُحمَّل دون اتصال (noconn)
fn on_page_load(app: &AppHandle, w: &WebviewWindow, event: PageLoadEvent, url: &Url) {
    let s = shared(app);
    let label = w.label().to_string();
    if s.dry {
        log(if matches!(event, PageLoadEvent::Finished) { "NAV" } else { "NAV_START" }, json!({"window": label, "url": url.as_str()}));
    }
    if label.starts_with("ptest-") && matches!(event, PageLoadEvent::Finished) {
        print::print_test_window(app, &label);
        return;
    }
    if label != "main" || !matches!(url.scheme(), "http" | "https") || url.as_str().starts_with(local_base()) {
        return;
    }
    let origin = s.origin();
    // الخادم حوّل إلى نطاق آخر ولم يمر بحراسة التنقل (تحويل الخادم في WKWebView)
    if matches!(event, PageLoadEvent::Started) && !s.same_origin(url.as_str()) && nav::navigate(&origin, true, url.as_str()) != Nav::Allow {
        let requested = s.requested.lock().unwrap().clone();
        if let Some(moved) = license::domain_move(&origin, &requested, url.as_str()) {
            return move_domain(app, moved);
        }
    }
    if !s.same_origin(url.as_str()) {
        return;
    }
    match event {
        PageLoadEvent::Started => {
            let mut wt = s.watch.lock().unwrap();
            wt.gen += 1;
            *wt = NavWatch { url: url.to_string(), started: Some(Instant::now()), finished: None, alive: false, gen: wt.gen };
            let gen = wt.gen;
            drop(wt);
            let a = app.clone();
            tauri::async_runtime::spawn(async move { watch_load(a, gen).await });
        }
        PageLoadEvent::Finished => {
            s.watch.lock().unwrap().finished = Some(Instant::now());
            // آخر صندوق فُتح: التطبيق يبدأ عليه، فيفتح من نسخته المحفوظة إن بدأ التشغيل دون اتصال
            if let Some(last) = nav::last_pos(&origin, url.as_str()) {
                let mut c = s.cfg.lock().unwrap();
                if c.last_pos.as_deref() != Some(&last) {
                    c.last_pos = Some(last);
                    drop(c);
                    s.persist();
                }
            }
            // أعاد الخادم توجيه صفحة الدخول إلى غير الربط قبل الترخيص
            if s.license().is_none() && !nav::allowed_before_link(url.path()) {
                go(app, &link_url(&s));
            }
        }
    }
}

/// صفحة من البوابة لم تصل إليها علامة الجسر (alive): صفحة خطأ المحرك دون اتصال. تظهر شاشة محلية فيها العودة
/// إلى نقطة البيع (تعمل دون اتصال من نسختها المحفوظة)، وتُعاد الصفحة وحدها حين يرد الخادم.
async fn watch_load(app: AppHandle, gen: u64) {
    let s = shared(&app);
    for _ in 0..60 {
        tokio::time::sleep(Duration::from_millis(500)).await;
        let (alive, finished, started, url, cur) = {
            let w = s.watch.lock().unwrap();
            (w.alive, w.finished, w.started, w.url.clone(), w.gen)
        };
        if cur != gen || alive || s.screen.lock().unwrap().is_some() {
            return;
        }
        let failed_after_finish = finished.is_some_and(|f| f.elapsed() > Duration::from_millis(2500));
        let stuck = started.is_some_and(|t| t.elapsed() > Duration::from_secs(20));
        if failed_after_finish || (stuck && !reachable(&s).await) {
            if s.license().is_none() {
                return show_screen(&app, "welcome", &[]);
            }
            *s.failed_url.lock().unwrap() = Some(url.clone());
            let pos = Url::parse(&url).is_ok_and(|u| u.path().trim_end_matches('/') == "/pos");
            show_screen(&app, "noconn", if pos { &[("pos", "1")] } else { &[] });
            return start_waiting(&app);
        }
        if stuck {
            return;
        }
    }
}

fn start_waiting(app: &AppHandle) {
    let s = shared(app);
    let gen = s.wait_gen.fetch_add(1, Ordering::SeqCst) + 1;
    let a = app.clone();
    tauri::async_runtime::spawn(async move {
        let s = shared(&a);
        loop {
            tokio::time::sleep(Duration::from_secs(10)).await;
            if s.wait_gen.load(Ordering::SeqCst) != gen || s.screen.lock().unwrap().as_deref() != Some("noconn") {
                return;
            }
            if reachable(&s).await {
                let url = s.failed_url.lock().unwrap().clone();
                return open_app(&a, url);
            }
        }
    });
}

fn stop_waiting(s: &Shared) {
    s.wait_gen.fetch_add(1, Ordering::SeqCst);
}

pub fn http() -> reqwest::Client {
    reqwest::Client::builder().user_agent(format!("LFEENPOS/{VERSION} Tauri")).build().unwrap_or_default()
}

/// الخادم يرد (أي رد دون 5xx)
async fn reachable(s: &Shared) -> bool {
    let r = http().head(format!("{}/up", s.origin())).timeout(Duration::from_secs(5)).send().await;
    r.is_ok_and(|r| r.status().as_u16() < 500)
}

pub fn go(app: &AppHandle, url: &str) {
    if let (Some(w), Ok(u)) = (main_window(app), Url::parse(url)) {
        let _ = w.navigate(u);
    }
}

pub fn show_screen(app: &AppHandle, name: &str, extra: &[(&str, &str)]) {
    let s = shared(app);
    *s.screen.lock().unwrap() = Some(name.into());
    if s.dry {
        log("SCREEN", json!({"screen": name}));
    }
    if name != "noconn" {
        stop_waiting(&s);
        // انقطاع صفحة واحدة لا يغلق نافذة المطبخ؛ القفل والإلغاء وانتهاء المهلة يغلقون كل النوافذ
        let prints = s.print_windows.lock().unwrap().clone();
        for (label, w) in app.webview_windows() {
            if label != "main" && !prints.contains_key(&label) && label != "ask" {
                let _ = w.destroy();
            }
        }
    }
    go(app, &local_url(&s, name, extra));
}

pub fn open_app(app: &AppHandle, url: Option<String>) {
    let s = shared(app);
    *s.screen.lock().unwrap() = None;
    stop_waiting(&s);
    let last = s.cfg.lock().unwrap().last_pos.clone(); // القفل يُفك قبل same_origin (يقفل الإعدادات أيضًا)
    let last = last.filter(|u| s.same_origin(u));
    go(app, &url.or(last).unwrap_or_else(|| format!("{}/pos", s.origin())));
}

/// يتحقق من الترخيص ويطبّق النتيجة. initial: أول تشغيل (يفتح نقطة البيع إن نجح)
pub async fn check(app: &AppHandle, initial: bool) {
    let s = shared(app);
    let Ok(_guard) = s.checking.try_lock() else { return };
    let Some(token) = s.license() else { return show_screen(app, "welcome", &[]) };
    let device = s.cfg.lock().unwrap().device_id.clone();
    let res = http()
        .post(format!("{}/api/v1/desktop/check", s.origin()))
        .bearer_auth(&token)
        .header("Accept", "application/json")
        .header("Accept-Language", s.lang())
        .json(&json!({"device": device, "version": VERSION}))
        .timeout(CHECK_TIMEOUT) // شبكة معلّقة لا تُبقي التطبيق على شاشة «جارٍ التحقق»
        .send()
        .await;
    let result = match res {
        Ok(r) => {
            let status = r.status().as_u16();
            license::classify(status, r.json::<Value>().await.ok())
        }
        Err(_) => license::classify(0, None),
    };
    let now = chrono::Utc::now().timestamp_millis();
    let d = {
        let c = s.cfg.lock().unwrap();
        license::evaluate(c.last_ok, c.offline_hours, &result, now)
    };
    {
        let mut c = s.cfg.lock().unwrap();
        c.last_ok = d.last_ok;
        c.offline_hours = Some(d.offline_hours);
        if result.kind == license::Kind::Ok {
            c.store = result.body.get("store").and_then(Value::as_str).map(str::to_owned);
            c.migrated = false;
        }
    }
    if result.kind == license::Kind::Ok {
        if let Some(latest) = result.body.get("latest").and_then(Value::as_str) {
            updater::notify(app, latest.to_string());
        }
    }
    if d.wipe {
        wipe(app);
    }
    s.persist();
    // بعد انتهاء المهلة دون اتصال يُعاد الفحص كل دقيقة، فيعود التطبيق وحده حين يرجع الإنترنت
    schedule(app, if d.screen == Screen::Offline { 1.0 } else { d.check_minutes });
    let on_screen = s.screen.lock().unwrap().is_some();
    match d.screen {
        Screen::App => {
            if initial || on_screen {
                open_app(app, None);
            }
        }
        Screen::Offline => show_screen(app, "offline", &[("h", &format!("{}", d.offline_hours))]),
        other => {
            let msg = d.message.clone().unwrap_or_default();
            let extra: Vec<(&str, &str)> = if msg.is_empty() { vec![] } else { vec![("msg", msg.as_str())] };
            show_screen(app, other.name(), &extra)
        }
    }
}

fn schedule(app: &AppHandle, minutes: f64) {
    let s = shared(app);
    let gen = s.timer_gen.fetch_add(1, Ordering::SeqCst) + 1;
    let a = app.clone();
    let every = Duration::from_secs_f64(minutes.max(1.0) * 60.0);
    tauri::async_runtime::spawn(async move {
        tokio::time::sleep(every).await;
        if shared(&a).timer_gen.load(Ordering::SeqCst) == gen {
            check(&a, false).await;
        }
    });
}

/// مسح بيانات النسخة: الترخيص والجلسة والكاش والتخزين المحلي (ملفات الطابور تبقى)
pub fn wipe(app: &AppHandle) {
    let s = shared(app);
    store::set_license(&s, None);
    {
        let mut c = s.cfg.lock().unwrap();
        c.last_ok = None;
        c.store = None;
        c.last_pos = None;
    }
    if let Some(w) = main_window(app) {
        let _ = w.clear_all_browsing_data();
    }
}

pub fn set_server(app: &AppHandle, value: &str) -> bool {
    let s = shared(app);
    let Some(o) = nav::server_origin(value) else { return false };
    if o != s.origin() {
        // خادم آخر = ربط جديد: الترخيص القديم لا يصلح له
        store::set_license(&s, None);
        {
            let mut c = s.cfg.lock().unwrap();
            c.last_ok = None;
            c.server = o;
        }
        s.persist();
        app.restart();
    }
    true
}

// ===== أوامر البوابة (أصل الخادم فقط) =====

fn from_portal(s: &Shared, w: &Webview) -> bool {
    w.url().is_ok_and(|u| s.same_origin(u.as_str()))
}

#[tauri::command]
fn alive(app: AppHandle, webview: Webview, url: String, portal: bool) {
    let s = shared(&app);
    if webview.label() != "main" || !from_portal(&s, &webview) {
        return;
    }
    if s.dry {
        log("ALIVE", json!({"url": url, "portal": portal}));
    }
    // علامة من صفحة البوابة نفسها (أو تنقل داخلها بعد البدء)؛ صفحة خطأ المحرك لا ترسلها
    if portal {
        s.watch.lock().unwrap().alive = true;
    }
}

#[tauri::command]
async fn activated(app: AppHandle, webview: Webview, token: String, next: String) -> Result<(), ()> {
    let s = shared(&app);
    if !from_portal(&s, &webview) || token.len() != 48 || !token.bytes().all(|b| b.is_ascii_alphanumeric()) {
        return Err(());
    }
    store::set_license(&s, Some(&token));
    s.persist();
    check(&app, false).await;
    if s.screen.lock().unwrap().is_none() && s.same_origin(&next) {
        go(&app, &next);
    }
    Ok(())
}

#[tauri::command]
fn queue_save(app: AppHandle, webview: Webview, key: String, json: String) -> Result<(), ()> {
    let s = shared(&app);
    if !from_portal(&s, &webview) {
        return Err(());
    }
    queue::save(&s.queue_dir(), &s.origin(), &key, &json).map_err(|_| ())
}

#[tauri::command]
fn queue_load(app: AppHandle, webview: Webview, key: String) -> Option<String> {
    let s = shared(&app);
    from_portal(&s, &webview).then(|| queue::load(&s.queue_dir(), &s.origin(), &key)).flatten()
}

#[tauri::command]
async fn print(app: AppHandle, webview: Webview, url: String, page: String, frame: bool) -> Result<String, ()> {
    let s = shared(&app);
    if !from_portal(&s, &webview) || !s.same_origin(&url) || webview.label().starts_with("print-") {
        return Err(());
    }
    if frame {
        // الإطار المخفي (إيصال أو تذكرة تطبع نفسها) يُحمَّل في نافذة مخفية ويُقاس فيها ثم يُطبع
        print::print_url(&app, &url, &page);
        return Ok("sent".into());
    }
    print::print_webview(&app, &webview, &url, &page).await
}

#[tauri::command]
async fn print_ready(app: AppHandle, webview: Webview, page: String) -> Result<String, ()> {
    let s = shared(&app);
    let Some(url) = s.print_windows.lock().unwrap().get(webview.label()).cloned() else { return Err(()) };
    if !from_portal(&s, &webview) {
        return Err(());
    }
    let r = print::print_webview(&app, &webview, &url, &page).await;
    let w = webview.window();
    tauri::async_runtime::spawn(async move {
        tokio::time::sleep(Duration::from_millis(800)).await;
        let _ = w.destroy();
    });
    s.print_windows.lock().unwrap().remove(webview.label());
    r
}

#[tauri::command]
async fn drawer(app: AppHandle, webview: Webview) -> Result<(), String> {
    let s = shared(&app);
    if !from_portal(&s, &webview) {
        return Err("origin".into());
    }
    print::raw(&app, Role::Receipt, lfeen_core::escpos::drawer_kick()).await
}

#[tauri::command]
async fn raw_print(app: AppHandle, webview: Webview, data: String, kind: String) -> Result<(), String> {
    let s = shared(&app);
    if !from_portal(&s, &webview) {
        return Err("origin".into());
    }
    let bytes = lfeen_core::escpos::decode_raw(&data).ok_or("data")?;
    print::raw(&app, if kind == "kitchen" { Role::Kitchen } else { Role::Receipt }, bytes).await
}

// ===== الشاشات المحلية =====

fn from_local(w: &Webview) -> bool {
    w.url().is_ok_and(|u| u.as_str().starts_with(local_base()))
}

#[tauri::command]
fn ui_info(app: AppHandle, webview: Webview) -> Value {
    let s = shared(&app);
    if !from_local(&webview) {
        return Value::Null;
    }
    let c = s.cfg.lock().unwrap().clone();
    let lang = s.lang();
    let printers: Vec<Value> = s.printers.lock().unwrap().iter().map(|p| json!({"name": p.name, "label": p.label()})).collect();
    json!({
        "pending": queue::pending(&s.queue_dir()),
        "lang": lang,
        "server": c.server,
        "version": VERSION,
        "left": license::offline_left_ms(c.last_ok, c.offline_hours.unwrap_or(license::DEFAULT_OFFLINE_HOURS), chrono::Utc::now().timestamp_millis()),
        "strings": i18n::strings(&lang),
        "printers": printers,
    })
}

#[tauri::command]
async fn ui_action(app: AppHandle, webview: Webview, action: String, value: Option<String>) {
    let s = shared(&app);
    if !from_local(&webview) {
        return;
    }
    if webview.label() == "ask" {
        // اختيار الطابعة: الاسم أو null للإلغاء
        if let Some(tx) = s.ask_reply.lock().unwrap().take() {
            let _ = tx.send(if action == "printer" { value } else { None });
        }
        let _ = webview.window().destroy();
        return;
    }
    let screen = s.screen.lock().unwrap().clone();
    let failed = s.failed_url.lock().unwrap().clone();
    match action.as_str() {
        "link" => {
            *s.screen.lock().unwrap() = None;
            go(&app, &link_url(&s));
        }
        "retry" if screen.as_deref() == Some("noconn") && failed.is_some() => open_app(&app, failed),
        "retry" => {
            show_screen(&app, "checking", &[]);
            check(&app, true).await;
        }
        "pos" => open_app(&app, None),
        "subscription" => {
            *s.screen.lock().unwrap() = None;
            go(&app, &format!("{}/settings/subscription", s.origin()));
        }
        "server" => {
            set_server(&app, value.as_deref().unwrap_or(""));
        }
        _ => {}
    }
}

/// يسأل الكاشير عن الطابعة في نافذة صغيرة (الحقيقية أولًا وPDF آخرًا). سؤال واحد في كل مرة، والإلغاء لا يطبع
pub async fn ask_printer(app: &AppHandle, role: Role, names: Vec<String>) -> Option<String> {
    let s = shared(app);
    let _one = s.asking.lock().await;
    // سؤال سابق اختار طابعة لهذا الدور أثناء الانتظار
    let saved = {
        let c = s.cfg.lock().unwrap();
        if role == Role::Kitchen { c.kitchen_printer.clone() } else { c.receipt_printer.clone() }
    };
    if let Some(p) = saved.filter(|p| names.contains(p)) {
        return Some(p);
    }
    let shown: Vec<String> = names.into_iter().take(8).collect();
    if s.dry {
        log("PRINTER_ASK", json!({"kind": role, "options": shown}));
        return shown.first().cloned().map(|p| save_choice(app, role, p));
    }
    let (tx, rx) = tokio::sync::oneshot::channel();
    *s.ask_reply.lock().unwrap() = Some(tx);
    let mut u = Url::parse(&format!("{}/ask.html", local_base())).unwrap();
    u.query_pairs_mut().append_pair("kind", if role == Role::Kitchen { "kitchen" } else { "receipt" }).append_pair("names", &serde_json::to_string(&shown).unwrap());
    let mut b = WebviewWindowBuilder::new(app, "ask", WebviewUrl::App(PathBuf::from("ask.html"))).title(s.t("appName")).inner_size(460.0, 560.0).resizable(false).always_on_top(true).center();
    if let Some(m) = main_window(app) {
        b = match b.parent(&m) {
            Ok(b) => b,
            Err(_) => return None,
        };
    }
    match b.build() {
        Ok(w) => {
            let _ = w.navigate(u);
        }
        Err(_) => return None,
    }
    let choice = rx.await.ok().flatten()?;
    shown.contains(&choice).then(|| save_choice(app, role, choice))
}

fn save_choice(app: &AppHandle, role: Role, name: String) -> String {
    let s = shared(app);
    {
        let mut c = s.cfg.lock().unwrap();
        if role == Role::Kitchen { c.kitchen_printer = Some(name.clone()) } else { c.receipt_printer = Some(name.clone()) }
    }
    s.persist();
    menu::build(app);
    name
}

/// اسم الطابعة، أو Some(None) لطابعة النظام، أو None إن ألغى الكاشير الاختيار (فلا يُطبع شيء)
pub async fn printer_for(app: &AppHandle, role: Role) -> Option<Option<String>> {
    let s = shared(app);
    if s.printers.lock().unwrap().is_empty() {
        print::refresh_printers(app);
    }
    let r = {
        let c = s.cfg.lock().unwrap();
        let list = s.printers.lock().unwrap();
        let (chosen, fallback) = match role {
            Role::Kitchen => (c.kitchen_printer.clone(), c.receipt_printer.clone()),
            Role::Receipt => (c.receipt_printer.clone(), None),
        };
        printing::resolve_printer(&list, role, chosen.as_deref(), fallback.as_deref())
    };
    match r {
        Resolved::Use(name) => Some(name),
        Resolved::Ask(_) if !s.cfg.lock().unwrap().silent => Some(None), // نافذة الطباعة ستظهر وفيها الاختيار
        Resolved::Ask(names) => ask_printer(app, role, names).await.map(Some),
    }
}

pub fn message(app: &AppHandle, title: &str, body: &str, kind: MessageDialogKind) {
    let mut d = app.dialog().message(body).title(title).kind(kind);
    if let Some(m) = main_window(app) {
        d = d.parent(&m);
    }
    d.show(|_| {});
}

/// سؤال بزرين: true للأول
pub async fn confirm(app: &AppHandle, title: &str, body: &str, yes: &str, no: &str) -> bool {
    let (tx, rx) = tokio::sync::oneshot::channel();
    let mut d = app.dialog().message(body).title(title).kind(MessageDialogKind::Info).buttons(MessageDialogButtons::OkCancelCustom(yes.into(), no.into()));
    if let Some(m) = main_window(app) {
        d = d.parent(&m);
    }
    d.show(move |ok| {
        let _ = tx.send(ok);
    });
    rx.await.unwrap_or(false)
}

pub fn status(app: &AppHandle) {
    let s = shared(app);
    let c = s.cfg.lock().unwrap().clone();
    let lang = s.lang();
    let at = c
        .last_ok
        .and_then(chrono::DateTime::from_timestamp_millis)
        .map(|d| d.with_timezone(&chrono::Local).format("%Y-%m-%d %H:%M").to_string())
        .unwrap_or_else(|| t(&lang, "licenseNever"));
    let body = if s.license().is_some() { tv(&lang, "licenseOk", &[("store", c.store.as_deref().unwrap_or("—")), ("at", &at)]) } else { t(&lang, "welcomeBody") };
    message(app, &t(&lang, "licenseStatus"), &format!("{body}\n\n{}\n{}", c.server, c.device_id), MessageDialogKind::Info);
}

pub async fn unlink(app: &AppHandle) {
    let s = shared(app);
    if !confirm(app, &s.t("appName"), &s.t("unlinkConfirm"), &s.t("unlink"), &s.t("cancel")).await {
        return;
    }
    wipe(app);
    s.persist();
    show_screen(app, "welcome", &[]);
}

pub fn about(app: &AppHandle) {
    let s = shared(app);
    message(app, &s.t("about"), &format!("{}\n{} {VERSION} (Tauri)\n© RoyDigi", s.t("appName"), s.t("version")), MessageDialogKind::Info);
}
