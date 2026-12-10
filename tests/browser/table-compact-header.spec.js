const { test, expect } = require('@playwright/test');

for (const direction of ['ltr', 'rtl']) {
  for (const width of [390, 1280]) {
    test(`a compact rate adapts, restores its layout, and keeps long amounts scrollable (${direction}, ${width}px)`, async ({ page, baseURL }) => {
      await page.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort());
      await page.setViewportSize({ width, height: 640 });
      await page.goto(`/?er-layout-test=1&compact-header=1&direction=${direction}`);
      for (const renderer of ['shortcode', 'widget']) {
        const section = page.locator(`#${renderer}-header`);
        const wrapper = section.locator('.widget-exchange-rates-currency-table');
        const table = wrapper.locator('table');
        const footer = section.locator('.er-footer-table');
        await expect(wrapper.locator('tbody tr')).toHaveCount(1);
        await expect(wrapper).toHaveClass(/exchange-rates-single-rate-fit/);
        if (width === 390) await expect(wrapper).toHaveClass(/exchange-rates-single-rate-stack/);
        else await expect(wrapper).not.toHaveClass(/exchange-rates-single-rate-stack/);
        await expect(wrapper).not.toHaveAttribute('tabindex', '0');
        await expect(section.locator('.exchange-rates-table-scroll-note')).toHaveCount(0);
        expect(await wrapper.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
        await expect(table.getByRole('rowheader')).toBeVisible();
        await expect(table.getByRole('cell')).toBeVisible();
        const footerBox = await footer.boundingBox();
        expect(footerBox.y + footerBox.height).toBeLessThanOrEqual((await section.locator('.after-header').boundingBox()).y + 1);
        await wrapper.evaluate(el => { el.closest('section').style.inlineSize = Math.min(650, innerWidth - 32) + 'px'; });
        await expect(wrapper).not.toHaveClass(/exchange-rates-single-rate-fit/);
        await expect(table).not.toHaveAttribute('role', 'table');
        await wrapper.evaluate(el => {
          el.closest('section').style.removeProperty('inline-size');
          const amount = el.querySelector('tbody td');
          amount.textContent = '123456789012345678901234567890';
          window.dispatchEvent(new Event('resize'));
        });
        await expect(wrapper).not.toHaveClass(/exchange-rates-single-rate-fit/);
        await expect(wrapper).toHaveAttribute('tabindex', '0');
        await expect(wrapper).toHaveAccessibleName('Exchange rates, horizontally scrollable');
        await wrapper.focus();
        await page.keyboard.press(direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight');
        await expect.poll(() => wrapper.evaluate(el => Math.abs(el.scrollLeft))).toBeGreaterThan(0);
      }
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    });
  }
}
