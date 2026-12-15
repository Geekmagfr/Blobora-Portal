(() => {
  'use strict';

  const assetRoot = new URL('../oel-clips/', document.currentScript.src);
  const clipManifest = new URL('pioneer-oel-clips.json', document.currentScript.src);
  // Portal (CLD-20) : les clips ne sont pas distribués ; une source locale (pioneer-oel-local.js) les fournit.
  const localSource = () => window.BloboraPioneerOelSource || null;
  const limits = {tar: 16 * 1024 * 1024, bmp: 8 * 1024 * 1024, frames: 300, dimension: 512};
  const categories = [
    ['all', 'Toutes', 'All'], ['movies', 'Films', 'Movies'], ['backgrounds', 'Arrière-plans', 'Backgrounds'],
    ['stills', 'Images fixes', 'Stills'], ['meters', 'Vu-mètres', 'Level meters'], ['color', 'En couleur', 'Full color']
  ];
  const players = new Map();
  const playbackByWidget = new Map();
  let catalogPromise, activePlayer = null, activeCategory = 'all', galleryDialog = null;

  const isEnglish = () => document.documentElement.lang === 'en';
  const categoryOf = name => /^movie/i.test(name) ? 'movies' : /^(meter_level|alt_meter_li)/i.test(name) ? 'meters' : /^color_/i.test(name) ? 'color' : /^(still_|alt_still_)/i.test(name) ? 'stills' : 'backgrounds';
  const titleOf = name => name.replace(/\.lkd$/i, '').replace(/^(alt_|color_)/i, '').replace(/^movie/i, 'Movie ').replaceAll('_', ' ').replace(/\s+/g, ' ').trim();
  const categoryTitle = key => { const item = categories.find(([id]) => id === key); return item ? item[isEnglish() ? 2 : 1] : key; };

  async function loadCatalog() {
    if (!catalogPromise) catalogPromise = (localSource() ? localSource().list() : fetch(clipManifest, {cache: 'force-cache'}).then(response => {
      if (!response.ok) throw new Error(`Catalogue indisponible (${response.status})`);
      return response.json();
    })).then(async names => {
      if (Array.isArray(names) && !names.length && localSource()) throw Object.assign(new Error('Aucun clip importé'), {code: 'NO_CLIPS'});
      if (!Array.isArray(names) || !names.length || names.length > 100) throw new Error('Catalogue Pioneer invalide');
      const clips = names.filter(name => typeof name === 'string' && /^[a-zA-Z0-9_.-]+\.lkd$/.test(name)).sort();
      if (!clips.length) throw Object.assign(new Error('Aucun clip Pioneer disponible'), {code: 'NO_CLIPS'});
      return clips;
    }).catch(error => { catalogPromise = null; throw error; });
    return catalogPromise;
  }
  const uint32 = (view, offset) => view.getUint32(offset, true);
  function readLimited(stream, limit) {
    return new Promise((resolve, reject) => {
      const reader = stream.getReader(), chunks = [];
      let total = 0;
      const next = () => reader.read().then(({value, done}) => {
        if (done) {
          const bytes = new Uint8Array(total);
          let offset = 0;
          for (const chunk of chunks) { bytes.set(chunk, offset); offset += chunk.byteLength; }
          resolve(bytes);
          return;
        }
        total += value.byteLength;
        if (total > limit) { reader.cancel(); reject(new Error('Données décompressées trop volumineuses')); return; }
        chunks.push(value); next();
      }).catch(reject);
      next();
    });
  }
  function octal(bytes, offset, length) {
    let value = 0, sawDigit = false;
    for (let i = offset; i < offset + length; i++) {
      const byte = bytes[i];
      if (byte === 0 || byte === 32) continue;
      if (byte < 48 || byte > 55) throw new Error('Taille TAR invalide');
      value = value * 8 + byte - 48; sawDigit = true;
    }
    return sawDigit ? value : 0;
  }
  function bmpFromTar(tar) {
    let offset = 0, bitmap = null;
    while (offset + 512 <= tar.length) {
      const header = tar.subarray(offset, offset + 512);
      if (header.every(byte => byte === 0)) break;
      const size = octal(header, 124, 12), type = header[156], contentOffset = offset + 512;
      if (size > limits.bmp) throw new Error('Image TAR trop volumineuse');
      if (contentOffset + size > tar.length) throw new Error('Entrée TAR tronquée');
      if (type === 0 || type === 48) {
        if (bitmap) throw new Error('Le TAR contient plusieurs images');
        bitmap = tar.slice(contentOffset, contentOffset + size);
      } else if (type !== 53) throw new Error('Type de fichier TAR non pris en charge');
      offset = contentOffset + Math.ceil(size / 512) * 512;
    }
    if (!bitmap) throw new Error('Aucune image BMP trouvée dans le TAR');
    return bitmap;
  }
  function decodeBmp(bytes, expectedFrames) {
    if (bytes.length < 54 || bytes[0] !== 66 || bytes[1] !== 77) throw new Error('En-tête BMP invalide');
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const pixelOffset = uint32(view, 10), dibSize = uint32(view, 14), width = view.getInt32(18, true), signedHeight = view.getInt32(22, true);
    if (dibSize < 40 || width < 1 || width > limits.dimension || signedHeight === 0) throw new Error('Dimensions BMP invalides');
    if (view.getUint16(26, true) !== 1 || view.getUint16(28, true) !== 24 || uint32(view, 30) !== 0) throw new Error('BMP 24 bits non compressé attendu');
    const height = Math.abs(signedHeight);
    if (height % expectedFrames !== 0) throw new Error('Nombre d’images incompatible avec le BMP');
    const frameHeight = height / expectedFrames, stride = Math.ceil(width * 3 / 4) * 4;
    if (frameHeight < 1 || frameHeight > limits.dimension || pixelOffset < 54 || pixelOffset + stride * height > bytes.length) throw new Error('Pixels BMP tronqués ou dimensions non prises en charge');
    const frames = [];
    for (let frame = 0; frame < expectedFrames; frame++) {
      const rgba = new Uint8ClampedArray(width * frameHeight * 4);
      for (let y = 0; y < frameHeight; y++) {
        const logicalY = frame * frameHeight + y, sourceY = signedHeight > 0 ? height - 1 - logicalY : logicalY;
        let source = pixelOffset + sourceY * stride, target = y * width * 4;
        for (let x = 0; x < width; x++) {
          rgba[target] = bytes[source + 2]; rgba[target + 1] = bytes[source + 1]; rgba[target + 2] = bytes[source]; rgba[target + 3] = 255;
          source += 3; target += 4;
        }
      }
      frames.push(new ImageData(rgba, width, frameHeight));
    }
    return {width, frameHeight, frames};
  }
  async function decodeLkd(buffer) {
    const bytes = new Uint8Array(buffer);
    if (bytes.length < 21 || bytes[0] !== 0x7a || bytes[1] !== 0x4c || bytes[2] !== 0x4b || bytes[3] !== 0x44) throw new Error('Signature .lkd invalide');
    const frameCount = uint32(new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength), 16);
    if (frameCount < 1 || frameCount > limits.frames) throw new Error('Nombre d’images .lkd invalide');
    if (typeof DecompressionStream !== 'function') throw new Error('Ce navigateur ne prend pas en charge la décompression gzip');
    const gzip = new Blob([bytes.subarray(20)]).stream().pipeThrough(new DecompressionStream('gzip'));
    return decodeBmp(bmpFromTar(await readLimited(gzip, limits.tar)), frameCount);
  }

  function renderGallery() {
    if (!galleryDialog || !activePlayer?.catalog) return;
    localSource()?.decorateGallery?.(galleryDialog, isEnglish());
    const english = isEnglish(), search = galleryDialog.querySelector('[data-pioneer-gallery-search]');
    galleryDialog.querySelector('#pioneer-oel-gallery-title').textContent = english ? 'Choose an animation' : 'Choisir une animation';
    galleryDialog.querySelector('[data-pioneer-gallery-hint]').textContent = english ? 'Choose a clip, or tap the animation briefly to advance to the next one.' : 'Choisis un clip, ou touche brièvement l’animation pour passer à la suivante.';
    galleryDialog.querySelector('[data-pioneer-gallery-close]').setAttribute('aria-label', english ? 'Close' : 'Fermer');
    galleryDialog.querySelector('[data-pioneer-gallery-categories]').setAttribute('aria-label', english ? 'Animation categories' : 'Catégories d’animation');
    search.placeholder = english ? 'Search by name…' : 'Rechercher par nom…';
    search.setAttribute('aria-label', english ? 'Search animations' : 'Rechercher une animation');
    const allClips = activePlayer.catalog, categoryRow = galleryDialog.querySelector('[data-pioneer-gallery-categories]');
    categoryRow.replaceChildren();
    for (const [key, french, englishName] of categories) {
      const members = key === 'all' ? allClips : allClips.filter(name => categoryOf(name) === key);
      const button = document.createElement('button');
      button.type = 'button'; button.className = 'pioneer-oel-category';
      button.setAttribute('aria-pressed', String(activeCategory === key));
      button.textContent = `${english ? englishName : french} · ${members.length}`;
      button.addEventListener('click', () => { activeCategory = key; renderGallery(); });
      categoryRow.append(button);
    }
    const playlist = activeCategory === 'all' ? allClips : allClips.filter(name => categoryOf(name) === activeCategory);
    const query = search.value.trim().toLocaleLowerCase();
    const visibleClips = playlist.filter(name => `${titleOf(name)} ${name}`.toLocaleLowerCase().includes(query));
    const results = galleryDialog.querySelector('[data-pioneer-gallery-results]'); results.replaceChildren();
    if (!visibleClips.length) {
      const empty = document.createElement('p'); empty.className = 'pioneer-oel-empty';
      empty.textContent = !allClips.length && localSource() ? (english ? 'No clip imported yet. Use “Import .lkd clips” above.' : 'Aucun clip importé. Utilisez « Importer des clips .lkd » ci-dessus.') : english ? 'No animation matches this search.' : 'Aucune animation ne correspond à cette recherche.'; results.append(empty); return;
    }
    for (const name of visibleClips) {
      const button = document.createElement('button'); button.type = 'button'; button.className = 'pioneer-oel-clip-option';
      button.setAttribute('aria-label', `${english ? 'Play' : 'Lire'} ${titleOf(name)}`);
      button.setAttribute('aria-current', String(activePlayer.currentClip === name));
      const title = document.createElement('strong'); title.textContent = titleOf(name);
      const subtitle = document.createElement('small'); subtitle.textContent = `${categoryTitle(categoryOf(name))} · ${name}`;
      button.append(title, subtitle);
      button.addEventListener('click', () => { activePlayer.setPlaylist(playlist, name); galleryDialog.close(); });
      results.append(button);
    }
  }
  function buildGallery() {
    if (galleryDialog) return galleryDialog;
    const dialog = document.createElement('dialog');
    dialog.className = 'pioneer-oel-dialog'; dialog.setAttribute('aria-labelledby', 'pioneer-oel-gallery-title');
    dialog.innerHTML = `<section class="pioneer-oel-gallery"><header class="pioneer-oel-gallery-head"><div><h2 id="pioneer-oel-gallery-title">Choisir une animation</h2><p data-pioneer-gallery-hint>Choisis un clip; la lecture continue ensuite dans cette catégorie.</p></div><button type="button" class="pioneer-oel-gallery-close" data-pioneer-gallery-close aria-label="Fermer">×</button></header><input class="pioneer-oel-search" type="search" data-pioneer-gallery-search aria-label="Rechercher une animation" placeholder="Rechercher par nom…"><nav class="pioneer-oel-categories" data-pioneer-gallery-categories aria-label="Catégories d’animation"></nav><div class="pioneer-oel-results" data-pioneer-gallery-results></div></section>`;
    document.body.append(dialog);
    dialog.querySelector('[data-pioneer-gallery-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { activePlayer = null; });
    dialog.querySelector('[data-pioneer-gallery-search]').addEventListener('input', renderGallery);
    galleryDialog = dialog; return dialog;
  }
  async function openGallery(player) {
    try {
      try { player.catalog = await loadCatalog(); } catch (error) { if (error.code !== 'NO_CLIPS' || !localSource()) throw error; player.catalog = []; }
      activePlayer = player; activeCategory = player.playlistCategory || 'all';
      const dialog = buildGallery(); dialog.querySelector('[data-pioneer-gallery-search]').value = ''; renderGallery();
      if (!dialog.open) dialog.showModal();
      dialog.querySelector('[data-pioneer-gallery-search]').focus();
    } catch (error) { player.canvas.setAttribute('aria-label', isEnglish() ? 'Pioneer OEL player unavailable' : `Lecteur Pioneer OEL indisponible · ${error.message}`); }
  }

  class PioneerOelPlayer {
    constructor(canvas) {
      this.canvas = canvas; this.context = canvas.getContext('2d', {alpha: false}); this.catalog = null; this.clips = [];
      this.playlistCategory = 'all'; this.currentClip = null; this.frames = []; this.frameIndex = 0; this.clipIndex = 0;
      this.timer = 0; this.generation = 0; this.alive = true; this.visible = false; this.loading = false; this.abort = null;
      this.widget = canvas.closest('[data-widget-type="oel"]');
      this.widgetId = this.widget?.dataset.widgetId || null;
      this.pickerButton = this.widget?.querySelector('[data-pioneer-oel-picker]');
      this.onPicker = event => { event.preventDefault(); event.stopPropagation(); this.pickerButton?.classList.remove('is-touch-visible'); openGallery(this); };
      this.pickerButton?.addEventListener('click', this.onPicker);
      this.advanceTimer = 0;
      this.onWidgetClick = event => {
        if (event.target.closest('[data-pioneer-oel-picker]')) return;
        if (event.detail > 1) {
          if (this.advanceTimer) window.clearTimeout(this.advanceTimer);
          this.advanceTimer = 0; this.pickerButton?.classList.add('is-touch-visible'); return;
        }
        if (this.pickerButton?.classList.contains('is-touch-visible')) this.pickerButton.classList.remove('is-touch-visible');
        if (this.advanceTimer) window.clearTimeout(this.advanceTimer);
        this.advanceTimer = window.setTimeout(() => { this.advanceTimer = 0; this.advanceClip(); }, 280);
      };
      this.widget?.addEventListener('click', this.onWidgetClick);
      this.observer = typeof IntersectionObserver === 'function' ? new IntersectionObserver(entries => {
        this.visible = Boolean(entries[0]?.isIntersecting && entries[0].intersectionRatio > 0);
        if (this.visible) { if (!this.frames.length) this.loadNext(); else this.schedule(); } else this.pause();
      }, {threshold: 0.01}) : null;
      this.observer?.observe(canvas);
      if (!this.observer) { this.visible = true; this.loadNext(); }
      this.onVisibility = () => { if (document.hidden) this.pause(); else if (this.visible) { if (!this.frames.length) this.loadNext(); else this.schedule(); } };
      document.addEventListener('visibilitychange', this.onVisibility);
    }
    setPlaylist(clips, selectedName) {
      if (!clips.length) return;
      this.generation++; this.abort?.abort(); this.loading = false; this.pause(); this.frames = [];
      this.clips = clips; this.clipIndex = Math.max(0, clips.indexOf(selectedName)); this.playlistCategory = activeCategory;
      this.persistPlayback();
      this.context?.clearRect(0, 0, this.canvas.width, this.canvas.height);
      if (this.visible) this.loadNext();
    }
    advanceClip() {
      if (!this.clips.length || !this.visible || !this.alive) return;
      this.clipIndex = (this.clipIndex + 1) % this.clips.length;
      this.persistPlayback();
      this.generation++; this.abort?.abort(); this.loading = false; this.frames = []; this.pause();
      this.context?.clearRect(0, 0, this.canvas.width, this.canvas.height); this.loadNext();
    }
    async loadNext() {
      if (!this.alive || !this.visible || this.loading) return;
      const generation = this.generation; this.loading = true; this.pause();
      try {
        if (!this.catalog) this.catalog = await loadCatalog();
        if (!this.clips.length) {
          const saved = this.widgetId ? playbackByWidget.get(this.widgetId) : null;
          this.playlistCategory = saved?.category || 'all';
          this.clips = this.playlistCategory === 'all' ? this.catalog : this.catalog.filter(name => categoryOf(name) === this.playlistCategory);
          const savedIndex = saved ? this.clips.indexOf(saved.name) : -1;
          this.clipIndex = savedIndex >= 0 ? savedIndex : 0;
        }
        const name = this.clips[this.clipIndex % this.clips.length];
        this.currentClip = name; this.canvas.setAttribute('aria-label', `${isEnglish() ? 'Pioneer OEL animation' : 'Animation Pioneer OEL'} · ${name}`);
        this.persistPlayback();
        this.abort = new AbortController();
        let buffer;
        if (localSource()) buffer = await localSource().load(name);
        else {
          const response = await fetch(new URL(encodeURIComponent(name), assetRoot), {signal: this.abort.signal, cache: 'force-cache'});
          if (!response.ok) throw new Error(`Clip ${name} indisponible (${response.status})`);
          buffer = await response.arrayBuffer();
        }
        const clip = await decodeLkd(buffer);
        if (!this.alive || !this.visible || generation !== this.generation) return;
        this.frames = clip.frames; this.frameIndex = 0; this.canvas.width = clip.width; this.canvas.height = clip.frameHeight; this.draw(); this.schedule();
      } catch (error) {
        if (this.alive && generation === this.generation && error.code === 'NO_CLIPS') { this.drawEmpty(); return; }
        if (this.alive && generation === this.generation && error.name !== 'AbortError') {
          this.canvas.setAttribute('aria-label', isEnglish() ? 'Pioneer OEL player · loading next clip' : 'Lecteur Pioneer OEL · chargement du clip suivant');
          this.timer = window.setTimeout(() => { this.timer = 0; this.loadNext(); }, 900);
        }
      } finally { if (generation === this.generation) this.loading = false; }
    }
    drawEmpty() {
      const english = isEnglish(), context = this.context; if (!context) return;
      this.canvas.width = 256; this.canvas.height = 64;
      context.fillStyle = '#000'; context.fillRect(0, 0, 256, 64);
      context.fillStyle = '#9fd8ff'; context.font = '600 13px system-ui, sans-serif'; context.textAlign = 'center'; context.textBaseline = 'middle';
      context.fillText(english ? 'No clip imported' : 'Aucun clip importé', 128, 24);
      context.fillStyle = '#6f8fa6'; context.font = '11px system-ui, sans-serif';
      context.fillText(english ? 'Double-tap, then Choose' : 'Double-touchez, puis Choisir', 128, 44);
      this.canvas.setAttribute('aria-label', english ? 'Pioneer OEL animation · no clip imported' : 'Animation Pioneer OEL · aucun clip importé');
    }
    draw() { const frame = this.frames[this.frameIndex]; if (frame && this.context) this.context.putImageData(frame, 0, 0); }
    persistPlayback() {
      if (!this.widgetId || !this.clips.length) return;
      playbackByWidget.set(this.widgetId, {
        category: this.playlistCategory,
        name: this.clips[this.clipIndex] || this.currentClip
      });
    }
    schedule() {
      this.pause(); if (!this.alive || !this.visible || !this.frames.length || document.hidden || this.demoPaused) return;
      if (this.frames.length === 1) { this.timer = window.setTimeout(() => { this.timer = 0; this.frameIndex = 0; this.draw(); this.schedule(); }, 3000); return; }
      this.timer = window.setTimeout(() => {
        this.timer = 0; if (!this.alive || !this.visible) return;
        this.frameIndex++;
        if (this.frameIndex >= this.frames.length) this.frameIndex = 0;
        this.draw(); this.schedule();
      }, 60);
    }
    pause() { if (this.timer) { clearTimeout(this.timer); this.timer = 0; } }
    destroy() {
      this.persistPlayback();
      this.alive = false; this.generation++; this.pause(); this.abort?.abort(); this.observer?.disconnect();
      this.pickerButton?.removeEventListener('click', this.onPicker); this.widget?.removeEventListener('click', this.onWidgetClick);
      if (this.advanceTimer) window.clearTimeout(this.advanceTimer); document.removeEventListener('visibilitychange', this.onVisibility);
      this.frames = []; this.context?.clearRect(0, 0, this.canvas.width, this.canvas.height);
    }
  }
  window.BloboraPioneerOel = {
    relabel() {
      if (galleryDialog?.open) renderGallery();
      for (const player of players.values()) {
        if (player.currentClip) player.canvas.setAttribute('aria-label', `${isEnglish() ? 'Pioneer OEL animation' : 'Animation Pioneer OEL'} · ${player.currentClip}`);
        else if (!player.loading && localSource()) player.drawEmpty();
      }
    },
    connectWithin(root) { root.querySelectorAll('[data-pioneer-oel]').forEach(canvas => { if (!players.has(canvas)) players.set(canvas, new PioneerOelPlayer(canvas)); }); },
    refresh() {
      catalogPromise = null;
      for (const player of players.values()) {
        player.generation++; player.abort?.abort(); player.loading = false; player.pause();
        player.catalog = null; player.clips = []; player.frames = []; player.clipIndex = 0;
        if (player.visible) player.loadNext();
      }
      if (galleryDialog?.open && activePlayer) openGallery(activePlayer);
    },
    /** CLD-25 (ajout Portal) : clip suivant à chaque nouveau pas de démo (mode vitrine). */
    demoStep(step) {
      for (const player of players.values()) {
        if (player.demoStep === undefined) { player.demoStep = step; continue; }
        if (step !== player.demoStep) { player.demoStep = step; player.advanceClip(); }
      }
    },
    /** CLD-25 (ajout Portal) : la pause de la galerie fige aussi l'image du clip ; la reprise repart de la même image. */
    demoPause(paused) {
      for (const player of players.values()) {
        if (player.demoPaused === paused) continue;
        player.demoPaused = paused;
        if (paused) { player.pause(); if (player.advanceTimer) { window.clearTimeout(player.advanceTimer); player.advanceTimer = 0; } } else player.schedule();
      }
    },
    disconnectWithin(root) { for (const [canvas, player] of players) { if (root.contains(canvas)) { player.destroy(); players.delete(canvas); } } }
  };
})();
