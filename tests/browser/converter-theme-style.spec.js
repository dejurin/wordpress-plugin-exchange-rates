const { test, expect } = require('@playwright/test');

const light = 'rgb(24, 35, 64)';
const dark = 'rgb(222, 231, 250)';

async function fixture(page, baseURL, direction, width) {
  await page.setViewportSize({ width, height: 900 });
  await page.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort());
  await page.goto(`/?er-bidi-test=1&direction=${direction}&format=3&after=0`);
  const converter = page.locator('#shortcode-converter .widget-exchange-rates-currency-converter');
  await expect(converter.locator('.result')).toHaveText('R$246.91');
  await page.evaluate(() => {
    document.body.classList.add('theme-shell');
    const card = document.querySelector('#shortcode-converter');
    card.classList.add('theme-card');
    const heading = document.createElement('h2');
    heading.id = 'theme-heading-control';
    heading.textContent = 'Theme section';
    card.prepend(heading);
  });
  await page.addStyleTag({ content: `
    .theme-shell .theme-card { color: ${light}; background: #fff; max-width: 260px; }
    .theme-shell[data-theme="dark"] .theme-card { color: ${dark}; background: #171f32; }
    .theme-shell .theme-card h2 { color: #fff; font-size: 37px; line-height: 1.65; }
    .theme-shell .theme-card button.swap { inline-size: 44px; min-inline-size: 44px; box-sizing: border-box; }
  ` });
  return converter;
}

for (const direction of ['ltr', 'rtl']) {
  for (const width of [320, 1064]) {
    test(`converter title inherits the active theme without inheriting generic h2 styling: ${width}px ${direction}`, async ({ page, baseURL }) => {
      const converter = await fixture(page, baseURL, direction, width);
      const heading = converter.getByRole('heading', { level: 2 });
      await expect(heading).toBeVisible();
      await expect(heading).toHaveCSS('color', light);
      await expect(heading).not.toHaveCSS('font-size', '37px');
      await expect(page.locator('#theme-heading-control')).toHaveCSS('font-size', '37px');
      const before = await heading.boundingBox();
      await page.evaluate(() => { document.body.dataset.theme = 'dark'; });
      await expect(heading).toHaveCSS('color', dark);
      const after = await heading.boundingBox();
      expect(after.height).toBeCloseTo(before.height, 1);
      await expect(page.locator('#theme-heading-control')).toHaveCSS('color', 'rgb(255, 255, 255)');
      await page.evaluate(() => { document.body.dataset.theme = 'light'; });
      await expect(heading).toHaveCSS('color', light);
    });

    test(`narrow converter Swap icon stays complete and works with mouse and keyboard: ${width}px ${direction}`, async ({ page, baseURL }) => {
      const converter = await fixture(page, baseURL, direction, width);
      const swap = converter.getByRole('button', { name: 'Swap currencies' });
      const icon = swap.locator('svg');
      const svg = await icon.boundingBox();
      const arrows = await icon.locator('path').boundingBox();
      expect(svg.width).toBeCloseTo(24, 1);
      expect(svg.height).toBeCloseTo(24, 1);
      expect(arrows.x + arrows.width).toBeLessThanOrEqual(svg.x + svg.width + 0.1);
      expect(arrows.x).toBeGreaterThanOrEqual(svg.x - 0.1);
      await expect(icon).toHaveAttribute('viewBox', '0 0 24 24');
      await expect(icon).toHaveAttribute('aria-hidden', 'true');
      const original = await converter.locator('.result').innerText();
      const from = converter.getByRole('combobox', { name: 'From currency' });
      const to = converter.getByRole('combobox', { name: 'To currency' });
      await expect(from).toHaveValue('USD');
      await expect(to).toHaveValue('BRL');
      await swap.click();
      await expect(from).toHaveValue('BRL');
      await expect(to).toHaveValue('USD');
      await expect(converter.locator('.result')).not.toHaveText(original);
      await swap.press('Enter');
      await expect(from).toHaveValue('USD');
      await expect(to).toHaveValue('BRL');
      await expect(converter.locator('.result')).toHaveText(original);
    });
  }
}
