//! القوائم (كما في Electron): تحرير، وعرض (إعادة التحميل Ctrl+R، وملء الشاشة F11، والتكبير)، ونافذة (نقطة البيع
//! Ctrl+1، ولوحة التحكم Ctrl+2، والمطبخ Ctrl+3)، والطباعة (الصامتة، والطابعات، والاختبار، والدرج)، والجهاز
//! (حالة الترخيص، والاشتراك، واللغة، وعنوان الخادم، وفك الربط). تُبنى من جديد عند تغيير اللغة أو الطابعات.

use lfeen_core::printing::{self, Resolved, Role};
use tauri::menu::{CheckMenuItemBuilder, Menu, MenuBuilder, MenuEvent, MenuItemBuilder, Submenu, SubmenuBuilder};
use tauri::{AppHandle, Manager, Wry};

use crate::{print, shared};

fn printer_menu(app: &AppHandle, role: Role) -> tauri::Result<Submenu<Wry>> {
    let s = shared(app);
    let key = if role == Role::Kitchen { "kitchenPrinter" } else { "receiptPrinter" };
    let (chosen, fallback) = {
        let c = s.cfg.lock().unwrap();
        match role {
            Role::Kitchen => (c.kitchen_printer.clone(), c.receipt_printer.clone()),
            Role::Receipt => (c.receipt_printer.clone(), None),
        }
    };
    let printers = s.printers.lock().unwrap().clone();
    // «تلقائي» يعرض الطابعة التي يختارها التطبيق، أو أنه سيسأل عند أول طباعة
    let auto = match printing::resolve_printer(&printers, role, None, fallback.as_deref()) {
        Resolved::Ask(_) => s.t("askOnFirstPrint"),
        Resolved::Use(Some(n)) => printers.iter().find(|p| p.name == n).map(|p| p.label().to_string()).unwrap_or(n),
        Resolved::Use(None) => s.t("defaultPrinter"),
    };
    let lang = s.lang();
    let mut b = SubmenuBuilder::new(app, s.t(key)).item(
        &CheckMenuItemBuilder::with_id(format!("{key}:"), lfeen_core::i18n::tv(&lang, "autoPrinter", &[("name", &auto)]))
            .checked(chosen.is_none())
            .build(app)?,
    );
    for (i, p) in printers.iter().enumerate() {
        b = b.item(&CheckMenuItemBuilder::with_id(format!("{key}:{i}"), p.label()).checked(chosen.as_deref() == Some(p.name.as_str())).build(app)?);
    }
    if printers.is_empty() {
        b = b.item(&MenuItemBuilder::new(s.t("noPrinters")).enabled(false).build(app)?);
    }
    b.build()
}

fn menu(app: &AppHandle) -> tauri::Result<Menu<Wry>> {
    let s = shared(app);
    let l = |k: &str| s.t(k);
    let item = |id: &str, label: String, acc: Option<&str>| {
        let mut b = MenuItemBuilder::with_id(id, label);
        if let Some(a) = acc {
            b = b.accelerator(a);
        }
        b.build(app)
    };
    let mac = cfg!(target_os = "macos");
    let mut m = MenuBuilder::new(app);
    if mac {
        m = m.item(&SubmenuBuilder::new(app, l("appName")).item(&item("about", l("about"), None)?).separator().hide().hide_others().separator().item(&item("quit", l("quit"), Some("CmdOrCtrl+Q"))?).build()?);
    }
    m = m.item(&SubmenuBuilder::new(app, l("menuEdit")).undo().redo().separator().cut().copy().paste().select_all().build()?);
    m = m.item(
        &SubmenuBuilder::new(app, l("menuView"))
            .item(&item("reload", l("reload"), Some("CmdOrCtrl+R"))?)
            .item(&item("fullscreen", l("fullscreen"), Some(if mac { "Ctrl+Cmd+F" } else { "F11" }))?)
            .separator()
            .item(&item("zoom_in", l("zoomIn"), Some("CmdOrCtrl+="))?)
            .item(&item("zoom_out", l("zoomOut"), Some("CmdOrCtrl+-"))?)
            .item(&item("zoom_reset", l("zoomReset"), Some("CmdOrCtrl+0"))?)
            .build()?,
    );
    m = m.item(
        &SubmenuBuilder::new(app, l("menuWindow"))
            .item(&item("pos", l("pos"), Some("CmdOrCtrl+1"))?)
            .item(&item("dashboard", l("dashboard"), Some("CmdOrCtrl+2"))?)
            .item(&item("kitchen", l("kitchen"), Some("CmdOrCtrl+3"))?)
            .separator()
            .minimize()
            .build()?,
    );
    let silent = s.cfg.lock().unwrap().silent;
    m = m.item(
        &SubmenuBuilder::new(app, l("menuPrint"))
            .item(&CheckMenuItemBuilder::with_id("silent", l("silentPrint")).checked(silent).build(app)?)
            .item(&printer_menu(app, Role::Receipt)?)
            .item(&printer_menu(app, Role::Kitchen)?)
            .separator()
            .item(&item("test_receipt", format!("{} — {}", l("testPrint"), l("receiptPrinter")), None)?)
            .item(&item("test_kitchen", format!("{} — {}", l("testPrint"), l("kitchenPrinter")), None)?)
            .item(&item("drawer", l("openDrawer"), None)?)
            .separator()
            .item(&item("refresh_printers", l("refreshPrinters"), None)?)
            .build()?,
    );
    let lang = s.lang();
    let mut dev = SubmenuBuilder::new(app, l("menuDevice"))
        .item(&item("status", l("licenseStatus"), None)?)
        .item(&item("subscription", l("subscription"), None)?)
        .separator()
        .item(
            &SubmenuBuilder::new(app, l("language"))
                .item(&CheckMenuItemBuilder::with_id("lang:ar", "العربية").checked(lang == "ar").build(app)?)
                .item(&CheckMenuItemBuilder::with_id("lang:en", "English").checked(lang == "en").build(app)?)
                .build()?,
        )
        .item(&item("server", l("changeServer"), None)?)
        .item(&item("unlink", l("unlink"), None)?);
    if !mac {
        dev = dev.separator().item(&item("about", l("about"), None)?).item(&item("quit", l("quit"), None)?);
    }
    m.item(&dev.build()?).build()
}

