import { chromium } from 'playwright';
import path from 'node:path';
import assert from 'node:assert/strict';

const extPath = path.resolve('WA-GATEWAY-extension');
const userDataDir = path.resolve('.tmp-pw-ext-profile');

const context = await chromium.launchPersistentContext(userDataDir, {
  headless: false,
  args: [
    `--disable-extensions-except=${extPath}`,
    `--load-extension=${extPath}`,
    '--headless=new'
  ]
});

try {
  let [sw] = context.serviceWorkers();
  if (!sw) sw = await context.waitForEvent('serviceworker', { timeout: 10000 });
  const extId = new URL(sw.url()).host;
  assert.ok(extId, 'Extension ID harus terdeteksi dari service worker');

  const page = await context.newPage();
  await page.goto(`chrome-extension://${extId}/www/index.html#/side/blast`, { waitUntil: 'domcontentloaded' });

  const gate = page.locator('#wablast-full-auth-gate');
  await gate.waitFor({ state: 'visible', timeout: 8000 });

  // Verifikasi tombol utama & tidak ada input token API yang bocor ke user
  assert.equal(await page.locator('#wablast-gate-google-btn').isVisible(), true);
  assert.equal(await page.locator('#wablast-gate-web-btn').isVisible(), true);
  assert.equal(await page.locator('#wablast-gate-register-btn').isVisible(), true);
  assert.equal(await page.locator('#wablast-gate-token-input').count(), 0);

  // Verifikasi toggle bahasa ID -> EN
  await page.locator('button[data-lang="en"]').click();
  const enBtnText = await page.locator('#wablast-gate-google-btn').innerText();
  assert.match(enBtnText, /Sign in with Google/i);

  // Kembalikan ke ID
  await page.locator('button[data-lang="id"]').click();
  const idBtnText = await page.locator('#wablast-gate-google-btn').innerText();
  assert.match(idBtnText, /Login dengan Google/i);

  console.log('PASS: Playwright Extension Auth Gate Smoke Test');
} finally {
  await context.close();
}
