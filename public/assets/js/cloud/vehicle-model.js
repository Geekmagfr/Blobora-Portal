const VM_EN = Object.freeze({
  "Aucun pack chargé": "No pack loaded",
  "Sans données": "No data",
  "Modélisation véhicule": "Vehicle model",
  "Modèle du véhicule": "Vehicle model",
  "Vue de dessus": "Top view",
  "Figée": "Locked",
  "Tourner à gauche": "Turn left",
  "Vue Extérieur": "Exterior view",
  "Vue dessus": "Top view",
  "Vue cockpit": "Cockpit view",
  "Intérieur": "Interior",
  "Tourner à droite": "Turn right",
  "Figer": "Lock",
  "Faites glisser le modèle pour le faire tourner. Touchez-le pour figer ou libérer son orientation.": "Drag the model to rotate it. Tap to lock or unlock its orientation.",
  "État des ouvrants": "Door status",
  "Modèle véhicule. Faites glisser pour tourner, touchez pour figer l’orientation.": "Vehicle model. Drag to rotate; tap to lock orientation.",
  "Mode déplacement du widget. Faites glisser la tuile vers une zone ou la corbeille.": "Widget move mode. Drag the tile to a zone or the trash.",
  "Orientation figée.": "Orientation locked.",
  "Orientation automatique.": "Automatic orientation.",
  " Libérer": " Unlock",
  " Figer": " Lock",
  "Conducteur": "Driver",
  "Passager": "Passenger",
  "Arrière gauche": "Rear left",
  "Arrière droit": "Rear right",
  "Coffre": "Tailgate",
  "Capot": "Bonnet",
  "inconnu": "unknown",
  "ouvert": "open",
  "fermé": "closed",
  "Simulation locale": "Local simulation",
  "Ouvrant ouvert": "Door open",
  "Tous fermés": "All closed",
  "État partiel": "Partial state",
  "Rotation par vues. Les images flow sont présentes; leur interpolation n’est pas définie par le format public.": "Frame-based rotation. Flow images are present; their interpolation is not defined by the public format.",
  "Vue intérieure du poste de conduite": "Interior dashboard view",
  "Transition vers la vue intérieure": "Transition to interior view",
  "Ce pack ne contient pas de vue cockpit.": "This pack does not contain a cockpit view."
});
const vmText = text => typeof document !== 'undefined' && document.documentElement.lang === 'en' ? (VM_EN[text] ?? text) : text;
const MAX_UNPACKED = 96 * 1024 * 1024;
const MAX_ENTRIES = 1200;
const DOORS = [
  {id:'fl', signal:'vehicle.doors.driver', label:'Conducteur'},
  {id:'fr', signal:'vehicle.doors.passenger', label:'Passager'},
  {id:'rl', signal:'vehicle.doors.rearLeft', label:'Arrière gauche'},
  {id:'rr', signal:'vehicle.doors.rearRight', label:'Arrière droit'},
  {id:'trunk', signal:'vehicle.tailgate', label:'Coffre'},
  {id:'hood', signal:'vehicle.hood', label:'Capot'}
];
const textDecoder = new TextDecoder('utf-8');
// CLD-21 : orientation selon la vitesse synthétique. Hystérésis pour éviter
// que la voiture tourne sans cesse autour d'une vitesse de seuil.
const MOVING_FROM_KPH = 5;
const STOPPED_BELOW_KPH = 2;
const STOP_CONFIRM_MS = 3000;
const RETURN_TO_REAR_MS = 5000;
// Un tap simple attend la fin de la fenêtre du double-tap (mode déplacement du Launcher).
const TAP_DELAY_MS = 400;
const TAP_TOLERANCE_PX = 10;
const TURN_TOTAL_MS = 600;
const TURN_STEP_MAX_MS = 70;
// CLD-22 : dans un widget large, la voiture qui roule se range contre le bord gauche
// et libère à droite une zone de widget intérieure (compteur de vitesse dans le Launcher).
const DOCK_MIN_RATIO = 1.6;
const DOCK_MIN_INSET_PX = 120;
// Marges intérieures, en fraction de la hauteur du widget.
const EDGE_MARGIN_RATIO = 0.04;
const INSET_GAP_RATIO = 0.04;
// Mesure de la silhouette : image réduite, lignes et colonnes trop minces ignorées (antenne).
const MEASURE_WIDTH = 240;
const MEASURE_MIN_PIXELS = 4;
const LOCK_ICON = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Z"/></svg>';

function crc32(bytes) {
  let crc = 0xffffffff;
  for (const byte of bytes) {
    crc ^= byte;
    for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ (0xedb88320 & -(crc & 1));
  }
  return (crc ^ 0xffffffff) >>> 0;
}

