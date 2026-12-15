// CLD-29: browser qualification without npm dependencies (Chrome + Node 22).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { resolve, join, extname } from 'node:path';
import { once } from 'node:events';
import { setTimeout as delay } from 'node:timers/promises';

test('launcher and all learning routes switch French/English without altering learned state', {timeout: 90000}, async () => {
  const root = resolve('public');
  const profile = await mkdtemp(join(tmpdir(), 'blobora-language-'));
  const server = createServer(async (req, res) => {
    if (req.url === '/cloud/api/v1/clock') {
      res.setHeader('content-type', 'application/json');
      return res.end(JSON.stringify({time:'14:00',date:'Mardi · mode jour',nextRefreshMs:60000}));
    }
    const path = resolve(root, '.' + new URL(req.url,'http://localhost').pathname);
    if (!path.startsWith(root + '/')) { res.writeHead(404); return res.end(); }
    try {
      const file = await readFile(path);
      res.setHeader('content-type', {'html':'text/html; charset=utf-8','js':'text/javascript; charset=utf-8','css':'text/css'}[extname(path).slice(1)] || 'application/octet-stream');
      res.end(file);
    } catch { res.writeHead(404); res.end(); }
  });
  let browser, ws;
  const until = async (fn, description, attempts = 100) => {
    for (let i=0;i<attempts;i++) { const value=await fn(); if(value) return value; await delay(100); }
    throw Error('Timeout: ' + description);
  };
  try {
    server.listen(0,'127.0.0.1'); await once(server,'listening');
    browser = spawn(process.env.CHROME_BIN || 'google-chrome', ['--headless','--disable-gpu','--disable-dev-shm-usage','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{stdio:['ignore','ignore','pipe']});
    let startupError, chromeStderr = '';
    browser.on('error', error => startupError=error);
    browser.stderr.on('data', chunk => { chromeStderr = (chromeStderr + chunk.toString()).slice(-4000); });
    browser.on('exit', (code, signal) => { startupError = Error(`Chrome exited (${code ?? signal}): ${chromeStderr}`); });
    let port;
    try {
      port=await until(async()=>{if(startupError) throw startupError; return (await readFile(join(profile,'DevToolsActivePort'),'utf8').catch(()=> '')).split('\n')[0];},'Chrome',300);
    } catch (error) { throw Error(`${error.message}\nChrome stderr: ${chromeStderr}`); }
    const targets=await (await fetch('http://127.0.0.1:'+port+'/json/list')).json();
    ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
    await once(ws,'open');
    let seq=0; const pending=new Map(), errors=[];
    ws.addEventListener('message',({data})=>{
      const msg=JSON.parse(data);
      if(msg.method==='Runtime.exceptionThrown') errors.push(msg.params.exceptionDetails.text);
      if(pending.has(msg.id)){const {resolve,reject}=pending.get(msg.id);pending.delete(msg.id);msg.error?reject(Error(JSON.stringify(msg.error))):resolve(msg.result);}
    });
    const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
    const ev=async expression=>{const r=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;};
    const open=async id=>ev(`document.querySelector('[data-open="${id}"]').click()`);
    const close=()=>ev("document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}))");
    const language=async l=>{await open('settings');await ev(`(()=>{const s=document.querySelector('#launcher-language');s.value='${l}';s.dispatchEvent(new Event('change'));})()`);await close();};
    const text=selector=>ev(`document.querySelector(${JSON.stringify(selector)}).innerText`);
    const learning=()=>text('#learning');
    const button=label=>ev(`(()=>{const b=[...document.querySelectorAll('#learning button')].find(b=>b.innerText.includes(${JSON.stringify(label)}));if(!b)throw Error('Missing button');b.click()})()`);
    await call('Runtime.enable');await call('Page.enable');
    await call('Emulation.setDeviceMetricsOverride',{width:800,height:480,deviceScaleFactor:1,mobile:false});
    await call('Page.navigate',{url:'http://127.0.0.1:'+server.address().port+'/assets/cloud/launcher-prototype/index.html'});
    await until(()=>ev("document.readyState === 'complete' && Boolean(window.BloboraWidgetPicker)"),'launcher');
    await language('en');
    assert.equal(await ev('document.documentElement.lang'),'en');
    await until(async()=>await text('[data-server-date]')==='Tuesday · day mode','translated clock');
    for(const [id,title] of [['apps','App library'],['layout','Customize home'],['vehicle','Selected vehicle'],['diagnostic','About your head unit']]){
      await open(id);assert.equal(await text('#'+id+' h2'),title);await close();
    }
    await open('diagnostic');
    assert.match(await text('#diagnostic'), /Unavailable in this web prototype/);
    assert.equal(await ev("document.querySelector('#diagnostic details').open"), false);
    assert.equal(await ev("document.querySelector('#diagnostic-version') === null && document.querySelector('[data-run-diagnostic]') === null"), true);
    await ev("document.querySelector('#diagnostic details summary').click()");
    assert.equal(await ev("document.querySelector('#diagnostic details').open"), true);
    assert.match(await text('#diagnostic'), /API level is an Android identifier/);
    assert.equal(await ev("document.querySelector('#diagnostic button[data-run-diagnostic], #diagnostic input[type=text]') === null"), true);
    assert.equal(await ev("document.querySelector('#diagnostic').scrollWidth <= document.querySelector('#diagnostic').clientWidth + 1"), true);
    await close();
    await open('learning');assert.match(await learning(),/Learn my car/);
    await button('Learn my car');assert.match(await learning(),/How many doors/);
    await button('3 doors');assert.match(await learning(),/Do not touch anything/);
    await button('Stop');await button('Doors and trip computer');
    await button('Trip computer without an app');assert.match(await learning(),/Odometer/);
    await ev("document.querySelector('#learning input').value='1800000'");await button('Search');assert.match(await learning(),/Correct the following value/);
    await ev("document.querySelector('#learning input').value='184532'");await button('Search');assert.match(await learning(),/1 of 1 value/);
    await button('Doors and trip computer');await button('Trip computer from the vehicle app');await button('Vehicle info');
    await button('Capture');await button('Finish');assert.match(await learning(),/Check what the Launcher understood/);
    assert.equal(await ev("document.querySelector('#learning select').value"),'range');
    await button('Save');assert.match(await learning(),/Learned · 3/);
    await close();await language('fr');await open('diagnostic');assert.equal(await text('#diagnostic h2'),'À propos de votre autoradio');assert.match(await text('#diagnostic'),/Indisponible dans cette maquette web/);assert.equal(await ev("document.querySelector('#diagnostic-version') === null"),true);await close();await open('learning');assert.match(await learning(),/Appris · 3/);
    assert.equal(await ev("document.querySelector('#learning').scrollWidth <= document.querySelector('#learning').clientWidth + 1"),true);
    await close();await language('en');await call('Page.reload');
    await until(()=>ev("document.readyState === 'complete' && document.documentElement.lang === 'en'"),'persisted language');
    assert.deepEqual(errors,[]);
  } finally { ws?.close();browser?.kill();server.close();await delay(200);await rm(profile,{recursive:true,force:true,maxRetries:3});}
});
