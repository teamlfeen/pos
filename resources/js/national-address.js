// نتائج خرائط Google إلى حقول العنوان الوطني: يشترك فيه الكاشير (geo-picker) ونافذة العنوان في المتجر (store/address-dialog) — TAS-2791
// القراءة العكسية ترجع نتائج لمبانٍ متجاورة (الأقرب أولًا)، فلا يُخلط بينها: العنوان المختصر 4 أحرف ورقم المبنى نفسه،
// فنص لعنوان مختصر أرقامه غير رقم المبنى هو لمبنى مجاور ويُتجاهل هو ورقمه الإضافي.
export const toLatin = (t) => String(t || '').replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));

export function parseNational(results) {
    const get = (...types) => { for (const r of results) for (const c of r.address_components || []) if (types.some((t) => (c.types || []).includes(t))) return c.long_name || ''; return ''; };
    const v = { region: get('administrative_area_level_1').replace(/^منطقة\s+/, '').replace(/\s+(Province|Region)$/i, ''), city: get('locality', 'administrative_area_level_2'),
        district: get('sublocality_level_1', 'sublocality', 'neighborhood').replace(/^حي\s+/, ''), street: get('route'),
        postal_code: toLatin(get('postal_code')).match(/\d{5}/)?.[0] || '', building: '', additional_number: '', short_address: '' };
    // رقم المبنى: قد تضع Google في street_number العنوان كاملًا («7277 King Fahd Rd, Al Olaya, Riyadh 12212 3333»)، فيؤخذ الرقم في أوله فقط
    const num = toLatin(get('street_number')).trim();
    v.building = num.match(/^(\d{1,6})(?!\d)/)?.[1] || '';
    const texts = [num, ...results.map((r) => toLatin(r.formatted_address))].filter(Boolean);
    const sameBuilding = (t) => !v.building || new RegExp(`^${v.building}(?!\\d)`).test(t);
    // الصيغة الإنجليزية: «7277 King Fahd Rd, Al Olaya, Riyadh 12212 3333» = الرمز البريدي ثم الرقم الإضافي
    for (const t of texts) {
        const m = t.match(/(?:^|\s)(\d{5})\s+(\d{4})\s*(?:[،,]|$)/);
        if (m && sameBuilding(t) && (!v.postal_code || m[1] === v.postal_code)) { v.postal_code ||= m[1]; v.additional_number = m[2]; break; }
    }
    // الصيغة العربية: «GAUA2384، 2384 فراس ابن نضر، 6805 حي الاراك، جيزان 82635، السعودية»
    for (const t of texts) {
        const segs = t.split(/[،,]/).map((x) => x.trim());
        const i = segs.findIndex((x) => /^[A-Za-z]{4}\s?\d{4}$/.test(x));
        if (i < 0) continue;
        const code = segs[i].replace(/\s+/g, '').toUpperCase(), digits = code.slice(4);
        if (v.building && digits !== v.building) continue; // مبنى مجاور
        v.short_address = code; v.building ||= digits;
        v.additional_number ||= segs.slice(i + 1).map((x) => x.match(/^(\d{4})\s+\D/)?.[1]).find((n) => n && n !== digits && n !== v.postal_code) || '';
        break;
    }
    return v;
}

window.parseNationalAddress = parseNational;
