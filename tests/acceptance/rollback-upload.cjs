/* Exercise the actual WordPress upload/replace screens on an owned loopback site. */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('../browser/node_modules/@playwright/test');
const args = Object.fromEntries(process.argv.slice(2).map(value => {
  const i=value.indexOf('='); if(i<0) throw new Error('Use --name=value arguments');
  return [value.slice(2,i),value.slice(i+1)];
}));
const target = new URL(args.site);
if (target.protocol!=='http:' || !['127.0.0.1','localhost'].includes(target.hostname)) throw new Error('Only disposable loopback WordPress is supported');
const command = JSON.parse(fs.readFileSync(args['wp-command'],'utf8'));
if (!Array.isArray(command) || command[0]!=='docker' || command[1]!=='compose' || !command.includes('www-data') || !/^er-[a-z0-9-]+$/.test(command[command.indexOf('-p')+1]||'')) throw new Error('Explicit owned acceptance CLI command required');
const output=path.resolve(args.output);fs.mkdirSync(output,{recursive:false});
function cli(file,...parameters) {
  try {return JSON.parse(execFileSync(command[0],command.slice(1).concat(['eval-file',file,...parameters]),{timeout:60000,stdio:['ignore','pipe','pipe'],maxBuffer:5*1024*1024}).toString());}
  catch {throw new Error('Owned WordPress observer failed; inspect the isolated server logs');}
}
const records=[];
function observe(label,mode='snapshot') {
  const x=cli('/opt/tests/regressions/rollback-deactivation.php',mode);
  fs.writeFileSync(path.join(output,label+'.json'),JSON.stringify(x,null,2)+'\n');records.push({label,version:x.after.version,active:x.after.active});return x.after;
}
(async()=>{
  const before=observe('01-baseline');
  if(before.version!=='1.3.2'||!before.active)throw new Error('Prepare the active reviewed1.3.2 baseline first');
  let credentials;
  try {credentials=cli('/opt/tests/browser-admin.php',args.site);}catch {throw new Error('Cannot prepare disposable browser authentication');}
  const browser=await chromium.launch({headless:true});
  const page=await browser.newPage({viewport:{width:1280,height:900}});const errors=[];const diagnostics=[];page.on('pageerror',e=>errors.push({message:e.message,stack:e.stack,url:page.url()}));
  const cdp=await page.context().newCDPSession(page);await cdp.send('Runtime.enable');cdp.on('Runtime.exceptionThrown',event=>diagnostics.push(event.exceptionDetails));
  await page.route('**/*',route=>new URL(route.request().url()).origin===target.origin?route.continue():route.abort());
  try {
    try {
      await page.request.get(target.origin+'/wp-login.php');
      await page.request.post(target.origin+'/wp-login.php',{form:{log:credentials.username,pwd:credentials.password,testcookie:'1',redirect_to:target.origin+'/wp-admin/plugins.php'}});
      credentials=null;
      await page.goto(target.origin+'/wp-admin/plugins.php');
      if(new URL(page.url()).pathname.includes('wp-login.php'))throw new Error();
    } catch {credentials=null;throw new Error('Disposable browser authentication failed');}
    const row=page.locator('tr[data-plugin="exchange-rates/Install.php"]');
    async function upload(file,label) {
      await page.goto(target.origin+'/wp-admin/plugin-install.php?tab=upload');
      await page.locator('input[name="pluginzip"]').setInputFiles(path.resolve(file));
      await page.locator('#install-plugin-submit').click();
      const replace=page.locator('a.update-from-upload-overwrite');
      await replace.waitFor({state:'visible',timeout:30000});await replace.click();
      await page.waitForLoadState('load');
      const body=await page.locator('body').innerText();
      if(!/Plugin (?:updated|downgraded|installed) successfully\./.test(body))throw new Error('WordPress did not show a successful ZIP replacement');
      await page.screenshot({path:path.join(output,label+'-install.png'),fullPage:true});
      await page.goto(target.origin+'/wp-admin/plugins.php');
    }
    await upload(args.candidate,'02-upgrade');
    if(!await row.locator('a').filter({hasText:/^Deactivate$/}).count())throw new Error('Ordinary upgrade unexpectedly disabled the plugin');
    let state=observe('03-candidate');
    if(state.version!=='1.5.0'||!state.active)throw new Error('Candidate did not remain active');
    observe('04-pending-retry','retry');
    await upload(args.baseline,'05-downgrade');
    const activate=row.locator('a').filter({hasText:/^Activate$/});
    if(await activate.count()!==1)throw new Error('Old version has no manual Activate action');
    state=observe('06-inactive-old');
    if(state.version!=='1.3.2'||state.active||state.events.some(e=>e.args.length===0))throw new Error('Downgrade did not leave the old version inactive with default work cleared');
    if(JSON.stringify(state.raw_state)!==JSON.stringify(before.raw_state))throw new Error('Upload cycle changed raw saved data before activation');
    await page.screenshot({path:path.join(output,'07-inactive-plugins.png'),fullPage:true});
    await activate.click();await page.waitForLoadState('load');
    state=observe('08-manually-activated-old');
    const events=state.events.filter(e=>e.hook==='exchange-rates_data_update'&&e.args.length===0);
    if(!state.active||events.length!==1||events[0].schedule!=='hourly'||events[0].interval!==3600||!events[0].registered||state.events.some(e=>e.hook==='exchange-rates_data_retry'&&e.args.length===0))throw new Error('Manual activation did not restore a single hourly event');
    if(JSON.stringify(state.user_state)!==JSON.stringify(before.user_state))throw new Error('Manual activation changed saved user choices/content/rates');
    await page.screenshot({path:path.join(output,'09-active-plugins.png'),fullPage:true});
    if(errors.length)throw new Error('Browser errors occurred during the upload cycle');
    fs.writeFileSync(path.join(output,'results.json'),JSON.stringify({browser:browser.version(),site:args.site,records,pageErrors:errors,status:'PASS',manualActivationClicked:true},null,2)+'\n');
    process.stdout.write('PASS: real upload1.3.2 ->1.5.0 ->inactive1.3.2 ->manual Activate; hourly restored, saved data preserved.\n');
  } catch(error) {
    await page.screenshot({path:path.join(output,'failure.png'),fullPage:true});
    fs.writeFileSync(path.join(output,'failure.json'),JSON.stringify({error:error.message,records,pageErrors:errors,diagnostics},null,2)+'\n');throw error;
  } finally {await browser.close();}
})().catch(error=>{process.stderr.write(error.message+'\n');process.exitCode=1;});
