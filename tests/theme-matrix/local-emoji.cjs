const { chromium, webkit } = require(process.env.ER_PLAYWRIGHT || '../browser/node_modules/playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { createHash } = require('node:crypto');
const [origin, pageId] = process.argv.slice(2);
const pins = new Map(require('../../docs/third-party/twemoji.json').assets.map(x => [x.filename, x.cdn.sha256]));
const hash = b => createHash('sha256').update(b).digest('hex');
async function run(name, engine) {
 const browser = await engine.launch();
 try {
  for (const width of [390, 1280]) for (const dir of ['ltr','rtl']) {
   const p = await browser.newPage({viewport:{width,height:900}});
   try {
    const external = [], errors = [], bodies = new Map();
    let reference = false;
    p.on('pageerror', e => errors.push(e.message));
    await p.route('**/*', r => {
     const u = new URL(r.request().url());
     if(u.origin === origin) return r.continue();
     if(u.origin === 'https://s.w.org' && u.pathname.startsWith('/images/core/emoji/14.0.0/svg/')) {
      if(reference && bodies.has(path.basename(u.pathname))) return r.fulfill({contentType:'image/svg+xml',body:bodies.get(path.basename(u.pathname))});
      external.push(u.href);
     }
     return r.abort();
    });
    const url = origin + '/?' + new URLSearchParams({page_id:pageId, er_dir:dir, er_local_emoji:'1', er_odessa_css:'1'});
    assert.ok((await p.goto(url)).ok());
    await p.evaluate(() => document.fonts.ready);
    const flag = 'img:is([src*="/assets/flags/emoji/"], [src*="s.w.org/images/core/emoji/"])';
    const nodes = p.locator(['article','sidebar','badge'].map(id => '#er-lab-'+id+' '+flag).join(', '));
    for(const section of ['article','sidebar','badge']) assert.ok(await p.locator('#er-lab-'+section+' '+flag).count() > 0, section);
    const sources = await nodes.evaluateAll(nodes => [...new Set(nodes.map(n => n.src))]);
    for(const src of sources) {
     const u = new URL(src), basename = path.basename(u.pathname);
     assert.equal(u.origin, origin);
     assert.match(u.pathname,/\/assets\/flags\/emoji\/[0-9a-f-]+\.svg$/);
     const res = await p.request.get(src);
     assert.ok(res.ok(), src);
     assert.match(res.headers()['content-type'],/image\/svg\+xml/);
     const body = await res.body();
     assert.equal(hash(body), pins.get(basename));
     bodies.set(basename,body);
    }
    await nodes.evaluateAll(nodes => Promise.all(nodes.map(n => n.decode())));
    assert.deepEqual(external,[]);
    const snapshots = [];
    const images = await nodes.count();
    for(let i=0;i<images;i++) snapshots.push(await nodes.nth(i).screenshot({animations:'disabled'}));
    reference = true;
    await nodes.evaluateAll(nodes => Promise.all(nodes.map(n => {
     n.src = 'https://s.w.org/images/core/emoji/14.0.0/svg/' + new URL(n.src).pathname.split('/').pop();
     return n.decode();
    })));
    for(let i=0;i<images;i++) {
     const image = await nodes.nth(i).screenshot({animations:'disabled'});
     assert.equal(hash(image),hash(snapshots[i]),'Flag '+i+' screenshot must not change');
    }
    assert.deepEqual(errors,[]);
    console.log(name,width,dir,await nodes.count(),'decoded images; byte-identical and pixel-identical flags');
   } finally { await p.close(); }
  }
 } finally { await browser.close(); }
}
Promise.all([run('chromium',chromium),run('webkit',webkit)]).catch(e=>{console.error(e);process.exitCode=1;});
