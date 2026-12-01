// Read-only layout checks for the public entry page and unauthenticated login.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = process.env.QA_URL || 'http://127.0.0.1:18138';
const output = path.join(__dirname, '../docs/verification/whatsapp-responsive-20261008');

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const checks = [], errors = [];
    try {
        for (const [width, height, theme] of [[320,740,'light'], [390,844,'dark'], [844,390,'dark'], [640,960,'light'], [768,1024,'dark'], [1024,768,'light'], [1440,900,'dark'], [1920,1080,'light']]) {
            const context = await browser.newContext({ viewport: { width, height }, colorScheme: theme, hasTouch: width < 1024 });
            await context.addInitScript(value => localStorage.setItem('theme', value), theme);
            const page = await context.newPage();
            page.on('pageerror', error => errors.push({ message: error.message, width, url: page.url() }));
            for (const route of ['/', '/admin/login']) {
                const response = await page.goto(base + route);
                assert.equal(response.status(), 200);
                await page.evaluate(() => document.fonts.ready);
                const geometry = await page.evaluate(() => ({ width: innerWidth, scrollWidth: document.documentElement.scrollWidth,
                    overflow: [...document.querySelectorAll('input,button')].filter(el => {
                        const box = el.getBoundingClientRect();
                        return box.width > 0 && (box.left < -1 || box.right > innerWidth + 1);
                    }).map(el => el.outerHTML.slice(0, 140)) }));
                assert.ok(geometry.scrollWidth <= width + 1, JSON.stringify(geometry));
                assert.deepEqual(geometry.overflow, []);
                checks.push({ route, width, height, theme, passed: true, geometry });
                if (width === 390) await page.screenshot({ path: path.join(output, route === '/' ? 'public-390-dark.png' : 'login-390-dark.png'), fullPage: true });
            }
            await context.close();
        }
        assert.deepEqual(errors, []);
    } finally {
        await fs.writeFile(path.join(output, 'public-results.json'), JSON.stringify({ checks, errors }, null, 2));
        console.log(JSON.stringify({ passed: checks.length, errors }));
        await browser.close();
    }
})().catch(error => { console.error(error.stack); process.exitCode = 1; });
