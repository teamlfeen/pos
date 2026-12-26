//! ماك: الطابعات من CUPS (lpstat/lpoptions)، والطباعة بـ NSPrintOperation من WKWebView نفسه دون لوحة الطباعة،
//! بالطابعة والمقاس المحددين وبلا هوامش. والأوامر الخام بـ `lp -o raw`.

use std::process::Stdio;

use lfeen_core::printing::{PrintJob, Printer};
use objc2::rc::Retained;
use objc2::runtime::AnyObject;
use objc2::{msg_send, MainThreadMarker};
use objc2_app_kit::{NSPrintInfo, NSPrintOperation, NSPrinter, NSPrintingPaginationMode, NSWindow};
use objc2_foundation::{NSSize, NSString};
use objc2_web_kit::WKWebView;
use tauri::Webview;
use tokio::io::AsyncWriteExt;

const MM_TO_PT: f64 = 72.0 / 25.4;

fn run(cmd: &str, args: &[&str]) -> String {
    std::process::Command::new(cmd).args(args).output().map(|o| String::from_utf8_lossy(&o.stdout).into_owned()).unwrap_or_default()
}

/// قيمة خيار من مخرجات lpoptions: printer-info='XP-80C' printer-make-and-model='Generic 80mm'
fn option(text: &str, key: &str) -> String {
    let Some(i) = text.find(&format!("{key}=")) else { return String::new() };
    let rest = &text[i + key.len() + 1..];
    if let Some(r) = rest.strip_prefix('\'') {
        r.split('\'').next().unwrap_or("").to_string()
    } else {
        // قيمة بلا اقتباس تنتهي عند أول مسافة غير مسبوقة بـ \\
        let mut out = String::new();
        let mut chars = rest.chars();
        while let Some(c) = chars.next() {
            match c {
                '\\' => out.extend(chars.next()),
                c if c.is_whitespace() => break,
                c => out.push(c),
            }
        }
        out
    }
}

pub fn list() -> Vec<Printer> {
    let default = run("lpstat", &["-d"]).rsplit(':').next().unwrap_or("").trim().to_string();
    run("lpstat", &["-e"])
        .lines()
        .map(str::trim)
        .filter(|q| !q.is_empty())
        .map(|q| {
            let opts = run("lpoptions", &["-p", q]);
            let info = option(&opts, "printer-info");
            Printer {
                name: q.to_string(),
                display_name: if info.is_empty() { q.replace('_', " ") } else { info },
                model: option(&opts, "printer-make-and-model"),
                is_default: q == default,
            }
        })
        .collect()
}

pub async fn print(webview: &Webview, job: &PrintJob, display_name: Option<&str>) -> Result<(), String> {
    let (tx, rx) = tokio::sync::oneshot::channel::<Result<(), String>>();
    let job = job.clone();
    let display = display_name.map(str::to_owned);
    webview
        .with_webview(move |pv| unsafe {
            let r = (|| -> Result<(), String> {
                let _mtm = MainThreadMarker::new().ok_or("main thread")?;
                let wk: &WKWebView = &*(pv.inner() as *const WKWebView);
                let shared = NSPrintInfo::sharedPrintInfo();
                let info: Retained<NSPrintInfo> = msg_send![&*shared, copy];
                if let Some(name) = display.as_deref().or(job.printer.as_deref()) {
                    match NSPrinter::printerWithName(&NSString::from_str(name)) {
                        Some(p) => info.setPrinter(&p),
                        None => return Err(format!("printer not found: {name}")),
                    }
                }
                if let Some(p) = job.page {
                    info.setPaperSize(NSSize::new(p.width * MM_TO_PT, p.height * MM_TO_PT));
                }
                info.setTopMargin(0.0);
                info.setBottomMargin(0.0);
                info.setLeftMargin(0.0);
                info.setRightMargin(0.0);
                info.setHorizontallyCentered(false);
                info.setVerticallyCentered(false);
                info.setHorizontalPagination(NSPrintingPaginationMode::Fit);
                info.setVerticalPagination(NSPrintingPaginationMode::Automatic);
                let op: Retained<NSPrintOperation> = wk.printOperationWithPrintInfo(&info);
                op.setShowsPrintPanel(!job.silent);
                op.setShowsProgressPanel(false);
                // WKWebView يطبع صفحة فارغة إن لم يأخذ عرض العملية حجم الصفحة
                if let Some(view) = op.view() {
                    view.setFrame(wk.frame());
                }
                let window: &NSWindow = &*(pv.ns_window() as *const NSWindow);
                let none: Option<&AnyObject> = None;
                op.runOperationModalForWindow_delegate_didRunSelector_contextInfo(window, none, None, std::ptr::null_mut());
                Ok(())
            })();
            let _ = tx.send(r);
        })
        .map_err(|e| e.to_string())?;
    rx.await.map_err(|_| "print".to_string())?
}

pub async fn raw(printer: &str, bytes: &[u8]) -> Result<(), String> {
    let mut child = tokio::process::Command::new("lp")
        .args(["-d", printer, "-o", "raw", "-t", "LFEEN POS"])
        .stdin(Stdio::piped())
        .stdout(Stdio::null())
        .stderr(Stdio::piped())
        .spawn()
        .map_err(|e| e.to_string())?;
    if let Some(mut stdin) = child.stdin.take() {
        stdin.write_all(bytes).await.map_err(|e| e.to_string())?;
    }
    let out = child.wait_with_output().await.map_err(|e| e.to_string())?;
    if out.status.success() { Ok(()) } else { Err(String::from_utf8_lossy(&out.stderr).trim().to_string()) }
}

#[cfg(test)]
mod tests {
    use super::option;

    #[test]
    fn lpoptions_values_are_read_quoted_or_bare() {
        let t = "copies=1 printer-info='XP-80C Counter' printer-make-and-model='Generic 80mm Series' printer-is-shared=false";
        assert_eq!(option(t, "printer-info"), "XP-80C Counter");
        assert_eq!(option(t, "printer-make-and-model"), "Generic 80mm Series");
        assert_eq!(option("printer-info=Office\\ Laser x=1", "printer-info"), "Office Laser");
        assert_eq!(option(t, "missing"), "");
    }
}
