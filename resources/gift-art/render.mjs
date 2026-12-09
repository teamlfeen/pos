// يصوّر كل عنصر في صفحة render.php إلى PNG بخلفية شفافة: node render.mjs <art.html> <outDir> [chromium]
import { chromium } from 'playwright-core';
const [,, file, outDir, exe] = process.argv;
const browser = await chromium.launch(exe ? { executablePath: exe } : {});
const page = await browser.newPage({ deviceScaleFactor: 1.5 });
await page.goto('file://' + file);
for (const id of await page.$$eval('[id]', els => els.map(e => e.id))) {
    await page.locator('#' + id).screenshot({ path: `${outDir}/${id}.png`, omitBackground: true });
}
await browser.close();
