'use strict';
// يعمل في كل صفحة وإطار (معزول عن الصفحة). البوابة تأخذ sabeelDesktop (الربط) وتحويل window.print إلى طباعة التطبيق،
// والشاشات المحلية تأخذ desktopUi. لا يُكشف شيء لأي أصل آخر.
const { contextBridge, ipcRenderer, webFrame } = require('electron');

const arg = (k) => {
  const a = process.argv.find((x) => x.startsWith(`--${k}=`));
  return a ? a.slice(k.length + 3) : '';
};
const origin = arg('lfeen-origin');
const version = arg('lfeen-version');

if (location.protocol === 'file:') {
  contextBridge.exposeInMainWorld('desktopUi', {
    send: (action, value) => ipcRenderer.send('ui', { action, value }),
    info: () => ipcRenderer.invoke('ui-info'),
  });
} else if (origin && location.origin === origin) {
  if (window === window.top) {
    contextBridge.exposeInMainWorld('sabeelDesktop', {
      version,
      platform: process.platform,
      activated: (token, next) => ipcRenderer.send('activated', { token: String(token), next: String(next || '') }),
      // نسخة احتياطية لطابور البيع دون اتصال في ملف على الجهاز (main.js)
      queue: {
        save: (key, json) => ipcRenderer.send('queue-save', { key: String(key), json: String(json) }),
        load: (key) => ipcRenderer.invoke('queue-load', String(key)),
      },
    });
  }
  // مقاس الصفحة الذي كتبه الإيصال (72x183 ملم) يُرسل مع الطلب، فيطبعه التطبيق بالمقاس نفسه (TAS-3273)
  contextBridge.exposeInMainWorld('__lfeenPrint', () => ipcRenderer.send('print', { page: String(document.documentElement.dataset.printPage || '') }));
  webFrame.executeJavaScript('window.print = function () { window.__lfeenPrint(); };');
}