async function inflateRaw(bytes, expectedSize) {
  if (typeof DecompressionStream !== 'function') {
    throw new Error('Ce WebView ne sait pas décompresser les entrées ZIP. Fournir l’adaptateur ZIP natif décrit dans le README.');
  }
  let stream;
  try { stream = new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate-raw')); }
  catch { throw new Error('La décompression ZIP deflate-raw n’est pas disponible dans ce WebView.'); }
  const reader = stream.getReader();
  const chunks = [];
  let length = 0;
  while (true) {
    const {value, done} = await reader.read();
    if (done) break;
    length += value.byteLength;
    if (length > expectedSize || length > MAX_UNPACKED) {
      await reader.cancel();
      throw new Error('Une entrée ZIP dépasse sa taille déclarée.');
    }
    chunks.push(value);
  }
  const result = new Uint8Array(length);
  let offset = 0;
  for (const chunk of chunks) { result.set(chunk, offset); offset += chunk.byteLength; }
  return result;
}

const MAX_TECHNICAL_JSON = 64 * 1024;
/**
 * CLD-24 : sections techniques facultatives du pack (vehicle.json, powertrain.json).
 * Elles ne bloquent jamais le rendu 3D : une section absente vaut null, une section illisible
 * est signalée par un message ; la validation métier est faite par BloboraTransmission.
 */
function readTechnicalSections(incoming) {
  const read = name => {
    const bytes = incoming.get(name);
    if (!bytes) return {value: null, error: null};
    if (bytes.length > MAX_TECHNICAL_JSON) return {value: null, error: name + ' dépasse 64 Kio.'};
    try {
      const value = JSON.parse(textDecoder.decode(bytes));
      return value && typeof value === 'object' && !Array.isArray(value) ? {value, error: null} : {value: null, error: name + ' doit contenir un objet JSON.'};
    } catch { return {value: null, error: name + ' n’est pas un JSON valide.'}; }
  };
  const vehicle = read('vehicle.json');
  const powertrain = read('powertrain.json');
  return {vehicle: vehicle.value, vehicleError: vehicle.error, powertrain: powertrain.value, powertrainError: powertrain.error};
}

async function readZip(blob) {
  if (!(blob instanceof Blob)) throw new Error('Le pack doit être fourni sous forme de fichier ZIP.');
  if (typeof globalThis.BloboraVehiclePackAdapter?.readPack === 'function') {
    const adapted = await globalThis.BloboraVehiclePackAdapter.readPack(blob);
    const entries = adapted instanceof Map ? adapted : new Map(Object.entries(adapted || {}));
    if (entries.size > MAX_ENTRIES) throw new Error('Le pack contient trop de fichiers.');
    let total = 0;
    const normalized = new Map();
    for (const [rawName, rawValue] of entries) {
      const name = String(rawName).replaceAll('\\', '/');
      if (name.startsWith('/') || /^[a-zA-Z]:/.test(name) || name.split('/').includes('..')) throw new Error('Le pack contient un chemin de fichier non sûr.');
      if (name.endsWith('/') || name.startsWith('__MACOSX/') || name.split('/').some(part => part.startsWith('._'))) continue;
      const bytes = rawValue instanceof Uint8Array ? rawValue : rawValue instanceof ArrayBuffer ? new Uint8Array(rawValue) : typeof rawValue === 'string' ? Uint8Array.from(atob(rawValue), char => char.charCodeAt(0)) : null;
      if (!bytes) throw new Error(`L’adaptateur ZIP a renvoyé un format invalide pour ${name}.`);
      total += bytes.byteLength;
      if (total > MAX_UNPACKED) throw new Error('Les fichiers décompressés dépassent la limite de sécurité de 96 Mio.');
      normalized.set(name, bytes);
    }
    return normalized;
  }
  const data = new Uint8Array(await blob.arrayBuffer());
  const view = new DataView(data.buffer, data.byteOffset, data.byteLength);
  const sig = (p) => p >= 0 && p + 4 <= view.byteLength ? view.getUint32(p, true) : 0;
  let end = -1;
  for (let p = Math.max(0, data.length - 65557); p <= data.length - 22; p++) {
    if (sig(p) === 0x06054b50) end = p;
  }
  if (end < 0) throw new Error('Fin de répertoire ZIP absente ou archive non compatible.');
  if (view.getUint16(end + 4, true) || view.getUint16(end + 6, true)) throw new Error('Les archives ZIP multi-disques ne sont pas prises en charge.');
  const count = view.getUint16(end + 10, true);
  const cdSize = view.getUint32(end + 12, true);
  const cdStart = view.getUint32(end + 16, true);
  if (count === 0xffff || cdSize === 0xffffffff || cdStart === 0xffffffff) throw new Error('ZIP64 dépasse le format de pack accepté.');
  if (count > MAX_ENTRIES || cdStart + cdSize > data.length) throw new Error('Répertoire ZIP invalide ou trop volumineux.');

  const entries = new Map();
  let p = cdStart;
  let unpacked = 0;
  for (let n = 0; n < count; n++) {
    if (sig(p) !== 0x02014b50 || p + 46 > data.length) throw new Error('Entrée ZIP endommagée.');
    const flags = view.getUint16(p + 8, true);
    const method = view.getUint16(p + 10, true);
    const expectedCrc = view.getUint32(p + 16, true);
    const compressedSize = view.getUint32(p + 20, true);
    const plainSize = view.getUint32(p + 24, true);
    const nameLength = view.getUint16(p + 28, true);
    const extraLength = view.getUint16(p + 30, true);
    const commentLength = view.getUint16(p + 32, true);
    const localOffset = view.getUint32(p + 42, true);
    if (flags & 1) throw new Error('Les entrées ZIP chiffrées ne sont pas prises en charge.');
    if ([compressedSize, plainSize, localOffset].includes(0xffffffff)) throw new Error('Entrée ZIP64 non prise en charge.');
    const rawName = data.subarray(p + 46, p + 46 + nameLength);
    const name = textDecoder.decode(rawName).replaceAll('\\', '/');
    if (name.startsWith('/') || /^[a-zA-Z]:/.test(name) || name.split('/').includes('..')) throw new Error('Le pack contient un chemin de fichier non sûr.');
    p += 46 + nameLength + extraLength + commentLength;
    if (!name || name.endsWith('/') || name.startsWith('__MACOSX/') || name.split('/').some(part => part.startsWith('._'))) continue;
    if (entries.has(name)) throw new Error(`Entrée dupliquée dans le pack : ${name}`);
    unpacked += plainSize;
    if (unpacked > MAX_UNPACKED) throw new Error('Les fichiers décompressés dépassent la limite de sécurité de 96 Mio.');
    if (sig(localOffset) !== 0x04034b50 || localOffset + 30 > data.length) throw new Error(`En-tête absent pour ${name}.`);
    const localName = view.getUint16(localOffset + 26, true);
    const localExtra = view.getUint16(localOffset + 28, true);
    const start = localOffset + 30 + localName + localExtra;
    if (view.getUint16(localOffset + 8, true) !== method) throw new Error(`Compression incohérente pour ${name}.`);
    const compressed = data.subarray(start, start + compressedSize);
    if (start + compressedSize > data.length) throw new Error(`Données tronquées pour ${name}.`);
    let bytes;
    if (method === 0) bytes = compressed.slice();
    else if (method === 8) bytes = await inflateRaw(compressed, plainSize);
    else throw new Error(`Méthode ZIP ${method} non prise en charge (${name}).`);
    if (bytes.length !== plainSize || crc32(bytes) !== expectedCrc) throw new Error(`Somme de contrôle invalide pour ${name}.`);
    entries.set(name, bytes);
  }
  if (p !== cdStart + cdSize) throw new Error('Taille du répertoire ZIP incohérente.');
  return entries;
}

function packPath(files, candidates) {
  for (const path of candidates) if (files.has(path)) return path;
  return null;
}

function stateValue(input, key) {
  const observation = input?.[key];
  if (observation === true || observation === false) return observation;
  if (observation == null) return null;
  if (typeof observation === 'object') {
    if (observation.valid === false || observation.quality === 'stale' || observation.quality === 'invalid' || observation.quality === 'unavailable') return null;
    const received = Date.parse(observation.receivedAt || '');
    if (Number.isFinite(observation.ttlMs) && Number.isFinite(received) && Date.now() - received > observation.ttlMs) return null;
    if ('value' in observation) return typeof observation.value === 'boolean' ? observation.value : null;
  }
  return null;
}

/** Boîte de la silhouette en fractions de l'image, ou null si l'image est vide. */
function silhouette(imageData) {
  const {width, height, data} = imageData;
  // Fond transparent, ou à défaut couleur du coin supérieur gauche.
  const transparent = data[3] < 16;
  const [r0, g0, b0] = data;
  const columns = new Uint16Array(width), rows = new Uint16Array(height);
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const i = (y * width + x) * 4;
      const solid = transparent ? data[i + 3] >= 48
        : data[i + 3] >= 48 && Math.abs(data[i] - r0) + Math.abs(data[i + 1] - g0) + Math.abs(data[i + 2] - b0) > 36;
      if (solid) { columns[x]++; rows[y]++; }
    }
  }
  const first = list => list.findIndex(count => count >= MEASURE_MIN_PIXELS);
  const last = list => list.length - 1 - [...list].reverse().findIndex(count => count >= MEASURE_MIN_PIXELS);
  const left = first(columns), top = first(rows);
  if (left < 0 || top < 0) return null;
  return {left:left / width, right:(last(columns) + 1) / width, top:top / height, bottom:(last(rows) + 1) / height};
}

