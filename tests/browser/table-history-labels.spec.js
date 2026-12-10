const { test, expect } = require('@playwright/test');

for (const direction of ['ltr', 'rtl']) {
  for (const width of [320, 390]) {
    test(`overflowing history tables keep currency words intact (${direction}, ${width}px)`, async ({ page, baseURL }) => {
      await page.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort());
      await page.setViewportSize({ width, height: 850 });
      await page.goto(`/?er-layout-test=1&history-labels=1&direction=${direction}`);

      for (const kind of ['shortcode', 'widget']) {
        for (const fixture of ['history-labels', 'history-no-flags']) {
          const section = page.locator(`#${kind}-${fixture}`);
          const wrapper = section.locator('.widget-exchange-rates-currency-table');
          const labels = wrapper.locator('tbody th[scope="row"] .text-truncate:not(.small)');
          await expect(labels).toHaveCount(8);
          await expect(wrapper.locator('tbody input')).toHaveValue('1');
          await expect(wrapper.locator('thead th').last()).toHaveAccessibleName('Changes');

          // Inspect actual line fragments, not just the declared CSS property.
          const wrappedWords = await labels.evaluateAll(elements => elements.flatMap(el => {
            const node = el.firstChild;
            const range = document.createRange();
            return [...node.textContent.matchAll(/\S+/g)].filter(word => {
              range.setStart(node, word.index);
              range.setEnd(node, word.index + word[0].length);
              const lines = Array.from(range.getClientRects()).filter(rect => rect.width > 0);
              return new Set(lines.map(rect => Math.round(rect.top))).size > 1;
            }).map(word => word[0]);
          }));
          expect(wrappedWords, `${kind}: ${fixture}`).toEqual([]);

          const overflow = await wrapper.evaluate(el => el.scrollWidth - el.clientWidth);
          if (overflow > 1) {
            await expect(wrapper).toHaveAttribute('tabindex', '0');
            const note = section.locator('.exchange-rates-table-scroll-note');
            await expect(note).not.toHaveAttribute('hidden', '');
            await expect(note).toHaveCSS('height', '0px');
            await expect(note).toHaveCSS('opacity', '0');
            const key = direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
            const inputKeepsArrowKey = await wrapper.locator('input').evaluate((input, arrow) =>
              input.dispatchEvent(new KeyboardEvent('keydown', { key: arrow, bubbles: true, cancelable: true })), key);
            expect(inputKeepsArrowKey).toBe(true);
            await wrapper.focus();
            await page.keyboard.press(key);
            await expect.poll(() => wrapper.evaluate(el => Math.abs(el.scrollLeft))).toBeGreaterThan(0);
            expect(await wrapper.evaluate(el => {
              el.scrollTo({ left: getComputedStyle(el).direction === 'rtl' ? -el.scrollWidth : el.scrollWidth, behavior: 'instant' });
              const box = el.getBoundingClientRect(), cell = el.querySelector('thead th:last-child').getBoundingClientRect();
              return cell.left >= box.left - 1 && cell.right <= box.right + 1;
            })).toBe(true);
          }
        }
      }

      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
      await page.setViewportSize({ width: 1280, height: 850 });
      await expect(page.locator('.exchange-rates-table-reflow')).toHaveCount(0);
    });
  }
}
