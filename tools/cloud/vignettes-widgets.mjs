#!/usr/bin/env node
// Blobora Portal (CLD-25) — production des vignettes de la galerie des widgets.
//
// Outil de développement, jamais exécuté par le portail. Il ouvre la maquette Launcher en
// mode vitrine (`index.html?vitrine=<type>`) dans un navigateur Chromium sans fenêtre,
// joue le cycle de démo de chaque widget (public/assets/js/cloud/demo-widgets.js), capture
// les images et les assemble en WebP animé avec `img2webp` (libwebp) :
//   public/assets/cloud/vitrine/<type>.webp       animée, en boucle, 6 s au plus, 12 i/s, 320 × 200
//   public/assets/cloud/vitrine/<type>-fixe.webp  première image du cycle
//
// Usage : node tools/cloud/vignettes-widgets.mjs [type …]
// Prérequis : Node 22 ou plus (WebSocket intégré), `img2webp` dans le PATH, un navigateur
// Chromium (Edge, Chrome ou Chromium ; chemin forcé par la variable NAVIGATEUR).
// À relancer quand le dessin d'un widget change. Aucune dépendance npm.

import { createServer } from 'node:http';
import { spawn, execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { mkdtempSync, readFileSync, writeFileSync, existsSync, statSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, extname, resolve, dirname, normalize } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const publicDir = join(racine, 'public');
const sortie = join(publicDir, 'assets/cloud/vitrine');
const demo = createRequire(import.meta.url)(join(publicDir, 'assets/js/cloud/demo-widgets.js'));

const LARGEUR = 320, HAUTEUR = 200, IMAGES_PAR_SECONDE = 12, DUREE_MAX_MS = 6000, TAILLE_MAX = 300 * 1024;
const GRAINE = 1;

const navigateurs = [
  process.env.NAVIGATEUR,
  '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge',
  '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
  '/Applications/Chromium.app/Contents/MacOS/Chromium',
  '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome'
].filter(Boolean);
const executable = navigateurs.find(chemin => existsSync(chemin));
if (!executable) { console.error('Aucun navigateur Chromium trouvé : définissez NAVIGATEUR.'); process.exit(1); }

/* ---- Serveur statique local : public/ et un faux /cloud/api/v1/clock ---- */
// Vignette de la Voiture : aucun pack n'est distribué, on dessine une silhouette générique
// pilotée par le même cycle (roues selon la vitesse, puis ouvrants un par un).
const PAGE_VOITURE = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>
html,body{margin:0;height:100%;background:radial-gradient(ellipse at 50% 45%,#122537,#060f18);font:600 12px system-ui,sans-serif;color:#c1ccd3}
svg{position:absolute;inset:10px 10px 34px}p{position:absolute;left:0;right:0;bottom:8px;margin:0;text-align:center;letter-spacing:.08em}
.ouvrant{fill:none;stroke:transparent;stroke-width:3}.ouvrant.ouvert{stroke:#55c8fa;fill:rgb(85 200 250 / 22%)}</style></head><body>
<svg viewBox="0 0 300 140" aria-hidden="true">
<path d="M18 98 L22 74 Q26 64 40 62 L88 56 L118 34 Q128 28 142 28 L196 28 Q210 28 220 38 L242 58 L268 64 Q282 68 284 82 L284 98 Z" fill="#2b4a63" stroke="#7fb6d6" stroke-width="2"/>
<path d="M98 58 L124 38 Q130 34 140 34 L160 34 L160 58 Z M166 34 L194 34 Q204 34 212 42 L232 58 L166 58 Z" fill="#9fd8ff" opacity=".35"/>
<path id="hood" class="ouvrant" d="M242 58 L268 64 Q282 68 284 82 L246 80 Z"/><path id="tailgate" class="ouvrant" d="M18 98 L22 74 Q26 64 40 62 L44 96 Z"/>
<path id="driver" class="ouvrant" d="M164 60 L232 60 L236 96 L164 96 Z"/><path id="rearLeft" class="ouvrant" d="M96 60 L160 60 L160 96 L92 96 Z"/>
<g id="r1" transform="translate(72 100)"><circle r="20" fill="#0b1622" stroke="#c1ccd3" stroke-width="4"/><path d="M0 -14 V14 M-14 0 H14" stroke="#c1ccd3" stroke-width="3"/></g>
<g id="r2" transform="translate(236 100)"><circle r="20" fill="#0b1622" stroke="#c1ccd3" stroke-width="4"/><path d="M0 -14 V14 M-14 0 H14" stroke="#c1ccd3" stroke-width="3"/></g>
</svg><p id="texte">VOITURE</p><script>
let angle=0,dernier=0;
window.appliquer=(etat,t)=>{const v=etat.state.speedKph||0;angle=(angle+v*(t-dernier)/40)%360;dernier=t;
for(const id of ['r1','r2']){const g=document.getElementById(id);g.setAttribute('transform',g.getAttribute('transform').replace(/ rotate\\([^)]*\\)/,'')+' rotate('+angle.toFixed(1)+')');}
const portes={driver:'vehicle.doors.driver',rearLeft:'vehicle.doors.rearLeft',tailgate:'vehicle.tailgate',hood:'vehicle.hood'};
const ouverts=etat.doors||{};for(const [id,signal] of Object.entries(portes))document.getElementById(id).classList.toggle('ouvert',ouverts[signal]===true||(signal==='vehicle.doors.driver'&&ouverts['vehicle.doors.passenger'])||(signal==='vehicle.doors.rearLeft'&&ouverts['vehicle.doors.rearRight']));
document.getElementById('texte').textContent=Object.values(ouverts).some(Boolean)?'OUVRANTS':Math.round(v)+' KM/H';};
</script></body></html>`;

const types = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.json': 'application/json', '.webp': 'image/webp', '.png': 'image/png' };
const serveur = createServer((requete, reponse) => {
  const chemin = decodeURIComponent(new URL(requete.url, 'http://local').pathname);
  if (chemin === '/__vignette-voiture.html') { reponse.writeHead(200, { 'content-type': 'text/html; charset=utf-8' }); reponse.end(PAGE_VOITURE); return; }
  if (chemin === '/cloud/api/v1/clock') { reponse.writeHead(200, { 'content-type': 'application/json' }); reponse.end(JSON.stringify({ time: '10:42', date: 'Lundi · mode jour', nextRefreshMs: 60000 })); return; }
  const fichier = normalize(join(publicDir, chemin));
  if (!fichier.startsWith(publicDir) || !existsSync(fichier) || statSync(fichier).isDirectory()) { reponse.writeHead(404); reponse.end(); return; }
  reponse.writeHead(200, { 'content-type': types[extname(fichier)] || 'application/octet-stream' });
  reponse.end(readFileSync(fichier));
});
await new Promise(ok => serveur.listen(0, '127.0.0.1', ok));
const origine = `http://127.0.0.1:${serveur.address().port}`;

/* ---- Navigateur sans fenêtre piloté par le protocole DevTools ---- */
const profil = mkdtempSync(join(tmpdir(), 'blobora-vignettes-'));
const processus = spawn(executable, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profil}`, `--window-size=${LARGEUR},${HAUTEUR}`, '--force-device-scale-factor=1', '--hide-scrollbars', '--mute-audio', '--no-first-run', '--no-default-browser-check', 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
const adresse = await new Promise((ok, echec) => {
  let tampon = '';
  processus.stderr.on('data', morceau => { tampon += morceau; const trouve = tampon.match(/DevTools listening on (ws:\/\/\S+)/); if (trouve) ok(trouve[1]); });
  setTimeout(() => echec(new Error('Le navigateur ne répond pas.')), 20000);
});
const port = new URL(adresse).port;
const cibles = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
const page = cibles.find(cible => cible.type === 'page');
const socket = new WebSocket(page.webSocketDebuggerUrl);
await new Promise(ok => socket.addEventListener('open', ok, { once: true }));
let suivant = 0;
const attentes = new Map();
const evenements = [];
socket.addEventListener('message', ({ data }) => {
  const message = JSON.parse(data);
  if (message.id && attentes.has(message.id)) { const { ok, echec } = attentes.get(message.id); attentes.delete(message.id); message.error ? echec(new Error(message.error.message)) : ok(message.result); }
  else if (message.method) evenements.push(message.method);
});
const cdp = (method, params = {}) => new Promise((ok, echec) => { const id = ++suivant; attentes.set(id, { ok, echec }); socket.send(JSON.stringify({ id, method, params })); });
const evaluer = async expression => (await cdp('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })).result?.value;
const pause = ms => new Promise(ok => setTimeout(ok, ms));

await cdp('Page.enable');
await cdp('Runtime.enable');
await cdp('Emulation.setDeviceMetricsOverride', { width: LARGEUR, height: HAUTEUR, deviceScaleFactor: 1, mobile: false });

const capturer = async fichier => {
  const { data } = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
  writeFileSync(fichier, Buffer.from(data, 'base64'));
};
const ouvrir = async type => {
  evenements.length = 0;
  const url = type === 'carModel' ? `${origine}/__vignette-voiture.html` : `${origine}/assets/cloud/launcher-prototype/index.html?vitrine=${type}`;
  await cdp('Page.navigate', { url });
  for (let i = 0; i < 100 && !evenements.includes('Page.loadEventFired'); i++) await pause(50);
  // Les transitions CSS suivraient le temps réel de capture : on les coupe, les clignotements restent.
  await evaluer(`(() => { const style = document.createElement('style'); style.textContent = '*, *::before, *::after { transition: none !important; }'; document.head.append(style); })()`);
  await pause(600);
};
const appliquer = async (type, tMs) => {
  const etat = demo.etat(type, tMs, { graine: GRAINE });
  if (type === 'carModel') { await evaluer(`window.appliquer(${JSON.stringify(etat)}, ${tMs})`); return; }
  await evaluer(`window.postMessage(${JSON.stringify({ type: 'blobora.simulator.snapshot.v1', protocolVersion: 1, demo: true, ...etat })}, location.origin)`);
  await evaluer('new Promise(ok => requestAnimationFrame(() => requestAnimationFrame(ok)))');
};

const demandes = process.argv.slice(2);
const liste = demandes.length ? demo.types().filter(type => demandes.includes(type)) : demo.types();
try {
  for (const type of liste) {
    const travail = mkdtempSync(join(tmpdir(), `vignette-${type}-`));
    await ouvrir(type);
    // Durée du cycle ramenée à 6 s au plus ; un widget sans cycle est capturé en temps réel.
    const duree = demo.aCycle(type) ? demo.dureeCycle(type, 0, GRAINE) : DUREE_MAX_MS;
    const images = Math.round(Math.min(duree, DUREE_MAX_MS) / 1000 * IMAGES_PAR_SECONDE);
    const statique = ['brand', 'vehicle', 'oel'].includes(type);
    const total = statique ? 1 : images;
    const fichiers = [];
    for (let i = 0; i < total; i++) {
      await appliquer(type, i * duree / images);
      if (type === 'vumeter') await pause(40); // Laisse l'aiguille suivre le niveau.
      const fichier = join(travail, `${String(i).padStart(3, '0')}.png`);
      await capturer(fichier);
      fichiers.push(fichier);
    }
    const anime = join(sortie, `${type}.webp`), fixe = join(sortie, `${type}-fixe.webp`);
    const delai = String(Math.round(1000 / IMAGES_PAR_SECONDE));
    for (const qualite of [70, 60, 50, 40]) {
      execFileSync('img2webp', ['-loop', '0', '-min_size', '-lossy', '-q', String(qualite), '-m', '6', '-d', delai, ...fichiers, '-o', anime], { stdio: 'ignore' });
      if (statSync(anime).size <= TAILLE_MAX) break;
    }
    execFileSync('img2webp', ['-lossy', '-q', '80', '-m', '6', fichiers[0], '-o', fixe], { stdio: 'ignore' });
    console.log(`${type.padEnd(12)} ${String(total).padStart(3)} image(s) · ${Math.round(statSync(anime).size / 1024)} Ko · fixe ${Math.round(statSync(fixe).size / 1024)} Ko`);
    if (statSync(anime).size > TAILLE_MAX) console.warn(`  ${type}.webp dépasse 300 Ko`);
    rmSync(travail, { recursive: true, force: true });
  }
} finally {
  socket.close();
  processus.kill();
  serveur.close();
  await pause(300);
  rmSync(profil, { recursive: true, force: true });
}
