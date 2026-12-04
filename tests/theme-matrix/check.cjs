const { chromium, webkit, firefox } = require(process.env.ER_PLAYWRIGHT || '../browser/node_modules/playwright');
const [origin, pageId, theme, version, mode = 'green'] = process.argv.slice(2);
const assert = require('node:assert/strict');
const report = [];
const engines = { chromium, webkit, firefox };
const selected = (process.env.ER_ENGINES || 'chromium,webkit').split(',');
assert.ok(selected.length && selected.every(name => engines[name]), 'Unknown browser engine');

async function inspect(page, selector, columns, expectedVersion, width) {
  const card = page.locator(selector);
  await card.waitFor();
  const table = card.locator('table.exchange-rates-table-full');
  assert.equal(await table.count(), 1, selector);
  assert.equal(await card.locator('[data-exchange-rates-version]').getAttribute('data-exchange-rates-version'), expectedVersion);
  const data = await table.evaluate((el, allowThemeOverflow) => {
    const wrapper = el.closest('.table-responsive');
    const head = [...el.tHead.rows[0].cells];
    const row = [...el.tBodies[0].rows[0].cells];
    const rect = e => e.getBoundingClientRect();
    const contents = e => { const range = document.createRange(); range.selectNodeContents(e); const b = range.getBoundingClientRect(); return [b.left, b.right]; };
    const overlap = cells => cells.slice(1).some((e, i) => Math.min(rect(e).right, rect(cells[i]).right) - Math.max(rect(e).left, rect(cells[i]).left) > 1);
    const ancestors = [];
    for (let host = el; host; host = host.parentElement) { ancestors.push(host); if (host === wrapper) break; }
    const scrollHosts = ancestors.filter(host => /auto|scroll/.test(getComputedStyle(host).overflowX));
    const previous = scrollHosts.map(host => host.scrollLeft);
    const lastVisible = () => {
      const box = rect(head.at(-1));
      const w = rect(wrapper);
      let left = w.left, right = w.right;
      for (const host of scrollHosts) {
        const t = rect(host);
        left = Math.max(left, t.left);
        right = Math.min(right, t.right);
      }
      return box.left >= left - 2 && box.right <= right + 2;
    };
    let reachable = lastVisible();
    const reachableOn = [];
    for (const [i, host] of scrollHosts.entries()) {
      for (const offset of [host.scrollWidth, -host.scrollWidth]) {
        host.scrollTo({left:offset,behavior:'instant'});
        if (lastVisible()) {
          reachable = true;
          reachableOn.push(host === el ? 'table' : host === wrapper ? 'wrapper' : 'theme-inner-wrapper');
        }
      }
      host.scrollTo({left:previous[i],behavior:'instant'});
    }
    let pageWithoutTables = null;
    const documentWidth = document.documentElement.scrollWidth;
    if (allowThemeOverflow && documentWidth > innerWidth + 2) {
      const cards = [...document.querySelectorAll('#er-lab-article,#er-lab-sidebar')];
      const placeholders = cards.map(card => {
        const comment = document.createComment('temporary theme-only control');
        card.replaceWith(comment);
        return comment;
      });
      pageWithoutTables = document.documentElement.scrollWidth;
      placeholders.forEach((comment,i) => comment.replaceWith(cards[i]));
    }
    return {
      layout: getComputedStyle(el).tableLayout,
      columns: head.map(e => Math.round(rect(e).width * 100) / 100),
      row: row.map(e => ({ width: rect(e).width, text: e.textContent.trim(), fits: contents(e)[0] >= rect(e).left - 2 && contents(e)[1] <= rect(e).right + 2 })),
      overlap: overlap(head) || overlap(row),
      reachable, reachableOn: [...new Set(reachableOn)], documentWidth, pageWithoutTables,
      wrapper: wrapper.clientWidth, scroll: wrapper.scrollWidth,
    };
  }, process.env.ER_THEME_PAGE_CONTROL === "1");
  assert.equal(data.columns.length, columns, selector);
  assert.equal(data.row.length, columns, selector);
  assert.match(data.row[1].text, /45[.,]235/, selector + ': current price');
  assert.match(data.row.at(-1).text, /[0-9]/, selector + ': change');
  if (columns === 4) assert.match(data.row[2].text, /45[.,]225/, selector + ': previous price');
  if (mode === 'red') {
    assert.equal(data.layout, 'fixed', selector + ': reproducer loaded');
    assert.ok(data.columns.slice(1).some(x => x === 0), selector + ': fixture failed to catch collapsed columns');
  } else {
    assert.equal(data.layout, 'auto', selector + ': theme overrode layout');
    assert.ok(data.columns.every(w => w > 4) && data.row.every(c => c.width > 4), selector + ': collapsed column ' + JSON.stringify(data.columns));
    assert.ok(!data.overlap, selector + ': overlapping cells');
    assert.ok(data.row.slice(1).every(c => c.fits), selector + ': numeric text leaks from its cell');
    assert.ok(data.reachable, selector + ': cannot scroll to final column: ' + JSON.stringify(data));
    assert.ok(data.documentWidth <= width + 2 || data.pageWithoutTables === data.documentWidth, selector + ': page-level horizontal overflow: ' + data.documentWidth);
  }
  return data;
}

async function run(name, engine) {
  const b = await engine.launch();
  try {
    for (const width of [390, 1280]) {
      for (const dir of ['ltr', 'rtl']) {
        const p = await b.newPage({ viewport: { width, height: 900 } });
        try {
          await p.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
          const url = new URL('/', origin);
          url.searchParams.set('page_id', pageId);
          url.searchParams.set('er_dir', dir);
          if (theme === 'signify') url.searchParams.set('er_odessa_css', '1');
          const response = await p.goto(url.href, { waitUntil: 'domcontentloaded' });
          assert.ok(response.ok(), 'HTTP ' + response.status());
          assert.equal(await p.locator('meta[name=er-active-theme]').getAttribute('content'), theme, 'theme mismatch');
          if (dir === 'rtl') assert.equal(await p.locator('html').getAttribute('dir'), 'rtl');
          await p.evaluate(() => document.fonts.ready);
          const article = await inspect(p, '#er-lab-article', 4, version, width);
          const sidebar = await inspect(p, '#er-lab-sidebar', 3, version, width);
          if (mode === 'green') {
            const quote = p.locator('#er-lab-article tbody tr').first().locator('td').first();
            const before = await quote.textContent();
            await p.locator('#er-lab-article input').fill('2');
            await p.waitForFunction(old => document.querySelector('#er-lab-article tbody td').textContent !== old, before);
            assert.match(await quote.textContent(), /90[.,]47/);
          }
          report.push({name, width, dir, article, sidebar});
        } catch (error) {
          report.push({name, width, dir, error:error.message});
        } finally { await p.close(); }
      }
    }
  } finally { await b.close(); }
}

(async () => {
  await Promise.all(selected.map(name=>[name,engines[name]]).map(([name,engine]) => run(name,engine).catch(e=>report.push({name,error:e.message}))));
  console.log(JSON.stringify({theme, version, mode, report}));
  if (report.length !== selected.length * 4 || report.some(x=>x.error)) process.exitCode = 1;
})();
