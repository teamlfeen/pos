// رمز QR للفاتورة الضريبية المبسطة التي تصدر دون اتصال (BUG-5335): وسوم الهيئة 1-5 بصيغة TLV ثم base64،
// كما يبنيها الخادم (App\Zatca\Qr)، وتُرسم على الجهاز نفسه فلا تحتاج الطباعة إلى الإنترنت
import qrcode from 'qrcode-generator';

const tlv = (tags) => {
    const enc = new TextEncoder(), out = [];
    tags.forEach((v, i) => { const b = enc.encode(String(v)); out.push(i + 1, b.length, ...b); });
    return btoa(String.fromCharCode(...out));
};

// tags = [البائع، الرقم الضريبي، وقت الإصدار بتوقيت السعودية، الإجمالي، الضريبة]
window.zatcaQr = (tags) => {
    const data = tlv(tags), qr = qrcode(0, 'M');
    qr.addData(data, 'Byte'); qr.make();
    return {data, svg: qr.createSvgTag({cellSize: 4, margin: 0, scalable: true})};
};