class BloboraVehicleModel extends HTMLElement {
  constructor() {
    super();
    this.files = new Map();
    this.urls = new Map();
    this.pack = null;
    this.frame = 0;
    this.view = 'side';
    this.open = Object.fromEntries(DOORS.map(door => [door.id, null]));
    this.simulated = false;
    this.changedDoor = null;
    this.drag = null;
    this.widgetMoveMode = false;
    this.animationTimer = 0;
    this.cockpitTimer = 0;
    this.renderQueued = false;
    // Orientation dynamique (CLD-21).
    this.motion = 'unknown';
    this.speedKph = null;
    this.pinned = false;
    this.stopTimer = 0;
    this.returnTimer = 0;
    this.turnTimer = 0;
    this.tapTimer = 0;
    this.tap = null;
    this.frameBeforeDoors = null;
    // Vue de conduite côte à côte (CLD-22).
    this.insetContent = null;
    this.wide = false;
    this.docked = false;
    this.autoHold = false;
    this.bounds = null;
    this.dockGeometry = null;
    this.measureToken = 0;
    this.resizeObserver = null;
  }

  connectedCallback() {
    // Contenu fourni par la page hôte pour la zone intérieure (CLD-22), conservé entre deux connexions.
    this.insetContent = this.insetContent || this.querySelector('[data-vm-inset]');
    this.innerHTML = `<section class="vm-shell" aria-label="Modélisation véhicule" data-view="side">
      <div class="vm-heading"><p class="vm-name">Aucun pack chargé</p><span class="vm-state">Sans données</span></div>
      <p class="vm-attribution" hidden></p>
      <div class="vm-stage" tabindex="0" role="application" aria-label="Modèle véhicule. Faites glisser pour tourner, touchez pour figer l’orientation.">
        <img class="vm-image" alt="Modèle du véhicule" draggable="false">
        <div class="vm-top" aria-label="Vue de dessus"><img class="vm-top-base" alt=""><div class="vm-top-layers"></div></div>
        <div class="vm-cockpit"></div>
        <div class="vm-inset" aria-hidden="true" inert></div>
        <span class="vm-pin" hidden>${LOCK_ICON}<span>Figée</span></span>
      </div>
      <div class="vm-controls"><button type="button" data-action="rotate-left" aria-label="Tourner à gauche">↶</button><button type="button" data-action="side" aria-label="Vue Extérieur">Vue Extérieur</button><button type="button" data-action="top" aria-label="Vue de dessus" hidden>Vue dessus</button><button type="button" data-action="cockpit" aria-label="Vue cockpit" hidden>Intérieur</button><button type="button" data-action="rotate-right" aria-label="Tourner à droite">↷</button><button type="button" data-action="pin" aria-pressed="false">${LOCK_ICON} Figer</button></div>
      <div class="vm-hint">Faites glisser le modèle pour le faire tourner. Touchez-le pour figer ou libérer son orientation.</div><p class="vm-live" aria-live="polite"></p><div class="vm-doors" aria-label="État des ouvrants"></div>
    </section>`;
    this.shell = this.querySelector('.vm-shell');
    this.stage = this.querySelector('.vm-stage');
    this.image = this.querySelector('.vm-image');
    this.topBase = this.querySelector('.vm-top-base');
    this.topLayers = this.querySelector('.vm-top-layers');
    this.cockpit = this.querySelector('.vm-cockpit');
    this.stateLabel = this.querySelector('.vm-state');
    this.nameLabel = this.querySelector('.vm-name');
    this.attributionLabel = this.querySelector('.vm-attribution');
    this.chips = this.querySelector('.vm-doors');
    this.pinBadge = this.querySelector('.vm-pin');
    this.live = this.querySelector('.vm-live');
    this.inset = this.querySelector('.vm-inset');
    this.docked = false;
    if (this.insetContent) this.inset.append(this.insetContent);
    this.image.addEventListener('load', () => this.updateLayout());
    this.resizeObserver?.disconnect();
    if (typeof ResizeObserver === 'function') {
      this.resizeObserver = new ResizeObserver(() => this.updateLayout());
      this.resizeObserver.observe(this.stage);
    }
    this.stage.addEventListener('pointerdown', event => {
      if (!this.canInteract()) return;
      // Deuxième appui rapproché : c'est un double-tap, géré par le Launcher.
      const secondTap = Boolean(this.tapTimer);
      this.cancelPendingTap();
      this.stopTurn();
      this.drag = {x:event.clientX, y:event.clientY, frame:this.frame, id:event.pointerId, moved:false, secondTap};
      this.stage.setPointerCapture(event.pointerId);
    });
    this.stage.addEventListener('pointermove', event => {
      if (!this.drag || this.drag.id !== event.pointerId || !this.pack) return;
      if (Math.hypot(event.clientX - this.drag.x, event.clientY - this.drag.y) > TAP_TOLERANCE_PX) this.drag.moved = true;
      const step = Math.round((this.drag.x - event.clientX) / 9);
      if (step === 0) return;
      this.drag.moved = true;
      this.holdAutomatic();
      this.frame = (this.drag.frame + step + this.pack.config.frames * 8) % this.pack.config.frames;
      this.queueRender();
    });
    this.stage.addEventListener('pointerup', event => {
      const drag = this.drag;
      this.drag = null;
      if (!drag || drag.id !== event.pointerId) return;
      if (drag.moved) { this.manualRotationDone(); return; }
      if (!drag.secondTap) this.tapTimer = setTimeout(() => { this.tapTimer = 0; this.togglePinned(); }, TAP_DELAY_MS);
    });
    this.stage.addEventListener('pointercancel', () => {
      if (this.drag?.moved) this.manualRotationDone();
      this.drag = null;
    });
    this.stage.addEventListener('dblclick', () => this.cancelPendingTap());
    this.stage.addEventListener('keydown', event => {
      if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { event.preventDefault(); this.rotate(event.key === 'ArrowLeft' ? -1 : 1); }
      else if ((event.key === 'Enter' || event.key === ' ') && event.target === this.stage && this.canInteract()) { event.preventDefault(); this.togglePinned(); }
    });
    this.querySelectorAll('[data-action]').forEach(button => button.addEventListener('click', () => {
      const action = button.dataset.action;
      if (action === 'rotate-left') this.rotate(-1);
      else if (action === 'rotate-right') this.rotate(1);
      else if (action === 'pin') this.togglePinned();
      else if (action === 'side') this.setView('side');
      else if (action === 'top') this.setView(this.view === 'top' ? 'side' : 'top');
      else if (action === 'cockpit') this.setView(this.view === 'cockpit' ? 'side' : 'cockpit');
    }));
    this.relabel();
  }

