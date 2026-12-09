const { test, expect } = require('@playwright/test');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

const styles = ['style.css', 'footer.css'].map(file =>
  readFileSync(resolve(__dirname, '../../plugin/trunk/assets/css/public', file), 'utf8')
).join('\n');

for (const direction of ['ltr', 'rtl']) {
  for (const width of [160, 240, 332]) {
    test(`badge footer preserves its two groups at ${width}px (${direction})`, async ({ page }) => {
      await page.route('**/*', route => route.abort());
      await page.setContent(`<!doctype html><html dir="${direction}">
        <style>body{font:14px/1.6 Arial,sans-serif}${styles}</style>
        <div class="cr-exchange-rates shortcode-exchange-rates-badge" style="width:${width}px">
          <div class="badge-leaders"><span>Chilean Peso</span><span>$1035.9</span></div>
          <div class="cr-exchange-rates er-footer-slot er-footer-badge">
            <footer class="er-badge-caption">
              <span class="er-badge-links">
                <span class="er-badge-brand"><a class="er-credit-with-marker" href="#rate">CurrencyRate</a><span class="er-link-separator">:</span></span>
                <a href="#usd">USD</a>
              </span>
              <span class="er-badge-data-meta">
                <span class="er-badge-data-source"><span class="er-badge-bank-marker"><span class="er-source-mark"></span></span><span class="er-badge-data-source-label">BCCh</span></span>
                <span class="er-badge-data-separator">·</span>
                <button type="button" class="er-badge-data-button" data-er-info><span class="er-badge-data-time"><span class="dashicons dashicons-info-outline"></span><time>08 Dec</time></span></button>
              </span>
            </footer>
          </div>
        </div>`);
      const geometry = await page.locator('.er-badge-caption').evaluate(footer => {
        const bounds = footer.getBoundingClientRect();
        const links = footer.querySelector('.er-badge-links').getBoundingClientRect();
        const meta = footer.querySelector('.er-badge-data-meta').getBoundingClientRect();
        const source = footer.querySelector('.er-badge-data-source').getBoundingClientRect();
        const date = footer.querySelector('button').getBoundingClientRect();
        return {
          overflow: footer.scrollWidth - footer.clientWidth,
          inside: [links, meta, source, date].every(rect => rect.left >= bounds.left - 1 && rect.right <= bounds.right + 1),
          groupOrder: meta.top >= links.bottom - 1,
          metadataStaysTogether: source.top < date.bottom && source.bottom > date.top,
        };
      });
      expect(geometry.overflow).toBeLessThanOrEqual(1);
      expect(geometry.inside).toBe(true);
      expect(geometry.groupOrder).toBe(width === 160);
      expect(geometry.metadataStaysTogether).toBe(true);
      const date = page.locator('[data-er-info]');
      await date.focus();
      await expect(date).toBeFocused();
    });
  }
}
