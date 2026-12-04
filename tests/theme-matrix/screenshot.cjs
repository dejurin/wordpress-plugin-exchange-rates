const { chromium, webkit } = require(process.env.ER_PLAYWRIGHT || '../browser/node_modules/playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const [origin, pageId, theme, version, engineName, viewport, direction, directory, mode = 'article'] = process.argv.slice(2);
const width = Number(viewport);
const slug = [theme, version, engineName, width, direction].join('-');

(async () => {
  const browser = await { chromium, webkit }[engineName].launch();
  try {
    const page = await browser.newPage({ viewport: { width, height: 830 } });
    await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const url = new URL(origin);
    url.search = new URLSearchParams({ page_id: pageId, er_dir: direction });
    if (theme === 'signify') url.searchParams.set('er_odessa_css', '1');
    const response = await page.goto(url.href, { waitUntil: 'domcontentloaded' });
    assert.ok(response.ok(), 'HTTP ' + response.status());
    assert.equal(await page.locator('meta[name=er-active-theme]').getAttribute('content'), theme);
    assert.equal(await page.locator('#er-lab-article [data-exchange-rates-version]').getAttribute('data-exchange-rates-version'), version);
    await page.evaluate(() => document.fonts.ready);
    const measure = await page.evaluate(() => {
      const widths = id => [...document.querySelectorAll('#er-lab-' + id + ' thead tr:first-child th')].map(el => Math.round(el.getBoundingClientRect().width * 100) / 100);
      return { viewport: innerWidth, document: document.documentElement.scrollWidth, article: widths('article'), sidebar: widths('sidebar') };
    });
    const shoot = suffix => page.screenshot({ path: path.join(directory, slug + '-' + suffix + '.png'), animations: 'disabled' });
    const position = selector => page.evaluate(selector => window.scrollBy(0, document.querySelector(selector).getBoundingClientRect().top - 98), selector);
    if (mode === 'overflow') {
      // Show the affected viewport without scrolling to an out-of-bounds RTL element.
      await shoot('with-tables');
      measure.withoutTables = await page.evaluate(() => {
        for (const card of document.querySelectorAll('#er-lab-article,#er-lab-sidebar')) card.remove();
        return document.documentElement.scrollWidth;
      });
      measure.themeOverflow = await page.evaluate(() => [...document.querySelectorAll('body *')]
        .filter(el => el instanceof HTMLElement && !['SCRIPT', 'STYLE', 'LINK'].includes(el.tagName))
        .map(el => {
          const r = el.getBoundingClientRect();
          return { element: el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (el.className ? '.' + el.className.trim().replace(/\s+/g, '.') : ''), left: Math.round(r.left), right: Math.round(r.right), width: Math.round(r.width) };
        }).filter(x => x.width > 0 && (x.left < -2 || x.right > innerWidth + 2))
        .sort((a, b) => Math.max(-b.left, b.right - innerWidth) - Math.max(-a.left, a.right - innerWidth) || b.width - a.width)
        .slice(0, 12));
      await shoot('without-tables');
    } else if (mode === 'nested') {
      await position('#er-lab-sidebar');
      await shoot('sidebar-start');
      measure.nested = await page.locator('#er-lab-sidebar .table-wrapper').evaluate(el => {
        const dir = getComputedStyle(el).direction;
        el.scrollLeft = (dir === 'rtl' ? -1 : 1) * el.scrollWidth;
        return { width: el.clientWidth, scrollWidth: el.scrollWidth, scrollLeft: el.scrollLeft };
      });
      await shoot('sidebar-end');
    } else {
      await position('#er-lab-article');
      await shoot('article');
      await position('#er-lab-sidebar');
      await shoot('sidebar');
    }
    console.log(JSON.stringify({ theme, version, engine: engineName, width, direction, mode, ...measure }));
  } finally {
    await browser.close();
  }
})().catch(e => { console.error(e); process.exitCode = 1; });
