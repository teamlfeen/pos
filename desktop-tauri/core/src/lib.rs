//! قرارات «LFEEN POS» لسطح المكتب دون واجهة (TAS-3610): الترخيص، والتنقل، والطباعة، وطابور البيع دون اتصال،
//! والتحديث، وأوامر ESC/POS، والانتقال من نسخة Electron. كلها مختبرة بـ `cargo test -p lfeen-core`.

pub mod escpos;
pub mod i18n;
pub mod license;
pub mod migrate;
pub mod nav;
pub mod printing;
pub mod queue;
pub mod update;