  disconnectedCallback() {
    this.resizeObserver?.disconnect();
    this.resizeObserver = null;
  }

  async loadPack(blob) {
    const incoming = await readZip(blob);
    let raw;
    try { raw = JSON.parse(textDecoder.decode(incoming.get('pack.json'))); }
    catch { throw new Error('Le pack ne contient pas de pack.json valide.'); }
    if (raw?.format !== 1 || typeof raw.id !== 'string' || typeof raw.name !== 'string' || !raw.config || typeof raw.config !== 'object') {
      throw new Error('Version de manifeste inconnue ou champs obligatoires absents. Seul le format 1 est accepté.');
    }
    const c = raw.config;
    const frames = Number(c.frames), doorSteps = Number(c.doorSteps || 6);
    if (!Number.isInteger(frames) || frames < 1 || frames > 96 || !Number.isInteger(doorSteps) || doorSteps < 1 || doorSteps > 24) throw new Error('Nombre de vues ou étapes d’ouvrants invalide.');
    if (!incoming.has('img/car/hero_00.webp')) throw new Error('Le pack ne contient pas img/car/hero_00.webp.');
    const doorViews = {};
    for (const door of DOORS) {
      const value = Number(c.doorViews?.[door.id]);
      if (Number.isInteger(value) && value >= 0 && value < frames) doorViews[door.id] = value;
    }
    const viewIndex = value => {
      if (value == null || value === '') return null;
      const number = Number(value);
      return Number.isInteger(number) ? ((number % frames) + frames) % frames : null;
    };
    const homeView = viewIndex(c.homeView) ?? 0;
    // Par défaut, homeView est un trois-quarts avant : le profil est un sixième de tour plus loin,
    // l'arrière un quart de tour après le profil (images 16 et 28 sur 48 pour un accueil en 8).
    const sideView = viewIndex(c.sideView) ?? (homeView + Math.round(frames / 6)) % frames;
    const rearView = viewIndex(c.rearView) ?? (sideView + Math.round(frames / 4)) % frames;
    this.stopCockpitTransition();
    this.cockpit.replaceChildren();
    this.cockpit.dataset.ready = '';
    this.revokeUrls();
    this.files = incoming;
    this.pack = {id:raw.id, name:raw.name, version:String(raw.version ?? ''), format:raw.format, attribution:raw.attribution || null,
      config:{...c, frames, doorSteps, homeView, sideView, rearView, doorViews}, technical:readTechnicalSections(incoming)};
    this.stopTurn();
    clearTimeout(this.returnTimer);
    this.returnTimer = 0;
    this.frameBeforeDoors = null;
    this.autoHold = false;
    this.bounds = null;
    this.dockGeometry = null;
    this.frame = this.motion === 'moving' ? rearView : this.motion === 'stopped' ? sideView : homeView;
    this.view = 'side';
    this.querySelector('[data-action="top"]').hidden = !this.supportsView('top');
    this.querySelector('[data-action="cockpit"]').hidden = !this.supportsView('cockpit');
    this.nameLabel.textContent = c.car?.name || raw.name;
    const attribution = raw.attribution;
    const credit = [attribution?.creator, attribution?.license].filter(value => typeof value === 'string').join(' · ');
    this.attributionLabel.textContent = credit;
    this.attributionLabel.hidden = !credit;
    this.setAttribute('aria-label', raw.name);
    this.updateChips();
    this.updatePinIndicator();
    this.updateDock();
    this.render();
    this.measureBounds();
    return this.pack;
  }

  get packInfo() { return this.pack; }

  supportsView(view) {
    if (!this.pack) return false;
    if (view === 'side') return true;
    if (view === 'top') return Boolean(this.pack.config.topView && (this.files.has('img/top/closed.webp') || this.files.has('img/toph/closed.webp')));
    if (view === 'cockpit') return Boolean(this.pack.config.cockpit && ['img/cockpit/dash.webp','img/cockpit/start.webp','img/cockpit/intro.mp4'].some(path => this.files.has(path)));
    return false;
  }

