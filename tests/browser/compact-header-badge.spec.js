const { test, expect } = require('@playwright/test');

for (const direction of ['ltr','rtl']) {
  test(`narrow Badge fits its price and keeps attribution reachable (${direction})`, async ({ page, baseURL }) => {
    await page.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort());
    await page.goto('/?er-bidi-test=1&direction='+direction);
    const badge = page.locator('#badges .shortcode-exchange-rates-badge').first();
    await expect(badge.locator('button[data-er-info]')).toBeVisible();
    const links = badge.locator('.er-badge-links');
    await expect(links).toBeVisible();
    const originalLink = await links.locator('a').last().getAttribute('href');
    await badge.evaluate(e => { e.style.width = '59px'; });
    await expect(badge).toHaveClass(/er-badge-compact/);
    await expect(links).toBeHidden();
    expect(await badge.locator('.er-badge-caption').evaluate(e => e.scrollWidth-e.clientWidth)).toBeLessThanOrEqual(1);
    const price = badge.locator('.badge-leaders > span:nth-child(2)').first();
    expect(await price.evaluate(e => e.scrollWidth-e.clientWidth)).toBeLessThanOrEqual(1);
    const opener = badge.locator('button[data-er-info]');
    await opener.press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('a[href="'+originalLink+'"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(opener).toBeFocused();
    await badge.evaluate(e => { e.style.width = '160px'; });
    await expect(badge).not.toHaveClass(/er-badge-compact/);
    await expect(links).toBeVisible();
    await opener.press('Enter');
    await expect(dialog.locator('a[href="'+originalLink+'"]')).toHaveCount(0);
  });
}
