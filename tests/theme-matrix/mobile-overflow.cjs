/* Run against the isolated 1.4.3 theme fixture with ER_ORIGIN, ER_PAGE_ID,
 * ER_PLAYWRIGHT, and ER_CANDIDATE_CSS pointing to CSS extracted from the reviewed ZIP. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium, webkit } = require(process.env.ER_PLAYWRIGHT);
const origin = new URL(process.env.ER_ORIGIN);
assert(['localhost', '127.0.0.1', '[::1]'].includes(origin.hostname));
const css = fs.readFileSync(process.env.ER_CANDIDATE_CSS, 'utf8');
const cases = [['days-from-blog', 487], ['parr', 437], ['signify', 390]];
const viewportWidth = 390;

function inspect(rtl) {
  const table = document.querySelector('#er-lab-article .table-responsive table.exchange-rates-table-full');
  const wrapper = table.closest('.table-responsive');
  const columns = [...table.tHead.rows[0].cells].map(cell => cell.getBoundingClientRect().width);
  const box = wrapper.getBoundingClientRect();
  wrapper.scrollTo({ left: (rtl ? -1 : 1) * wrapper.scrollWidth, behavior: 'instant' });
  const last = table.tHead.rows[0].cells[3].getBoundingClientRect();
  return {
    width: document.documentElement.scrollWidth,
    columns,
    tableLayout: getComputedStyle(table).tableLayout,
    documentMoved: window.scrollX !== 0,
    lastVisible: last.left >= Math.max(0, box.left) - 2 &&
      last.right <= Math.min(innerWidth, box.right) + 2,
  };
}

async function main() {
  for (const type of [chromium, webkit]) {
    const browser = await type.launch();
    try {
      for (const [theme, baselineWidth] of cases) {
        for (const direction of ['ltr', 'rtl']) {
          const measurements = [];
          for (const candidate of [false, true]) {
            const page = await browser.newPage({ viewport: { width: viewportWidth, height: 800 } });
            await page.route('**/*', async route => {
              const url = new URL(route.request().url());
              if (url.origin !== origin.origin) return route.abort();
              if (candidate && url.pathname.endsWith('/exchange-rates/assets/css/public/style.css')) {
                const response = await route.fetch();
                assert.equal(response.status(), 200);
                return route.fulfill({ response, body: css });
              }
              return route.continue();
            });
            const url = new URL('/', origin);
            for (const [key, val] of Object.entries({
              page_id: process.env.ER_PAGE_ID, er_theme: theme, er_all: '1',
              er_dir: direction, ...(theme === 'signify' ? { er_odessa_css: '1' } : {}),
            })) url.searchParams.set(key, val);
            assert.equal((await page.goto(url.href, { waitUntil: 'load' })).status(), 200);
            await page.evaluate(() => document.fonts.ready);
            measurements.push(await page.evaluate(inspect, direction === 'rtl'));
            await page.close();
          }
          const [before, after] = measurements;
          assert.equal(before.width, baselineWidth);
          assert.equal(after.width, viewportWidth);
          assert.equal(after.tableLayout, 'auto');
          assert(after.lastVisible && !after.documentMoved && after.columns.every(width => width > 4));
          assert(before.columns.every((width, index) => Math.abs(width - after.columns[index]) < 1), JSON.stringify({theme,before,after}));
          console.log(type.name(), theme, direction, before.width + ' → ' + after.width, 'last column visible');
        }
      }
    } finally {
      await browser.close();
    }
  }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
