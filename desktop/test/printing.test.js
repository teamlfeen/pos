'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { choosePrinter, resolvePrinter, pageSize, printOptions } = require('../src/printing');

const office = { name: 'HP_LaserJet_M404', displayName: 'HP LaserJet Pro M404', description: '', options: {} };
const pdf = { name: 'Microsoft Print to PDF', displayName: 'Microsoft Print to PDF', options: {} };
const xp = { name: 'XP-80C', displayName: 'XP-80C', options: {} };
const epson = { name: 'EPSON_TM_T20III', displayName: 'EPSON TM-T20III Receipt', options: {} };
const kitchen = { name: 'POS-80 Kitchen', displayName: 'POS-80 Kitchen', options: {} };
const byModel = { name: 'printer_2', displayName: 'Counter', options: { 'printer-make-and-model': 'Generic 80mm Series' } };

test('the receipt printer is picked automatically: the thermal one, never an office or PDF printer', () => {
  assert.strictEqual(choosePrinter([office, pdf, xp], 'receipt'), 'XP-80C');
  assert.strictEqual(choosePrinter([pdf, office, epson], 'receipt'), 'EPSON_TM_T20III');
  assert.strictEqual(choosePrinter([office, byModel], 'receipt'), 'printer_2'); // من طراز الطابعة
  // لا حرارية: طابعة النظام الافتراضية (undefined)
  assert.strictEqual(choosePrinter([office, pdf], 'receipt'), undefined);
  assert.strictEqual(choosePrinter([], 'receipt'), undefined);
});

test('kitchen tickets go to the kitchen thermal printer, else to the receipt printer', () => {
  assert.strictEqual(choosePrinter([kitchen, xp], 'receipt'), 'XP-80C');
  assert.strictEqual(choosePrinter([xp, kitchen], 'kitchen'), 'POS-80 Kitchen');
  assert.strictEqual(choosePrinter([office, xp], 'kitchen'), 'XP-80C');
});

test('the cashier choice wins while that printer exists', () => {
  assert.strictEqual(choosePrinter([office, xp], 'receipt', 'HP_LaserJet_M404'), 'HP_LaserJet_M404');
  assert.strictEqual(choosePrinter([office, xp], 'receipt', 'Removed printer'), 'XP-80C');
  assert.strictEqual(choosePrinter([], 'receipt', 'XP-80C'), 'XP-80C'); // تعذّرت قراءة القائمة
});

test('the page size the receipt measured is sent in microns (72 or 48 mm wide x content height)', () => {
  assert.deepStrictEqual(pageSize('72x183'), { width: 72000, height: 183000 });
  assert.deepStrictEqual(pageSize('48x96'), { width: 48000, height: 96000 });
  assert.deepStrictEqual(pageSize('72x5'), { width: 72000, height: 20000 }); // أقصر من الحد
  assert.deepStrictEqual(pageSize('72x99999'), { width: 72000, height: 5000000 });
  for (const bad of ['', null, 'auto', '72mm', '300x100', '10x100', '72x', 'x183', '72x183;']) assert.strictEqual(pageSize(bad), null, String(bad));
});

test('print options: silent by default with an explicit page, else the printer default size (not A4)', () => {
  assert.deepStrictEqual(printOptions({ deviceName: 'XP-80C', page: '72x183' }), {
    silent: true, printBackground: true, deviceName: 'XP-80C', margins: { marginType: 'none' }, pageSize: { width: 72000, height: 183000 },
  });
  const a4 = printOptions({ silent: false, page: '' });
  assert.strictEqual(a4.silent, false);
  assert.strictEqual(a4.usePrinterDefaultPageSize, true);
  assert.strictEqual(a4.pageSize, undefined);
  assert.strictEqual(a4.deviceName, undefined);
});

test('an unknown receipt printer is asked once instead of printing silently to the system default or a PDF printer (BUG-3716)', () => {
  const unnamed = { name: 'Printer_USB', displayName: 'USB Printer', options: {} };
  const onenote = { name: 'OneNote (Desktop)', displayName: 'OneNote (Desktop)', options: {} };
  assert.deepStrictEqual(resolvePrinter([office, xp], 'receipt', null), { name: 'XP-80C' });
  assert.deepStrictEqual(resolvePrinter([pdf, unnamed, office], 'receipt', null), { ask: ['Printer_USB', 'HP_LaserJet_M404', 'Microsoft Print to PDF'] });
  assert.deepStrictEqual(resolvePrinter([pdf, onenote, unnamed], 'receipt', null), { name: 'Printer_USB' }); // الوحيدة الحقيقية
  assert.deepStrictEqual(resolvePrinter([pdf, unnamed, office], 'receipt', 'Printer_USB'), { name: 'Printer_USB' }); // المحفوظ لا يُسأل عنه
  assert.deepStrictEqual(resolvePrinter([pdf, unnamed, office], 'receipt', 'Gone'), { ask: ['Printer_USB', 'HP_LaserJet_M404', 'Microsoft Print to PDF'] });
  assert.deepStrictEqual(resolvePrinter([], 'receipt', null), { name: undefined });
});

test('kitchen tickets use the saved receipt printer before asking', () => {
  const unnamed = { name: 'Printer_USB', displayName: 'USB Printer', options: {} };
  assert.deepStrictEqual(resolvePrinter([unnamed, office], 'kitchen', null, 'Printer_USB'), { name: 'Printer_USB' });
  assert.deepStrictEqual(resolvePrinter([unnamed, office], 'kitchen', 'HP_LaserJet_M404', 'Printer_USB'), { name: 'HP_LaserJet_M404' });
  assert.ok(resolvePrinter([unnamed, office], 'kitchen', null, null).ask);
});
