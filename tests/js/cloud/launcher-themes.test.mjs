// CLD-31/32 — browser qualification without npm dependencies (Chrome + Node 22).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { resolve, join, extname } from 'node:path';
import { once } from 'node:events';
import { setTimeout as delay } from 'node:timers/promises';

test('Six themes reuse all widgets and preserve state at 800×480 and 1280×720', {timeout: 90000}, async () => {
  const root = resolve('public');
  const profile = await mkdtemp(join(tmpdir(), 'blobora-themes-'));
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
      if(msg.method==='Runtime.exceptionThrown') errors.push(msg.params.exceptionDetails.exception?.description || msg.params.exceptionDetails.text);
      if(pending.has(msg.id)){const {resolve,reject}=pending.get(msg.id);pending.delete(msg.id);msg.error?reject(Error(JSON.stringify(msg.error))):resolve(msg.result);}
    });
    const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
    const ev=async expression=>{const r=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;};
    const open=async id=>ev(`document.querySelector('[data-tools-toggle]').click(); document.querySelector('[data-tools-menu] [data-open="${id}"]').click()`);
    const close=()=>ev("document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}))");
    const origin='blobora-origin', horizon='blobora-horizon';
    const themes=['origin','horizon','pulse','heritage','touring','vision'].map(name=>'blobora-'+name);
    const url='http://127.0.0.1:'+server.address().port+'/assets/cloud/launcher-prototype/index.html';
    const ready=async()=>{try{await until(()=>ev("!window.__previousThemePage && document.readyState === 'complete' && Boolean(window.BloboraWidgetPicker)").catch(()=>false),'launcher');}catch(error){throw Error(error.message+'; browser errors: '+JSON.stringify(errors));}await close();};
    const navigate=async(method,params={})=>{await ev("window.__previousThemePage=true").catch(()=>{});await call(method,params);await ready();};
    const theme=()=>ev("document.body.dataset.interfaceTheme");
    const selection=async id=>{await open('layout');await ev(`document.querySelector('#layout [data-interface-theme-choice="${id}"]').click()`);await close();};
    const types=['speed','rpm','fuel','temperature','odometer','trip','vehicle','brand','carModel','oel','vumeter'];
    const size=async(width,height)=>call('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
    const layoutKey='blobora.launcher.dashboardLayout';
    await call('Runtime.enable');await call('Page.enable');
    await size(800,480);await navigate('Page.navigate',{url});
    assert.equal(await theme(),origin);
    // Seed every existing widget type in two existing desktops.
    // These are synthetic user preferences, not a second registry or new widgets.
    const pages = [{layout:'left-large',widgets:types.slice(0,5).map((type,i)=>({type,id:'test-'+type,zone:i===0?'large':'small-'+i}))},
      {layout:'equal',widgets:types.slice(5).map((type,i)=>({type,id:'test-'+type,zone:'cell-'+(i+1)}))}];
    const config={layout:'equal',activePage:0,pages};
    const seed=async()=>{await ev(`localStorage.setItem('${layoutKey}',${JSON.stringify(JSON.stringify(config))})`);await navigate('Page.reload');};
    const inventory=()=>ev("Array.from(document.querySelectorAll('[data-widget-id]')).map(w=>[w.dataset.widgetId,w.dataset.widgetType,w.dataset.zone,w.dataset.pageIndex])");
    await seed();
    // The launcher adds one widget per decoded VAN IDEN to a layout that has none,
    // without moving the widgets already placed.
    const vanTypes=await ev("window.BloboraVanSimulatorWidgets.IDENS.map(iden=>'van-'+iden.id)");
    assert.equal(vanTypes.length,21);
    const completed=await inventory();
    assert.deepEqual(completed.map(w=>w[1]).sort(),[...types,...vanTypes].sort(),'each widget type exactly once');
    const placed=pages.flatMap((page,index)=>page.widgets.map(w=>[w.id,w.type,w.zone,String(index)]));
    assert.deepEqual(completed.filter(w=>types.includes(w[1])).sort(),placed.sort(),'placed widgets are not moved');
    // Then give the VAN widgets their own desktops: the first two stay as seeded.
    for(let i=0;i<vanTypes.length;i+=8) pages.push({layout:'equal',widgets:vanTypes.slice(i,i+8).map((type,j)=>({type,id:'test-'+type,zone:'cell-'+(j+1)}))});
    await seed();
    const initial=await inventory(); assert.equal(initial.length,types.length+vanTypes.length);
    await ev("window.savedWidgets = Array.from(document.querySelectorAll('[data-widget-id]')); window.savedMedia = document.querySelector('.media-card');");
    const snapshot=JSON.stringify({type:'blobora.simulator.snapshot.v1',protocolVersion:1,state:{origin:'SIMULATED',speedKph:73,rpm:2300}});
    await ev(`window.postMessage(${snapshot},location.origin)`);
    await until(()=>ev("document.querySelector('[data-speed-reading]').textContent.trim()==='73'"),'synthetic speed');
    const screenBounds=()=>ev(`(()=>{const rect=s=>document.querySelector(s).getBoundingClientRect().toJSON();return {a:rect('.hero'),b:rect('.dock'),r:rect('.rail'),large:rect('[data-widget-id="test-speed"]'),s1:rect('[data-widget-id="test-rpm"]'),s2:rect('[data-widget-id="test-fuel"]'),width:document.documentElement.clientWidth,height:document.documentElement.clientHeight}})()`);
    for(const [width,height] of [[800,480],[1280,720]]){
      await size(width,height);
      for(const id of themes){
        await selection(id);assert.equal(await theme(),id);
        const h=await screenBounds();
        for(const box of [h.a,h.b,h.r]) assert.ok(box.left>=-1 && box.top>=-1 && box.right<=h.width+1 && box.bottom<=h.height+1 && box.width>0 && box.height>0,id+' fits viewport');
        if(id===horizon) assert.ok(h.b.left>=h.a.right-1,'Horizon dock right of dashboard');
        else if(id==='blobora-heritage') assert.ok(h.b.bottom<=h.a.top+1 && h.r.left>=h.a.right-1,'Heritage dock above, rail right');
        else if(id==='blobora-touring') assert.ok(h.b.right<=h.a.left+1 && h.r.top>=h.a.bottom-1,'Touring side dock, rail below');
        else {
          assert.ok(h.b.top>=h.a.bottom-1,id+' dock below dashboard');
          if(id==='blobora-pulse') assert.ok(h.r.bottom<=h.a.top+1,'Pulse rail above');
          if(id==='blobora-vision') assert.ok(h.r.right<=h.a.left+1,'Vision rail left');
        }
        if(['blobora-pulse','blobora-vision'].includes(id)) assert.ok(h.s1.right<=h.large.left+1 && h.large.right<=h.s2.left+1,'large widget centrally positioned, side widgets not overlapping');
        assert.deepEqual(await inventory(),initial);
        assert.equal(await ev("window.savedWidgets.every((w,i)=>w===document.querySelectorAll('[data-widget-id]')[i]) && window.savedMedia===document.querySelector('.media-card')"),true);
        assert.equal(await ev("document.querySelector('[data-speed-reading]').textContent.trim()"),'73');
        const pressed=await ev("Array.from(document.querySelectorAll('[data-interface-theme-choice]')).filter(b=>b.getAttribute('aria-pressed')==='true').map(b=>b.dataset.interfaceThemeChoice)");
        assert.deepEqual(pressed,[id,id]);
        await open('settings');
        await ev("document.querySelector('#settings [data-theme-choice=light]').click()");
        assert.equal(await ev("document.body.classList.contains('theme-light')"),true);
        assert.equal(await theme(),id);
        await ev("document.querySelector('#settings [data-theme-choice=dark]').click()");
        await close();
      }
    }
    await selection(horizon);
    // On the second desktop, the same widget selector is reachable in Touring.
    await ev("document.querySelectorAll('.dashboard-page-button:not(.dashboard-page-add):not(.dashboard-page-layout):not(.dashboard-page-remove)')[1].click()");
    await until(()=>ev("Math.abs(document.querySelector('[data-dashboard]').scrollLeft-document.querySelector('[data-dashboard]').clientWidth)<2"),'second desktop');
    await selection(origin); await selection("blobora-touring");
    assert.ok(await ev("Math.abs(document.querySelector('[data-dashboard]').scrollLeft-document.querySelector('[data-dashboard]').clientWidth)<2"));
    const point=await ev("(()=>{const r=document.querySelector('.dashboard-page[data-page-index=\"1\"] .dashboard-zone[data-empty=true]').getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()");
    await call('Input.dispatchMouseEvent',{type:'mousePressed',x:point.x,y:point.y,button:'left',clickCount:1});
    await until(()=>ev("!document.querySelector('#widget-picker').hidden"),'same widget picker');
    await call('Input.dispatchMouseEvent',{type:'mouseReleased',x:point.x,y:point.y,button:'left',clickCount:1});
    await delay(50);
    await ev("document.querySelector('[data-widget-choice=speed]').click()");
    const withAdded=await inventory();assert.equal(withAdded.length,initial.length+1);
    await selection(origin);assert.deepEqual(await inventory(),withAdded);await selection("blobora-touring");
    await open('settings');
    await ev("const s=document.querySelector('#launcher-language');s.value='en';s.dispatchEvent(new Event('change'))");
    assert.equal(await ev("document.querySelector('#settings [data-i18n=interfaceTheme]').innerText"),'Appearance and themes');
    await close();
    await navigate('Page.reload');assert.equal(await theme(),'blobora-touring');
    assert.deepEqual(await inventory(),withAdded);
    // Exercise the real gallery embedding mode rather than navigating the
    // main test tab away from its persisted dashboard.
    await ev(`(()=>{const frame=document.createElement('iframe');frame.id='theme-test-showcase';frame.src=${JSON.stringify(url+'?vitrine=speed')};frame.width='320';frame.height='180';document.body.append(frame);})()`);
    const showcase=expr=>ev(`(()=>{const w=document.getElementById('theme-test-showcase').contentWindow;const d=w.document;return ${expr}})()`);
    try {
      await until(()=>showcase("d.readyState==='complete' && d.body?.classList.contains('is-vitrine') && d.querySelectorAll('[data-widget-id]').length===1").catch(()=>false),'embedded widget showcase');
    } catch (error) {
      throw Error(error.message+'; state: '+JSON.stringify(await showcase("({url:w.location.href,ready:d.readyState,theme:d.body?.dataset.interfaceTheme,widgets:d.querySelectorAll('[data-widget-id]').length})"))+'; browser errors: '+JSON.stringify(errors));
    }
    assert.equal(await showcase("d.body.dataset.interfaceTheme"),origin);
    assert.equal(await showcase("d.querySelector('[data-widget-id]').dataset.widgetType"),'speed');
    await ev("document.getElementById('theme-test-showcase').remove()");
    assert.equal(await theme(),'blobora-touring');
    assert.deepEqual(await inventory(),withAdded);
    assert.equal(await ev("localStorage.getItem('blobora.launcher.interfaceTheme')"),'blobora-touring');
    await ev("localStorage.setItem('blobora.launcher.interfaceTheme','invalid')");await navigate('Page.reload');
    assert.equal(await theme(),origin);
    assert.deepEqual(errors,[]);
  } finally { ws?.close();browser?.kill();server.close();await delay(200);await rm(profile,{recursive:true,force:true,maxRetries:3});}
});
