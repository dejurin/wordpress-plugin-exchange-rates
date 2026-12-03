const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

function stylesheet(name) {
  const file = 'assets/css/public/' + name;
  if (process.env.ER_FOOTER_ZIP) {
    return execFileSync('unzip', ['-p', process.env.ER_FOOTER_ZIP, 'exchange-rates/' + file], { encoding: 'utf8' });
  }
  return fs.readFileSync(path.resolve(__dirname, '../../plugin/trunk', file), 'utf8');
}

const styles = stylesheet('style.css') + stylesheet('footer.css');
const scope = 'cr-exchange-rates';
const table = '<div class="widget-exchange-rates-currency-table">USD 1</div>';
const converter = '<div class="widget-exchange-rates-currency-converter border">USD 1</div>';
const badge = '<div role="list"><div class="badge-leaders">USD 1</div></div>';

function footer(kind) {
  const isBadge = kind === 'badge';
  return `<div class="${scope} er-footer-slot er-footer-${kind}"><footer class="${isBadge ? 'er-badge-caption' : 'er-caption'}">
    <span class="er-badge-links"><a href="#source">Source</a></span>
    <button data-er-info class="${isBadge ? 'er-badge-data-button' : 'er-date'}"><span class="er-badge-data-time"><time>28 Oct</time></span></button>
  </footer></div>`;
}

for (const size of [16, 20]) {
  test(`footer spacing, badge date contrast and theme isolation at ${size}px root`, async ({ page }) => {
    const dark = size === 20;
    const foreground = dark ? 221 : 98;
    const background = dark ? 34 : 255;
    await page.setContent(`<style>${styles}</style><style>
      html {font-size:${size}px} body {color:rgb(${Array(3).fill(foreground)});background:rgb(${Array(3).fill(background)})}
      .column_attr a {padding:30px 0} .column_attr section {display:flow-root}
    </style><main class="column_attr">
      <section><div class="${scope}">${table}</div>${footer('table')}</section>
      <section><div class="${scope}">${converter}</div>${footer('converter')}</section>
      <section><div class="${scope} shortcode-exchange-rates-badge">${badge}${footer('badge')}</div></section>
      <section id="legacy"><div class="${scope}">${table}</div></section><a href="#outside">Outside</a>
    </main>`);
    for (const kind of ['table', 'converter', 'badge']) {
      const slot = page.locator('.er-footer-' + kind);
      const gap = await slot.evaluate(node => {
        const wrapper = node.previousElementSibling;
        return node.getBoundingClientRect().top - wrapper.firstElementChild.getBoundingClientRect().bottom;
      });
      expect.soft(gap, kind).toBeCloseTo(size * 0.4, 1);
      const padding = await slot.locator('a').evaluate(link => {
        const style = getComputedStyle(link);
        return [style.paddingTop, style.paddingBottom];
      });
      expect.soft(padding, kind + ' link padding').toEqual(['0px', '0px']);
    }
    const button = page.locator('.er-badge-data-button');
    const contrast = await button.evaluate((node, bg) => {
      const ink = Number(getComputedStyle(node.querySelector('time')).color.match(/\d+/)[0]);
      const alpha = Number(getComputedStyle(node).opacity);
      const luminance = x => x <= 10.31475 ? x / 3294.6 : ((x / 255 + 0.055) / 1.055) ** 2.4;
      const a = luminance(ink * alpha + bg * (1 - alpha)), b = luminance(bg);
      return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    }, background);
    expect.soft(contrast).toBeGreaterThanOrEqual(4.5);
    expect.soft((await page.locator('.er-footer-badge').boundingBox()).height).toBe(24);
    expect.soft((await button.boundingBox()).height).toBeGreaterThanOrEqual(24);
    await expect(page.locator('a[href="#outside"]')).toHaveCSS('padding-top', '30px');
    await expect(page.locator('#legacy .widget-exchange-rates-currency-table')).toHaveCSS('margin-bottom', size * 0.8 + 'px');
  });
}
