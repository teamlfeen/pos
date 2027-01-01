//! أوامر ESC/POS خام: فتح درج النقود، وصفحة اختبار نصية. تُرسل إلى الطابعة مباشرة (winspool RAW في ويندوز،
//! و`lp -o raw` في ماك) فتعمل على أي طابعة حرارية من أي مصنّع، حتى حين لا يدعم تعريفها خيار فتح الدرج.

/// نبضة الدرج: ESC p m t1 t2 على الموصل 2 (m=0) ثم الموصل 5 (m=1)، فيعمل الدرج أيًا كان منفذه
pub fn drawer_kick() -> Vec<u8> {
    let mut v = vec![0x1B, 0x40]; // ESC @ تهيئة
    v.extend_from_slice(&[0x1B, 0x70, 0x00, 0x19, 0xFA]);
    v.extend_from_slice(&[0x1B, 0x70, 0x01, 0x19, 0xFA]);
    v
}

/// بايتات من base64 ترسلها الصفحة (lfeenPrint.raw)، بحد 256 كيلوبايت
pub fn decode_raw(b64: &str) -> Option<Vec<u8>> {
    use base64::Engine;
    let v = base64::engine::general_purpose::STANDARD.decode(b64.trim()).ok()?;
    (!v.is_empty() && v.len() <= 256 * 1024).then_some(v)
}

/// صفحة اختبار نصية (ASCII) لطابعة لا تطبع من الواجهة: اسم التطبيق والطابعة والوقت ثم قص الورق
pub fn test_page(printer: &str, when: &str) -> Vec<u8> {
    let ascii = |s: &str| s.chars().map(|c| if c.is_ascii() && !c.is_ascii_control() { c } else { '?' }).collect::<String>();
    let mut v = vec![0x1B, 0x40, 0x1B, 0x61, 0x01]; // تهيئة، توسيط
    v.extend_from_slice(&[0x1D, 0x21, 0x11]); // حجم مضاعف
    v.extend_from_slice(b"LFEEN POS\n");
    v.extend_from_slice(&[0x1D, 0x21, 0x00]);
    v.extend_from_slice(format!("{}\n{}\n\n\n", ascii(printer), ascii(when)).as_bytes());
    v.extend_from_slice(&[0x1D, 0x56, 0x42, 0x00]); // قص جزئي بعد التغذية
    v
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn the_drawer_pulse_is_the_standard_esc_p_on_both_pins() {
        let k = drawer_kick();
        assert!(k.windows(5).any(|w| w == [0x1B, 0x70, 0x00, 0x19, 0xFA]));
        assert!(k.windows(5).any(|w| w == [0x1B, 0x70, 0x01, 0x19, 0xFA]));
    }

    #[test]
    fn raw_bytes_from_the_page_are_bounded() {
        assert_eq!(decode_raw("G3AAGfo="), Some(vec![0x1B, 0x70, 0x00, 0x19, 0xFA]));
        assert_eq!(decode_raw(""), None);
        assert_eq!(decode_raw("!!"), None);
    }

    #[test]
    fn the_test_page_is_ascii_and_cuts() {
        let p = test_page("XP-80C طابعة", "2026-12-18 07:00");
        assert!(p.ends_with(&[0x1D, 0x56, 0x42, 0x00]));
        assert!(p.iter().all(|b| *b < 0x80 || *b == 0xFA));
    }
}
