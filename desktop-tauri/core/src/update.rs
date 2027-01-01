//! التحديث التلقائي: حين يرد الخادم بإصدار أحدث تُنزّل النسخة المثبّت برمز ترخيصها
//! (GET /api/v1/desktop/update/{platform}) وتتحقق من توقيعه (ed25519، رأس X-Desktop-Signature) بالمفتاح العام
//! المضمَّن في التطبيق قبل تشغيله، ثم تثبّته فوق نفسها بعد موافقة الكاشير، فيبقى الجهاز مربوطًا.

use base64::Engine;
use ed25519_dalek::{Signature, Verifier, VerifyingKey};

/// أصغر من ميغابايت = رد خطأ لا مثبّت
pub const MIN_BYTES: u64 = 1024 * 1024;

pub fn file_for(platform: &str) -> Option<&'static str> {
    match platform {
        "win32" => Some("LFEEN-POS-Setup.exe"),
        "darwin" => Some("LFEEN-POS.dmg"),
        _ => None,
    }
}

#[derive(Debug, PartialEq, Eq)]
pub enum Rejected {
    Status,
    OtherVersion,
    Size,
    Signature,
}

/// يقرر قبول الملف المنزّل: الرد 200، والإصدار المطلوب نفسه، والحجم كاملًا، والتوقيع صحيحًا
pub fn accept(status: u16, served_version: Option<&str>, wanted: &str, expected_len: Option<u64>, body: &[u8], signature_b64: Option<&str>, public_key_b64: &str) -> Result<(), Rejected> {
    if status != 200 {
        return Err(Rejected::Status);
    }
    if served_version.is_some_and(|v| !wanted.is_empty() && v != wanted) {
        return Err(Rejected::OtherVersion); // نُشر إصدار آخر أثناء التنزيل: يُعاد في الفحص التالي
    }
    let len = body.len() as u64;
    if len < MIN_BYTES || expected_len.is_some_and(|e| e != len) {
        return Err(Rejected::Size);
    }
    if !verify(body, signature_b64.unwrap_or(""), public_key_b64) {
        return Err(Rejected::Signature);
    }
    Ok(())
}

/// توقيع ed25519 للملف كله (64 بايت بترميز base64) بالمفتاح العام (32 بايت base64)
pub fn verify(body: &[u8], signature_b64: &str, public_key_b64: &str) -> bool {
    let b64 = base64::engine::general_purpose::STANDARD;
    let (Ok(sig), Ok(key)) = (b64.decode(signature_b64.trim()), b64.decode(public_key_b64.trim())) else { return false };
    let (Ok(sig), Ok(key)) = (<[u8; 64]>::try_from(sig.as_slice()), <[u8; 32]>::try_from(key.as_slice())) else { return false };
    let Ok(key) = VerifyingKey::from_bytes(&key) else { return false };
    key.verify(body, &Signature::from_bytes(&sig)).is_ok()
}

/// حزمة التطبيق الحالية في ماك (…/LFEEN POS.app) من مسار الملف التنفيذي
pub fn mac_bundle(exec_path: &str) -> Option<String> {
    let i = exec_path.find(".app/Contents/MacOS/")?;
    Some(exec_path[..i + 4].to_string())
}

fn q(v: &str) -> String {
    format!("'{}'", v.replace('\'', "'\\''"))
}

