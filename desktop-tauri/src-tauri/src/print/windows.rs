//! ويندوز: الطابعات من مخزن الطباعة (EnumPrintersW)، والطباعة بـ WebView2 PrintAsync دون نافذة، بالطابعة والمقاس
//! المحددين وبلا هوامش ولا رأس وتذييل. والأوامر الخام (الدرج) بـ winspool بنوع RAW، فتعمل على أي حرارية ESC/POS.

use lfeen_core::printing::{PrintJob, Printer};
use tauri::Webview;
use webview2_com::Microsoft::Web::WebView2::Win32::{
    ICoreWebView2Environment6, ICoreWebView2PrintSettings2, ICoreWebView2_16, ICoreWebView2_2, COREWEBVIEW2_PRINT_DIALOG_KIND_BROWSER,
    COREWEBVIEW2_PRINT_STATUS, COREWEBVIEW2_PRINT_STATUS_PRINTER_UNAVAILABLE, COREWEBVIEW2_PRINT_STATUS_SUCCEEDED,
};
use webview2_com::PrintCompletedHandler;
use windows::core::{Interface, HSTRING, PCWSTR, PWSTR};
use windows::Win32::Graphics::Printing::{
    ClosePrinter, EndDocPrinter, EndPagePrinter, EnumPrintersW, GetDefaultPrinterW, OpenPrinterW, StartDocPrinterW, StartPagePrinter, WritePrinter, DOC_INFO_1W,
    PRINTER_ENUM_CONNECTIONS, PRINTER_ENUM_LOCAL, PRINTER_HANDLE, PRINTER_INFO_2W,
};

const MM_PER_INCH: f64 = 25.4;

unsafe fn wide(p: PWSTR) -> String {
    if p.is_null() { String::new() } else { p.to_string().unwrap_or_default() }
}

fn default_printer() -> String {
    unsafe {
        let mut len = 0u32;
        let _ = GetDefaultPrinterW(None, &mut len);
        if len == 0 {
            return String::new();
        }
        let mut buf = vec![0u16; len as usize];
        if GetDefaultPrinterW(Some(PWSTR(buf.as_mut_ptr())), &mut len).as_bool() {
            String::from_utf16_lossy(&buf[..(len as usize).saturating_sub(1)])
        } else {
            String::new()
        }
    }
}

pub fn list() -> Vec<Printer> {
    let default = default_printer();
    unsafe {
        let flags = PRINTER_ENUM_LOCAL | PRINTER_ENUM_CONNECTIONS;
        let (mut needed, mut count) = (0u32, 0u32);
        let _ = EnumPrintersW(flags, PCWSTR::null(), 2, None, &mut needed, &mut count);
        if needed == 0 {
            return Vec::new();
        }
        let mut buf = vec![0u8; needed as usize];
        if EnumPrintersW(flags, PCWSTR::null(), 2, Some(&mut buf), &mut needed, &mut count).is_err() {
            return Vec::new();
        }
        let items = std::slice::from_raw_parts(buf.as_ptr() as *const PRINTER_INFO_2W, count as usize);
        items
            .iter()
            .map(|i| {
                let name = wide(i.pPrinterName);
                Printer {
                    display_name: name.clone(),
                    model: format!("{} {}", wide(i.pDriverName), wide(i.pComment)).trim().to_string(),
                    is_default: name == default,
                    name,
                }
            })
            .collect()
    }
}