  relabel() {
    if (!this.shell) return;
    const text = (selector, fr) => { const node = this.querySelector(selector); if (node) node.textContent = vmText(fr); };
    const attr = (selector, name, fr) => { const node = this.querySelector(selector); if (node) node.setAttribute(name, vmText(fr)); };
    if (!this.pack) { text('.vm-name', 'Aucun pack chargé'); text('.vm-state', 'Sans données'); }
    attr('.vm-shell', 'aria-label', 'Modélisation véhicule');
    attr('.vm-image', 'alt', 'Modèle du véhicule');
    attr('.vm-top', 'aria-label', 'Vue de dessus');
    attr('.vm-doors', 'aria-label', 'État des ouvrants');
    text('.vm-pin span', 'Figée');
    [['rotate-left','Tourner à gauche'], ['side','Vue Extérieur'], ['top','Vue de dessus'], ['cockpit','Vue cockpit'], ['rotate-right','Tourner à droite']].forEach(([action, fr]) => attr(`[data-action="${action}"]`, 'aria-label', fr));
    text('[data-action="side"]', 'Vue Extérieur'); text('[data-action="top"]', 'Vue dessus'); text('[data-action="cockpit"]', 'Intérieur');
    text('.vm-hint', this.files.has(`img/car/flow_${String(this.frame).padStart(2,'0')}.png`) ? 'Rotation par vues. Les images flow sont présentes; leur interpolation n’est pas définie par le format public.' : 'Faites glisser le modèle pour le faire tourner. Touchez-le pour figer ou libérer son orientation.');
    this.setWidgetMoveMode(this.widgetMoveMode);
    this.updatePinIndicator();
    if (this.live?.textContent) this.live.textContent = vmText(this.pinned ? "Orientation figée." : "Orientation automatique.");
    if (this.pack) this.updateChips();
  }

  setWidgetMoveMode(enabled) {
    this.widgetMoveMode = Boolean(enabled);
    if (this.widgetMoveMode) { this.drag = null; this.cancelPendingTap(); }
    if (this.stage) {
      this.stage.setAttribute('aria-label', this.widgetMoveMode
        ? vmText("Mode déplacement du widget. Faites glisser la tuile vers une zone ou la corbeille.")
        : vmText("Modèle véhicule. Faites glisser pour tourner, touchez pour figer l’orientation."));
      this.stage.style.cursor = this.widgetMoveMode ? 'grab' : '';
    }
  }

  setVehicleState(observations, options = {}) {
    const next = Object.fromEntries(DOORS.map(door => [door.id, stateValue(observations, door.signal)]));
    const changed = DOORS.find(door => this.open[door.id] !== next[door.id]);
    if (!changed) {
      this.simulated = Boolean(options.simulated);
      return;
    }
    this.changedDoor = changed.id;
    const wasOpen = Object.values(this.open).includes(true);
    const nowOpen = Object.values(next).includes(true);
    if (!wasOpen && nowOpen) {
      // Les ouvrants priment : on mémorise l'angle pour le retrouver à la fermeture.
      this.stopTurn();
      this.cancelPendingTap();
      clearTimeout(this.returnTimer);
      this.returnTimer = 0;
      this.frameBeforeDoors = this.frame;
    }
    this.open = next;
    if (wasOpen && !nowOpen) {
      if (this.frameBeforeDoors != null) this.frame = this.frameBeforeDoors;
      this.frameBeforeDoors = null;
      this.simulated = Boolean(options.simulated);
      this.updateChips();
      this.queueRender();
      this.applyAutomaticOrientation();
      this.updateDock();
      return;
    }
    this.simulated = Boolean(options.simulated);
    this.updateChips();
    this.queueRender();
    this.updateDock();
  }

  rotate(direction) {
    if (!this.canInteract()) return;
    this.stopTurn();
    this.holdAutomatic();
    this.frame = (this.frame + direction + this.pack.config.frames) % this.pack.config.frames;
    this.queueRender();
    this.manualRotationDone();
  }

  // --- Orientation dynamique (CLD-21) -------------------------------------

  get isPinned() { return this.pinned; }
  get motionState() { return this.motion; }
  get isDocked() { return this.docked; }

  canInteract() {
    return Boolean(this.pack) && !this.widgetMoveMode && this.view === 'side' && !Object.values(this.open).includes(true);
  }

  doorsOpen() { return Object.values(this.open).includes(true); }

  /** Reçoit la vitesse synthétique en km/h ; null si elle est inconnue. */
  setSpeed(kph) {
    const speed = Number.isFinite(kph) ? Math.max(0, kph) : null;
    this.speedKph = speed;
    if (speed == null) {
      // Vitesse inconnue : plus d'orientation automatique, ni retour ni rotation en attente.
      clearTimeout(this.stopTimer);
      this.stopTimer = 0;
      clearTimeout(this.returnTimer);
      this.returnTimer = 0;
      this.stopTurn();
      if (this.motion !== 'unknown') {
        this.motion = 'unknown';
        this.dispatchEvent(new CustomEvent('motionchange', {detail:{motion:'unknown'}}));
      }
      this.updateDock();
      return;
    }
    if (this.motion !== 'moving' && speed > MOVING_FROM_KPH) {
      clearTimeout(this.stopTimer);
      this.stopTimer = 0;
      this.setMotion('moving');
    } else if (this.motion === 'unknown') {
      this.setMotion('stopped');
    } else if (this.motion === 'moving' && speed < STOPPED_BELOW_KPH) {
      if (!this.stopTimer) this.stopTimer = setTimeout(() => { this.stopTimer = 0; this.setMotion('stopped'); }, STOP_CONFIRM_MS);
    } else if (this.motion === 'moving' && this.stopTimer) {
      clearTimeout(this.stopTimer);
      this.stopTimer = 0;
    }
  }

  setMotion(motion) {
    if (this.motion === motion) return;
    this.motion = motion;
    if (motion !== 'moving') { clearTimeout(this.returnTimer); this.returnTimer = 0; }
    this.applyAutomaticOrientation();
    this.updateDock();
    this.dispatchEvent(new CustomEvent('motionchange', {detail:{motion}}));
  }

  automaticTarget() {
    if (!this.pack || this.pinned) return null;
    if (this.motion === 'moving') return this.pack.config.rearView;
    if (this.motion === 'stopped') return this.pack.config.sideView;
    return null;
  }

  applyAutomaticOrientation() {
    const target = this.automaticTarget();
    if (target == null || this.drag) return;
    // La vue automatique reprend la main : la voiture peut de nouveau se ranger à gauche.
    this.autoHold = false;
    if (this.doorsOpen()) { this.frameBeforeDoors = target; this.updateDock(); return; }
    this.turnTo(target);
    this.updateDock();
  }