pub fn build(app: &AppHandle) {
    match menu(app) {
        Ok(m) => {
            let _ = app.set_menu(m);
        }
        Err(e) => crate::log("MENU", serde_json::json!({"error": e.to_string()})),
    }
}

pub fn on_event(app: &AppHandle, event: MenuEvent) {
    let s = shared(app);
    let id = event.id().as_ref().to_string();
    let main = app.get_webview_window("main");
    let screen = s.screen.lock().unwrap().clone();
    let portal = s.license().is_some() && (screen.is_none() || screen.as_deref() == Some("noconn"));
    let go = |path: &str| {
        if portal {
            crate::open_app(app, Some(format!("{}{path}", s.origin())));
        }
    };
    let zoom = |f: Option<f64>| {
        let mut z = s.zoom.lock().unwrap();
        *z = f.map_or(1.0, |f| (*z * f).clamp(0.5, 3.0));
        if let Some(w) = &main {
            let _ = w.set_zoom(*z);
        }
    };
    match id.as_str() {
        "reload" => match screen.as_deref() {
            Some("noconn") => crate::open_app(app, s.failed_url.lock().unwrap().clone()),
            Some(_) => {
                let a = app.clone();
                tauri::async_runtime::spawn(async move { crate::check(&a, true).await });
            }
            None => {
                if let Some(w) = &main {
                    let _ = w.reload();
                }
            }
        },
        "fullscreen" => {
            if let Some(w) = &main {
                let _ = w.set_fullscreen(!w.is_fullscreen().unwrap_or(false));
            }
        }
        "zoom_in" => zoom(Some(1.1)),
        "zoom_out" => zoom(Some(1.0 / 1.1)),
        "zoom_reset" => zoom(None),
        "pos" => go("/pos"),
        "dashboard" => go("/"),
        "kitchen" => {
            if portal {
                let label = format!("kitchen-{}", s.seq.fetch_add(1, std::sync::atomic::Ordering::Relaxed));
                let _ = crate::new_window(app, &label, &format!("{}/kitchen", s.origin()), false);
            }
        }
        "silent" => {
            let mut c = s.cfg.lock().unwrap();
            c.silent = !c.silent;
            drop(c);
            s.persist();
            build(app);
        }
        "test_receipt" => print::test_print(app, Role::Receipt),
        "test_kitchen" => print::test_print(app, Role::Kitchen),
        "drawer" => print::open_drawer(app),
        "refresh_printers" => {
            print::refresh_printers(app);
            build(app);
        }
        "status" => crate::status(app),
        "subscription" => {
            if s.license().is_some() {
                *s.screen.lock().unwrap() = None;
                crate::go(app, &format!("{}/settings/subscription", s.origin()));
            }
        }
        "lang:ar" | "lang:en" => {
            let lang = &id[5..];
            *s.lang.lock().unwrap() = lang.into();
            s.cfg.lock().unwrap().lang = Some(lang.into());
            s.persist();
            build(app);
            if let Some(sc) = screen {
                crate::show_screen(app, &sc, &[]);
            }
        }
        "server" => {
            let sc = if s.license().is_some() { screen.unwrap_or_else(|| "welcome".into()) } else { "welcome".into() };
            crate::show_screen(app, &sc, &[("edit", "1")]);
        }
        "unlink" => {
            let a = app.clone();
            tauri::async_runtime::spawn(async move { crate::unlink(&a).await });
        }
        "about" => crate::about(app),
        "quit" => app.exit(0),
        other => {
            // اختيار طابعة: receiptPrinter:<رقم> أو receiptPrinter: (تلقائي)
            if let Some((key, idx)) = other.split_once(':') {
                let name = idx.parse::<usize>().ok().and_then(|i| s.printers.lock().unwrap().get(i).map(|p| p.name.clone()));
                {
                    let mut c = s.cfg.lock().unwrap();
                    match key {
                        "receiptPrinter" => c.receipt_printer = name,
                        "kitchenPrinter" => c.kitchen_printer = name,
                        _ => return,
                    }
                }
                s.persist();
                build(app);
            }
        }
    }
}