pub async fn print(webview: &Webview, job: &PrintJob, _display_name: Option<&str>) -> Result<(), String> {
    let (tx, rx) = tokio::sync::oneshot::channel::<Result<(), String>>();
    let job = job.clone();
    webview
        .with_webview(move |pv| unsafe {
            let tx = std::sync::Arc::new(std::sync::Mutex::new(Some(tx)));
            let send = |tx: &std::sync::Arc<std::sync::Mutex<Option<tokio::sync::oneshot::Sender<Result<(), String>>>>>, r: Result<(), String>| {
                if let Some(tx) = tx.lock().unwrap().take() {
                    let _ = tx.send(r);
                }
            };
            let r = (|| -> windows::core::Result<bool> {
                let core = pv.controller().CoreWebView2()?;
                let wv16: ICoreWebView2_16 = core.cast()?;
                if !job.silent {
                    wv16.ShowPrintUI(COREWEBVIEW2_PRINT_DIALOG_KIND_BROWSER)?;
                    return Ok(false);
                }
                let env: ICoreWebView2Environment6 = core.cast::<ICoreWebView2_2>()?.Environment()?.cast()?;
                let settings = env.CreatePrintSettings()?;
                settings.SetShouldPrintBackgrounds(true.into())?;
                settings.SetShouldPrintHeaderAndFooter(false.into())?;
                settings.SetMarginTop(0.0)?;
                settings.SetMarginBottom(0.0)?;
                settings.SetMarginLeft(0.0)?;
                settings.SetMarginRight(0.0)?;
                settings.SetScaleFactor(1.0)?;
                if let Some(p) = job.page {
                    settings.SetPageWidth(p.width / MM_PER_INCH)?;
                    settings.SetPageHeight(p.height / MM_PER_INCH)?;
                }
                if let Some(name) = job.printer.as_deref() {
                    let s2: ICoreWebView2PrintSettings2 = settings.cast()?;
                    let h = HSTRING::from(name);
                    s2.SetPrinterName(PCWSTR(h.as_ptr()))?;
                }
                let done = tx.clone();
                let handler = PrintCompletedHandler::create(Box::new(move |hr: windows::core::Result<()>, status: COREWEBVIEW2_PRINT_STATUS| {
                    send(&done, match (hr, status) {
                        (Err(e), _) => Err(e.message().to_string()),
                        (Ok(()), s) if s == COREWEBVIEW2_PRINT_STATUS_SUCCEEDED => Ok(()),
                        (Ok(()), s) if s == COREWEBVIEW2_PRINT_STATUS_PRINTER_UNAVAILABLE => Err("printer unavailable".into()),
                        (Ok(()), _) => Err("print failed".into()),
                    });
                    Ok(())
                }));
                wv16.Print(&settings, &handler)?; // PrintAsync في IDL: طباعة صامتة على الطابعة المحددة
                Ok(true)
            })();
            match r {
                Ok(true) => {}
                Ok(false) => send(&tx, Ok(())),
                Err(e) => send(&tx, Err(e.message().to_string())),
            }
        })
        .map_err(|e| e.to_string())?;
    rx.await.map_err(|_| "print".to_string())?
}

pub async fn raw(printer: &str, bytes: &[u8]) -> Result<(), String> {
    let (printer, bytes) = (printer.to_string(), bytes.to_vec());
    tokio::task::spawn_blocking(move || unsafe {
        let name = HSTRING::from(printer.as_str());
        let mut h = PRINTER_HANDLE::default();
        OpenPrinterW(PCWSTR(name.as_ptr()), &mut h, None).map_err(|e| e.message().to_string())?;
        let doc = HSTRING::from("LFEEN POS");
        let kind = HSTRING::from("RAW");
        let info = DOC_INFO_1W { pDocName: PWSTR(doc.as_ptr() as *mut u16), pOutputFile: PWSTR::null(), pDatatype: PWSTR(kind.as_ptr() as *mut u16) };
        let r = (|| {
            if StartDocPrinterW(h, 1, &info) == 0 {
                return Err("StartDocPrinter".to_string());
            }
            let _ = StartPagePrinter(h);
            let mut written = 0u32;
            let ok = WritePrinter(h, bytes.as_ptr() as *const _, bytes.len() as u32, &mut written).as_bool();
            let _ = EndPagePrinter(h);
            let _ = EndDocPrinter(h);
            if ok && written as usize == bytes.len() { Ok(()) } else { Err("WritePrinter".to_string()) }
        })();
        let _ = ClosePrinter(h);
        r
    })
    .await
    .map_err(|e| e.to_string())?
}