  /** Rotation à la main : la voiture revient au centre jusqu'au retour automatique. */
  holdAutomatic() {
    if (this.autoHold) return;
    this.autoHold = true;
    this.updateDock();
  }

  manualRotationDone() {
    clearTimeout(this.returnTimer);
    this.returnTimer = 0;
    if (this.pinned || this.motion !== 'moving') return;
    this.returnTimer = setTimeout(() => {
      this.returnTimer = 0;
      if (this.motion === 'moving' && !this.pinned && !this.drag) this.applyAutomaticOrientation();
    }, RETURN_TO_REAR_MS);
  }

  togglePinned(force) {
    if (!this.pack) return;
    this.setPinned(typeof force === 'boolean' ? force : !this.pinned);
  }

  setPinned(pinned) {
    pinned = Boolean(pinned);
    if (this.pinned === pinned) return;
    this.pinned = pinned;
    clearTimeout(this.returnTimer);
    this.returnTimer = 0;
    if (pinned) this.stopTurn();
    this.updatePinIndicator();
    if (this.live) this.live.textContent = pinned ? vmText("Orientation figée.") : vmText("Orientation automatique.");
    if (!pinned) this.applyAutomaticOrientation();
    this.updateDock();
    this.dispatchEvent(new CustomEvent('pinchange', {detail:{pinned}}));
  }

  updatePinIndicator() {
    if (this.pinBadge) this.pinBadge.hidden = !this.pinned;
    this.shell?.toggleAttribute('data-pinned', this.pinned);
    const button = this.querySelector('[data-action="pin"]');
    if (button) {
      button.setAttribute('aria-pressed', String(this.pinned));
      button.lastChild.textContent = this.pinned ? vmText(" Libérer") : vmText(" Figer");
    }
  }

  cancelPendingTap() {
    clearTimeout(this.tapTimer);
    this.tapTimer = 0;
  }

  stopTurn() {
    clearTimeout(this.turnTimer);
    this.turnTimer = 0;
  }

  /** Tourne vers une vue par le plus court chemin, image par image. */
  turnTo(target) {
    if (!this.pack) return;
    const frames = this.pack.config.frames;
    this.stopTurn();
    let delta = ((target - this.frame) % frames + frames) % frames;
    if (delta > frames / 2) delta -= frames;
    if (delta === 0) return;
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (reduced || this.view !== 'side') {
      this.frame = target;
      if (this.view === 'side') this.queueRender();
      return;
    }
    const direction = Math.sign(delta);
    let remaining = Math.abs(delta);
    const interval = Math.min(TURN_STEP_MAX_MS, TURN_TOTAL_MS / remaining);
    const tick = () => {
      if (!this.pack || this.drag || this.doorsOpen() || this.view !== 'side') { this.turnTimer = 0; return; }
      this.frame = (this.frame + direction + frames) % frames;
      this.queueRender();
      remaining--;
      this.turnTimer = remaining > 0 ? setTimeout(tick, interval) : 0;
    };
    tick();
  }

  setView(view) {
    if (!['side','top','cockpit'].includes(view) || !this.supportsView(view)) return;
    const changed = this.view !== view;
    if (changed && this.view === 'cockpit') this.stopCockpitTransition();
    if (changed && view === 'cockpit') this.cockpit.dataset.ready = '';
    this.view = view;
    this.shell.dataset.view = view;
    if (view !== 'side') { this.stopTurn(); this.cancelPendingTap(); }
    this.updateControls();
    // Une sélection répétée sert aussi à resynchroniser les widgets du Launcher.
    // Ne pas reconstruire la vidéo cockpit tant qu'on reste déjà dans cette vue.
    if (changed || view !== 'cockpit') this.render();
    if (changed && view === 'side') this.applyAutomaticOrientation();
    this.updateLayout();
    this.dispatchEvent(new CustomEvent('viewchange', {detail:{view}}));
  }

  // --- Cadrage et vue de conduite côte à côte (CLD-22) ---------------------

  /**
   * Mesure la silhouette de chaque vue (image réduite) : l'union sert au cadrage,
   * la vue arrière au rangement à gauche. Les lignes et colonnes de moins de
   * MEASURE_MIN_PIXELS pixels (antenne) sont ignorées.
   */
  async measureBounds() {
    const token = ++this.measureToken;
    const pack = this.pack;
    if (!pack || typeof createImageBitmap !== 'function') return;
    const frames = pack.config.frames;
    let union = null, rear = null, natural = null;
    let canvas = null, context = null;
    for (let index = 0; index < frames; index++) {
      const path = `img/car/hero_${String(index).padStart(2,'0')}.webp`;
      if (!this.files.has(path)) continue;
      let bitmap;
      try { bitmap = await createImageBitmap(new Blob([this.files.get(path)], {type:'image/webp'})); }
      catch { continue; }
      if (token !== this.measureToken) { bitmap.close?.(); return; }
      natural = natural || {width:bitmap.width, height:bitmap.height};
      const width = Math.min(MEASURE_WIDTH, bitmap.width);
      const height = Math.max(1, Math.round(bitmap.height * width / bitmap.width));
      if (!canvas) {
        canvas = document.createElement('canvas');
        canvas.width = width; canvas.height = height;
        context = canvas.getContext('2d', {willReadFrequently:true});
      }
      context.clearRect(0, 0, width, height);
      context.drawImage(bitmap, 0, 0, width, height);
      bitmap.close?.();
      const box = silhouette(context.getImageData(0, 0, width, height));
      if (!box) continue;
      union = union ? {left:Math.min(union.left, box.left), top:Math.min(union.top, box.top), right:Math.max(union.right, box.right), bottom:Math.max(union.bottom, box.bottom)} : box;
      if (index === pack.config.rearView) rear = box;
    }
    if (token !== this.measureToken || !union || !natural) return;
    this.bounds = {natural, union, rear};
    this.updateLayout();
  }

