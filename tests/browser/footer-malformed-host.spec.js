const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const relative = 'plugin/trunk/assets/js/public/footer.js';
const repo = path.resolve(__dirname, '../..');
const current = fs.readFileSync(process.env.ER_FOOTER_CANDIDATE_JS || path.join(repo, relative), 'utf8');
const released = process.env.ER_FOOTER_RELEASED_JS
  ? fs.readFileSync(process.env.ER_FOOTER_RELEASED_JS, 'utf8')
  : execFileSync('git', ['show', '419eaa9:' + relative], { cwd: repo, encoding: 'utf8' });
const css = fs.readFileSync(process.env.ER_FOOTER_CANDIDATE_CSS || path.join(repo, 'plugin/trunk/assets/css/public/footer.css'), 'utf8');

const dialog = '<dialog id="exchange-rates-information" hidden style="display:none!important" aria-labelledby="exchange-rates-information-title">' +
  '<div class="er-dialog-head"><h2 id="exchange-rates-information-title" tabindex="-1" data-er-initial-focus>Exchange Rates</h2><button class="er-dialog-close">Close</button></div>' +
  '<dl class="er-dialog-details"><div><dt data-er-source-api-label="Source/API:">Source</dt><dd><a data-er-modal-source><span data-er-modal-source-name></span></a></dd></div>' +
  '<div><dt>Check</dt><dd><time data-er-modal-recorded>Not available</time></dd></div><div><dt>Latest change</dt><dd><time data-er-modal-date>Not available</time></dd></div></dl>' +
  '<section class="er-dialog-disclaimer" aria-labelledby="fixture-disclaimer"><h3 id="fixture-disclaimer">Disclaimer</h3><p>Reference rates only.</p></section>' +
  '<footer class="er-dialog-plugin"><span class="er-dialog-plugin-identity">Exchange Rates</span><span class="er-dialog-api">API: <a href="https://currencyrate.today/"><span class="er-dialog-link-label">CurrencyRate</span></a></span></footer></dialog>';
function controls() {
  return '<div class="er-footer-slot"><button id="first" data-er-info data-source-name="CurrencyRate.Today" data-source-url="https://currencyrate.today/" data-recorded-at="2026-12-09T15:20:00Z"><time datetime="2026-12-09T15:15:00Z">09 Dec</time></button>' +
    '<button id="second" data-er-info data-source-name="European Central Bank" data-source-url="https://www.ecb.europa.eu/"><time datetime="2026-12-09T14:00:00Z">09 Dec</time></button></div>' +
    '<button id="unrelated" data-er-info>Theme button</button>';
}
// Model the unclosed theme link when the HTML parser reaches the plugin footer.
const host = broken => broken ? '<p id="theme-note">Theme footer note</p><a href="/policy/">' : '<footer id="theme-footer"><a href="/policy/">Privacy</a></footer>';
const orphan = 'body > .er-dialog-details, body > .er-dialog-disclaimer, body > .er-dialog-plugin';
async function markup(page, broken) {
  await page.setContent('<!doctype html><html lang="en"><body>' + controls() + host(broken) + dialog + '</body></html>');
}
async function modal(page, opener, label, href) {
  const button = page.locator(opener);
  const box = page.locator('#exchange-rates-information');
  await button.press('Enter');
  await expect(box).toBeVisible();
  await expect(box.locator('h2')).toBeFocused();
  await expect(box.locator('[data-er-modal-source-name]')).toHaveText(label);
  await expect(box.locator('[data-er-modal-source]')).toHaveAttribute('href', href);
  await page.keyboard.press('Escape');
  await expect(box).toBeHidden();
  await expect(button).toBeFocused();
}

test('published script reproduces the split and cannot open the details', async ({ page }) => {
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await markup(page, true);
  await expect(page.locator(orphan)).toHaveCount(3);
  await page.addScriptTag({ content: released });
  await page.locator('#first').press('Enter');
  await expect(page.locator('#exchange-rates-information')).toBeHidden();
  await expect.poll(() => errors.some(error => error.includes('removeAttribute'))).toBe(true);
});

test('current assets repair the cached malformed markup without leaking sections', async ({ page }) => {
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await markup(page, true);
  await page.addStyleTag({ content: css });
  await expect(page.locator(orphan)).toHaveCount(3);
  for (const section of await page.locator(orphan).all()) await expect(section).toBeHidden();
  await expect(page.locator('#theme-note')).toBeVisible();
  await expect(page.locator('#first time')).toBeVisible();
  await page.addScriptTag({ content: current });
  await expect(page.locator(orphan)).toHaveCount(0);
  await expect(page.locator('body > #exchange-rates-information')).toHaveCount(1);
  await modal(page, '#first', 'CurrencyRate', 'https://currencyrate.today/');
  await modal(page, '#second', 'European Central Bank', 'https://www.ecb.europa.eu/');
  await modal(page, '#first', 'CurrencyRate', 'https://currencyrate.today/');
  await page.locator('#unrelated').press('Enter');
  await expect(page.locator('#exchange-rates-information')).toBeHidden();
  expect(errors).toEqual([]);
});

for (const [name, script] of [['cached', released], ['current', current]]) {
  test(`${name} script still opens the unchanged dialog in valid theme markup`, async ({ page }) => {
    await markup(page, false);
    await page.addStyleTag({ content: css });
    await page.addScriptTag({ content: script });
    await expect(page.locator(orphan)).toHaveCount(0);
    await modal(page, '#first', 'CurrencyRate', 'https://currencyrate.today/');
    await modal(page, '#second', 'European Central Bank', 'https://www.ecb.europa.eu/');
  });
}

test('an incomplete dialog stays closed without disabling unrelated buttons', async ({ page }) => {
  await markup(page, true);
  await page.locator('body > .er-dialog-plugin').evaluate(node => node.remove());
  await page.addStyleTag({ content: css });
  await page.addScriptTag({ content: current });
  await expect(page.locator('#first')).toBeDisabled();
  await expect(page.locator('#unrelated')).toBeEnabled();
  await expect(page.locator('#theme-note')).toBeVisible();
  await expect(page.locator('#first time')).toBeVisible();
  await expect(page.locator('body > .er-dialog-details')).toHaveCount(1);
  await expect(page.locator('#exchange-rates-information')).toBeHidden();
});