/// سكربت ماك: ينتظر خروج التطبيق، ثم يفتح dmg وينسخ التطبيق فوق الحالي ويفتحه، وإلا يفتح dmg للكاشير
pub fn mac_script(dmg: &str, bundle: &str, pid: u32) -> String {
    [
        "#!/bin/sh".to_string(),
        format!("while kill -0 {pid} 2>/dev/null; do sleep 0.5; done"),
        "MNT=$(mktemp -d /tmp/lfeen-pos.XXXXXX)".into(),
        format!("hdiutil attach -nobrowse -quiet -mountpoint \"$MNT\" {} || {{ open {}; exit 1; }}", q(dmg), q(dmg)),
        "APP=$(ls -d \"$MNT\"/*.app | head -n 1)".into(),
        format!("if [ -n \"$APP\" ] && rm -rf {b} && ditto \"$APP\" {b}; then", b = q(bundle)),
        format!("  xattr -dr com.apple.quarantine {} 2>/dev/null", q(bundle)),
        "  hdiutil detach -quiet \"$MNT\"".into(),
        format!("  rm -f {}", q(dmg)),
        format!("  open {}", q(bundle)),
        "else".into(),
        "  hdiutil detach -quiet \"$MNT\"".into(),
        format!("  open {}", q(dmg)),
        "fi".into(),
        "rm -f \"$0\"".into(),
        String::new(),
    ]
    .join("\n")
}

#[cfg(test)]
mod tests {
    use super::*;
    use ed25519_dalek::{Signer, SigningKey};

    fn keys() -> (SigningKey, String) {
        let sk = SigningKey::from_bytes(&[7u8; 32]);
        let pk = base64::engine::general_purpose::STANDARD.encode(sk.verifying_key().to_bytes());
        (sk, pk)
    }

    #[test]
    fn a_signed_full_installer_of_the_wanted_version_is_accepted() {
        let (sk, pk) = keys();
        let body = vec![1u8; 2 * 1024 * 1024];
        let sig = base64::engine::general_purpose::STANDARD.encode(sk.sign(&body).to_bytes());
        assert_eq!(accept(200, Some("2.0.0"), "2.0.0", Some(body.len() as u64), &body, Some(&sig), &pk), Ok(()));
        assert_eq!(accept(200, None, "2.0.0", None, &body, Some(&sig), &pk), Ok(()));
    }

    #[test]
    fn refused_tiny_other_version_or_unsigned_installers_are_not_run() {
        let (sk, pk) = keys();
        let body = vec![1u8; 2 * 1024 * 1024];
        let sig = base64::engine::general_purpose::STANDARD.encode(sk.sign(&body).to_bytes());
        assert_eq!(accept(403, None, "2.0.0", None, &body, Some(&sig), &pk), Err(Rejected::Status));
        assert_eq!(accept(200, Some("2.1.0"), "2.0.0", None, &body, Some(&sig), &pk), Err(Rejected::OtherVersion));
        assert_eq!(accept(200, None, "2.0.0", None, &body[..1000], Some(&sig), &pk), Err(Rejected::Size));
        assert_eq!(accept(200, None, "2.0.0", Some(5 * 1024 * 1024), &body, Some(&sig), &pk), Err(Rejected::Size));
        assert_eq!(accept(200, None, "2.0.0", None, &body, None, &pk), Err(Rejected::Signature));
        let mut tampered = body.clone();
        tampered[100] = 9;
        assert_eq!(accept(200, None, "2.0.0", None, &tampered, Some(&sig), &pk), Err(Rejected::Signature));
        let other = base64::engine::general_purpose::STANDARD.encode(SigningKey::from_bytes(&[8u8; 32]).verifying_key().to_bytes());
        assert_eq!(accept(200, None, "2.0.0", None, &body, Some(&sig), &other), Err(Rejected::Signature));
        assert_eq!(file_for("linux"), None);
    }

    #[test]
    fn mac_update_replaces_the_running_bundle_after_exit_and_falls_back_to_the_dmg() {
        assert_eq!(mac_bundle("/Applications/LFEEN POS.app/Contents/MacOS/lfeen-pos").as_deref(), Some("/Applications/LFEEN POS.app"));
        assert_eq!(mac_bundle("/usr/bin/x"), None);
        let sh = mac_script("/u/it's.dmg", "/Applications/LFEEN POS.app", 42);
        assert!(sh.contains("while kill -0 42"));
        assert!(sh.contains("ditto \"$APP\" '/Applications/LFEEN POS.app'"));
        assert!(sh.contains("open '/u/it'\\''s.dmg'")); // اقتباس آمن
    }
}