  /** Recalcule le cadrage (dézoom si une vue déborderait) et la géométrie de rangement. */
  updateLayout() {
    if (!this.stage || !this.image) return;
    const width = this.stage.clientWidth, height = this.stage.clientHeight;
    this.wide = height > 0 && width >= DOCK_MIN_RATIO * height;
    this.dockGeometry = null;
    const bounds = this.bounds;
    if (!bounds || !width || !height) { this.shell.style.removeProperty('--vm-fit'); this.updateDock(); return; }
    // Boîte de l'image hors transformation, puis contenu en object-fit: contain.
    const boxWidth = this.image.offsetWidth, boxHeight = this.image.offsetHeight;
    if (!boxWidth || !boxHeight) { this.updateDock(); return; }
    const scale = Math.min(boxWidth / bounds.natural.width, boxHeight / bounds.natural.height);
    const contentWidth = bounds.natural.width * scale, contentHeight = bounds.natural.height * scale;
    const contentLeft = this.image.offsetLeft + (boxWidth - contentWidth) / 2;
    const contentTop = this.image.offsetTop + (boxHeight - contentHeight) / 2;
    const centerX = this.image.offsetLeft + boxWidth / 2, centerY = this.image.offsetTop + boxHeight / 2;
    const toStage = box => ({left:contentLeft + box.left * contentWidth, right:contentLeft + box.right * contentWidth,
      top:contentTop + box.top * contentHeight, bottom:contentTop + box.bottom * contentHeight});
    const margin = Math.max(4, height * EDGE_MARGIN_RATIO);
    // Facteur ≤ 1 qui garde toute vue (union des silhouettes) dans le widget, autour du centre de l'image.
    const car = toStage(bounds.union);
    let fit = 1;
    const limit = (edge, center, bound) => { if ((edge - center) * (bound - center) > 0 && Math.abs(edge - center) > Math.abs(bound - center)) fit = Math.min(fit, Math.abs(bound - center) / Math.abs(edge - center)); };
    limit(car.left, centerX, margin);
    limit(car.right, centerX, width - margin);
    limit(car.top, centerY, margin);
    limit(car.bottom, centerY, height - margin);
    fit = Math.max(0.5, fit);
    this.shell.style.setProperty('--vm-fit', fit.toFixed(4));
    if (this.wide && bounds.rear) {
      const rear = toStage(bounds.rear);
      const left = centerX + (rear.left - centerX) * fit;
      const right = centerX + (rear.right - centerX) * fit;
      const shift = margin - left;
      const insetLeft = right + shift + height * INSET_GAP_RATIO;
      const insetWidth = width - insetLeft - margin;
      if (shift < 0 && insetWidth >= DOCK_MIN_INSET_PX) {
        this.dockGeometry = {shift, insetLeft, insetWidth};
        this.shell.style.setProperty('--vm-dock-shift', `${shift.toFixed(1)}px`);
        this.shell.style.setProperty('--vm-inset-left', `${insetLeft.toFixed(1)}px`);
        this.shell.style.setProperty('--vm-inset-width', `${insetWidth.toFixed(1)}px`);
      }
    }
    this.updateDock();
  }

  canDock() {
    return Boolean(this.pack && this.insetContent && this.wide && this.dockGeometry) && this.view === 'side'
      && this.motion === 'moving' && !this.pinned && !this.autoHold && !this.doorsOpen();
  }

  /** Range la voiture à gauche et affiche la zone intérieure, ou la recentre. */
  updateDock() {
    if (!this.shell || !this.inset) return;
    const docked = this.canDock();
    if (docked === this.docked) return;
    this.docked = docked;
    this.shell.toggleAttribute('data-docked', docked);
    this.inset.setAttribute('aria-hidden', String(!docked));
    this.inset.inert = !docked;
    this.dispatchEvent(new CustomEvent('dockchange', {detail:{docked}}));
  }

  updateChips() {
    if (!this.chips) return;
    this.chips.replaceChildren(...DOORS.map(door => {
      const chip = document.createElement('span');
      chip.className = 'vm-chip';
      chip.dataset.open = String(this.open[door.id] === true);
      chip.textContent = `${vmText(door.label)} · ${this.open[door.id] == null ? vmText("inconnu") : this.open[door.id] ? vmText("ouvert") : vmText("fermé")}`;
      return chip;
    }));
    this.stateLabel.textContent = this.simulated ? vmText("Simulation locale") : this.open[Object.keys(this.open).find(key => this.open[key] === true)] === true ? vmText("Ouvrant ouvert") : Object.values(this.open).every(value => value === false) ? vmText("Tous fermés") : vmText("État partiel");
    this.updateControls();
  }

  updateControls() {
    if (!this.shell) return;
    const locked = this.view !== 'side' || Object.values(this.open).includes(true);
    this.querySelectorAll('[data-action="rotate-left"], [data-action="rotate-right"], [data-action="pin"]').forEach(button => { button.disabled = locked; });
    this.querySelectorAll('[data-action="side"], [data-action="top"], [data-action="cockpit"]').forEach(button => {
      button.disabled = false;
      button.setAttribute('aria-pressed', String(button.dataset.action === this.view || (button.dataset.action === 'side' && this.view === 'side')));
    });
    this.stage.title = locked ? 'Choisissez Vue Extérieur pour retrouver la rotation.' : 'Faites glisser pour tourner le modèle.';
  }

  queueRender() {
    if (this.renderQueued) return;
    this.renderQueued = true;
    requestAnimationFrame(() => { this.renderQueued = false; this.render(); });
  }

  async render() {
    if (!this.pack || !this.image) return;
    clearTimeout(this.animationTimer);
    this.shell.dataset.view = this.view;
    if (this.view === 'top') return this.renderTop();
    if (this.view === 'cockpit') {
      if (this.cockpit.dataset.ready !== 'true') return this.renderCockpit();
      return;
    }
    const cfg = this.pack.config;
    const opened = DOORS.filter(door => this.open[door.id] === true).map(door => door.id);
    let file = null;
    let chosenFrame = this.frame;
    if (opened.length === 1) {
      const id = opened[0];
      const target = cfg.doorViews[id];
      if (target != null) chosenFrame = target;
      const step = cfg.doorSteps;
      file = packPath(this.files, [`img/car/door_${id}_${step}.webp`]);
      if (file && step > 1) this.animateDoor(id, step);
    } else if (opened.length > 1) {
      if (cfg.comboAnim && this.changedDoor && this.animateCombination(this.changedDoor, opened)) return;
      file = this.combinationImage(opened);
    }
    if (!file) file = `img/car/hero_${String(chosenFrame).padStart(2,'0')}.webp`;
    if (!this.files.has(file)) file = 'img/car/hero_00.webp';
    await this.setImage(file);
    this.querySelector('.vm-hint').textContent = this.files.has(`img/car/flow_${String(this.frame).padStart(2,'0')}.png`)
      ? vmText("Rotation par vues. Les images flow sont présentes; leur interpolation n’est pas définie par le format public.")
      : vmText("Faites glisser le modèle pour le faire tourner. Touchez-le pour figer ou libérer son orientation.");
  }

