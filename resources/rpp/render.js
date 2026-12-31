import { readFileSync } from 'node:fs';
import { buildRppHtml } from './template.js';

const data = JSON.parse(readFileSync(0, 'utf8'));
const type = process.argv[2];

async function render() {
    if (type === 'docx') {
        const { buildRppDocxBuffer } = await import('./docx.js');
        return buildRppDocxBuffer(data);
    }

    const { default: puppeteer } = await import('puppeteer-core');
    const browser = await puppeteer.launch({
        executablePath: process.argv[3],
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
    });
    try {
        const page = await browser.newPage();
        await page.setJavaScriptEnabled(false);
        await page.setOfflineMode(true);
        await page.setContent(buildRppHtml(data), { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        if (type === 'png') {
            await page.setViewport({ width: 794, height: 1123, deviceScaleFactor: 2 });
            return await page.screenshot({ type: 'png', fullPage: true });
        }
        return await page.pdf({
            format: 'A4',
            printBackground: true,
        });
    } finally {
        await browser.close();
    }
}

process.stdout.write(await render());
