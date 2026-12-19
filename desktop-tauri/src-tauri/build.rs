fn main() {
    // أوامر التطبيق: كل أمر له صلاحية allow-<الأمر> تُمنح في capabilities (الشاشات المحلية) أو وقت التشغيل لأصل الخادم
    tauri_build::try_build(tauri_build::Attributes::new().app_manifest(tauri_build::AppManifest::new().commands(&[
        "alive",
        "activated",
        "queue_save",
        "queue_load",
        "print",
        "print_ready",
        "drawer",
        "raw_print",
        "ui_info",
        "ui_action",
    ])))
    .expect("tauri build");
}