  combinationImage(opened) {
    const config = this.pack.config;
    const left = opened.filter(id => id === 'fl' || id === 'rl').join('');
    const right = opened.filter(id => id === 'fr' || id === 'rr').join('');
    const trunk = opened.includes('trunk');
    const hood = opened.includes('hood');
    if (config.hiView && left && right) {
      const hi = packPath(this.files, [`img/car/door_hi_${left}_${right}${trunk ? '_t' : ''}.webp`]);
      if (hi) return hi;
    }
    if (left && !right && !trunk && !hood) {
      const side = packPath(this.files, [`img/car/door_${left}_${config.doorSteps}.webp`]);
      if (side) return side;
    }
    if (right && !left && !trunk && !hood) {
      const side = packPath(this.files, [`img/car/door_${right}_${config.doorSteps}.webp`]);
      if (side) return side;
    }
    const doors = opened.filter(id => id !== 'trunk' && id !== 'hood').join('');
    if (trunk && doors) {
      const withTrunk = packPath(this.files, [`img/car/door_${doors}_trunk.webp`, `img/car/door_${doors}trunk.webp`]);
      if (withTrunk) return withTrunk;
    }
    return null;
  }

  animateDoor(id, finalStep) {
    let step = 1;
    const tick = async () => {
      if (!this.pack || this.open[id] !== true || this.view !== 'side') return;
      const path = `img/car/door_${id}_${step}.webp`;
      if (this.files.has(path)) await this.setImage(path);
      if (step < finalStep) { step++; this.animationTimer = setTimeout(tick, 45); }
    };
    tick();
  }

  async renderTop() {
    const landscape = this.files.has('img/toph/closed.webp');
    const dir = landscape ? 'img/toph' : 'img/top';
    const path = `${dir}/closed.webp`;
    if (!this.files.has(path)) return;
    await this.setImage(path, this.topBase);
    const opened = DOORS.filter(door => this.open[door.id] === true && this.files.has(`${dir}/${door.id}.webp`));
    this.topBase.parentElement.dataset.layout = landscape ? 'landscape' : 'portrait';
    this.topLayers.replaceChildren(...opened.map(door => {
      const asset = `${dir}/${door.id}.webp`;
      if (!this.files.has(asset)) return null;
      const img = document.createElement('img');
      img.alt = `${vmText(door.label)} ${vmText("ouvert")}`;
      img.src = this.urlFor(asset);
      return img;
    }).filter(Boolean));
  }

  animateCombination(moving, opened) {
    const otherOpen = opened.filter(id => id !== moving).sort().join('');
    const suffix = DOORS.filter(door => opened.includes(door.id) && door.id !== moving).map(door => door.id).sort().join('');
    const steps = [1,2,3,4,5];
    const opening = opened.includes(moving);
    if (!opening) steps.reverse();
    const paths = steps.map(step => `img/car/door_m${moving}_s${otherOpen || suffix}_${step}.webp`);
    if (!paths.every(path => this.files.has(path))) return false;
    let index = 0;
    const tick = async () => {
      if (this.view !== 'side' || !this.pack) return;
      await this.setImage(paths[index]);
      index++;
      if (index < paths.length) this.animationTimer = setTimeout(tick, 50);
    };
    tick();
    return true;
  }

  async renderCockpit() {
    const video = this.files.has('img/cockpit/intro.mp4') ? document.createElement('video') : null;
    const imagePath = this.files.has('img/cockpit/dash.webp') ? 'img/cockpit/dash.webp' : this.files.has('img/cockpit/start.webp') ? 'img/cockpit/start.webp' : null;
    const dash = imagePath ? document.createElement('img') : null;
    this.cockpit.replaceChildren();
    this.cockpit.dataset.ready = 'true';
    if (dash) { dash.className = 'vm-cockpit-image'; dash.src = this.urlFor(imagePath); dash.alt = vmText("Vue intérieure du poste de conduite"); this.cockpit.append(dash); }
    if (video) {
      video.className = 'vm-cockpit-video';
      video.src = this.urlFor('img/cockpit/intro.mp4');
      video.playsInline = true;
      video.muted = true;
      video.autoplay = true;
      video.preload = 'auto';
      video.controls = false;
      video.setAttribute('aria-label', vmText("Transition vers la vue intérieure"));
      this.cockpit.append(video);
      const finish = () => {
        if (this.view !== 'cockpit' || this.cockpit.querySelector('.vm-cockpit-video') !== video) return;
        clearTimeout(this.cockpitTimer);
        this.cockpitTimer = 0;
        if (dash) video.classList.add('is-finished');
      };
      video.onended = finish;
      video.onerror = finish;
      if (dash && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        this.cockpitTimer = setTimeout(finish, 5000);
        try { video.currentTime = 0; } catch {}
        const playback = video.play();
        if (playback?.catch) playback.catch(finish);
      } else if (dash) finish();
    }
    if (!video && !dash) this.cockpit.textContent = vmText("Ce pack ne contient pas de vue cockpit.");
  }

  stopCockpitTransition() {
    clearTimeout(this.cockpitTimer);
    this.cockpitTimer = 0;
    const video = this.cockpit?.querySelector('.vm-cockpit-video');
    if (video) { video.onended = null; video.onerror = null; video.pause(); }
    if (this.cockpit) this.cockpit.dataset.ready = '';
  }

  async setImage(path, target = this.image) {
    if (!this.files.has(path)) return;
    target.src = this.urlFor(path);
  }

  urlFor(path) {
    if (!this.urls.has(path)) {
      const type = path.endsWith('.webp') ? 'image/webp' : path.endsWith('.png') ? 'image/png' : path.endsWith('.mp4') ? 'video/mp4' : 'application/octet-stream';
      this.urls.set(path, URL.createObjectURL(new Blob([this.files.get(path)], {type})));
    }
    return this.urls.get(path);
  }

  revokeUrls() { for (const url of this.urls.values()) URL.revokeObjectURL(url); this.urls.clear(); }
}

if (!customElements.get('blobora-vehicle-model')) customElements.define('blobora-vehicle-model', BloboraVehicleModel);
