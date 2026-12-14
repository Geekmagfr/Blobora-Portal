(() => {
  'use strict';

  /*
   * Stereo needle VU meter (LCH-17), web prototype of the native Android widget
   * StereoVuMeterView.kt. Same dial, same scale, ballistics and states:
   * INACTIF until touched, STÉRÉO on the player's real left/right levels, MONO when
   * the stereo measure is stopped (as the Android Visualizer fallback). Audio is only
   * analysed in this tab: nothing is recorded, stored or sent.
   */

  // Scale and ballistics mirror VuMeterModel.kt; keep both in step.
  const REFERENCE_DBFS = -12, SILENCE_DBFS = -96, MAX_DEFLECTION = 1.03;
  const OMEGA = 13.6, DAMPING = 0.81, SUBSTEP = 0.002, MAX_FRAME = 0.25;
  const PEAK_DBFS = -2, PEAK_HOLD = 0.4, SWEEP = 0.9;
  const MAJOR = [-20, -10, -7, -5, -3, -2, -1, 0, 1, 2, 3];
  const MINOR = [-15, -8.5, -6, -4, -2.5, -1.5, -0.5, 0.5, 1.5, 2.5];
  const deflection = vu => Number.isNaN(vu) ? 0 : Math.min(MAX_DEFLECTION, Math.max(0, 10 ** ((Math.min(vu, 4) - 3) / 20)));
  const deflectionFromDbfs = dbfs => (!Number.isFinite(dbfs) || dbfs <= SILENCE_DBFS) ? 0 : deflection(dbfs - REFERENCE_DBFS);
  const toDbfs = linear => linear > 0 ? Math.max(SILENCE_DBFS, 20 * Math.log10(linear)) : SILENCE_DBFS;
  const angleFor = d => -SWEEP + 2 * SWEEP * d;

  class Needle {
    constructor() { this.position = 0; this.velocity = 0; }
    step(target, dt) {
      if (!(dt > 0)) return this.position;
      const goal = Number.isFinite(target) ? Math.min(MAX_DEFLECTION, Math.max(0, target)) : 0;
      let remaining = Math.min(dt, MAX_FRAME);
      while (remaining > 0) {
        const h = Math.min(remaining, SUBSTEP);
        this.velocity += (OMEGA * OMEGA * (goal - this.position) - 2 * DAMPING * OMEGA * this.velocity) * h;
        this.position += this.velocity * h;
        remaining -= h;
      }
      if (this.position < 0) { this.position = 0; if (this.velocity < 0) this.velocity = 0; }
      if (this.position > MAX_DEFLECTION) { this.position = MAX_DEFLECTION; if (this.velocity > 0) this.velocity = 0; }
      return this.position;
    }
  }

  class PeakLamp {
    constructor() { this.remaining = 0; }
    get lit() { return this.remaining > 0; }
    update(peak, dt) {
      if (dt > 0) this.remaining = Math.max(0, this.remaining - dt);
      if (peak >= PEAK_DBFS) this.remaining = PEAK_HOLD;
      return this.lit;
    }
  }

  /* ---- Shared audio tap on the dock player (Howler html5 audio elements) ---- */
  let context = null, sourceProvider = () => null, mode = 'inactive';
  // CLD-25 (ajout Portal) : signal de démo de la galerie des widgets, sans micro ni lecteur audio.
  let demoLevels = null;
  const taps = new WeakMap();
  const meters = new Map();

  function mediaElement() {
    const howl = sourceProvider();
    const node = howl && Array.isArray(howl._sounds) ? howl._sounds.find(sound => sound && sound._node)?._node : null;
    return node instanceof HTMLMediaElement ? node : null;
  }

  function tapFor(element) {
    if (!context || !element) return null;
    let tap = taps.get(element);
    if (tap) return tap;
    try {
      // A media element can be routed into Web Audio once; it must then reach the speakers through the graph.
      const source = context.createMediaElementSource(element);
      const splitter = context.createChannelSplitter(2);
      const analysers = [0, 1].map(() => Object.assign(context.createAnalyser(), { fftSize: 2048, smoothingTimeConstant: 0 }));
      source.connect(context.destination);
      source.connect(splitter);
      splitter.connect(analysers[0], 0);
      splitter.connect(analysers[1], 1);
      tap = { analysers, buffer: new Float32Array(analysers[0].fftSize) };
    } catch {
      tap = { analysers: null, buffer: null };
    }
    taps.set(element, tap);
    return tap;
  }

  function measure() {
    if (demoLevels) return demoLevels;
    const element = mediaElement();
    if (!element || element.paused) return null;
    const tap = tapFor(element);
    if (!tap?.analysers) return null;
    return tap.analysers.map(analyser => {
      analyser.getFloatTimeDomainData(tap.buffer);
      let sum = 0, peak = 0;
      for (const sample of tap.buffer) { sum += sample * sample; peak = Math.max(peak, Math.abs(sample)); }
      return { rms: toDbfs(Math.sqrt(sum / tap.buffer.length)), peak: toDbfs(peak) };
    });
  }

  function setMode(next) {
    mode = next;
    for (const meter of meters.values()) meter.describe();
  }

  /** Touch on the widget: activate (stereo), stop stereo (mono), or ask stereo again, as on Android. */
  async function toggle() {
    if (mode === 'stereo') { setMode('mono'); return; }
    if (demoLevels) { setMode('stereo'); return; }
    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass) { setMode('unavailable'); return; }
    try {
      context = context || new AudioContextClass();
      if (context.state === 'suspended') await context.resume();
      setMode('stereo');
    } catch {
      setMode('unavailable');
    }
  }

  /* ---- Drawing, ported from StereoVuMeterView.kt ---- */
  const rgb = (r, g, b, a = 1) => `rgba(${r},${g},${b},${a})`;
  const words = () => document.documentElement.lang === 'en'
    ? { stereo: 'STEREO · audio playback · tap to stop', mono: 'MONO · tap for stereo', inactive: 'OFF · tap to enable', unavailable: 'UNAVAILABLE · Web Audio blocked', label: 'Stereo VU meter', states: { stereo: 'stereo', mono: 'mono', inactive: 'off', unavailable: 'unavailable' } }
    : { stereo: 'STÉRÉO · lecture audio · toucher pour arrêter', mono: 'MONO · toucher pour la stéréo', inactive: 'INACTIF · toucher pour activer', unavailable: 'INDISPONIBLE · Web Audio refusé', label: 'Vu-mètre stéréo', states: { stereo: 'stéréo', mono: 'mono', inactive: 'inactif', unavailable: 'indisponible' } };

  function roundRect(ctx, l, t, r, b, radius) {
    ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(l, t, r - l, b - t, radius); else ctx.rect(l, t, r - l, b - t);
  }

  function drawDial(ctx, box, channel, position, lit, peakLit) {
    const dh = box.b - box.t, radius = Math.min(dh * 0.12, (box.r - box.l) * 0.05);
    roundRect(ctx, box.l, box.t, box.r, box.b, radius); ctx.fillStyle = rgb(18, 16, 14); ctx.fill();
    const inset = Math.max(1.5, dh * 0.045);
    const f = { l: box.l + inset, t: box.t + inset, r: box.r - inset, b: box.b - inset };
    const fw = f.r - f.l, fh = f.b - f.t, cx = (f.l + f.r) / 2;
    const glow = ctx.createRadialGradient(cx, f.t + fh * 0.62, 0, cx, f.t + fh * 0.62, fw * 0.62);
    const stops = lit ? [rgb(255, 236, 186), rgb(247, 201, 120), rgb(214, 140, 52)] : [rgb(112, 98, 74), rgb(88, 74, 54), rgb(58, 47, 34)];
    glow.addColorStop(0, stops[0]); glow.addColorStop(0.55, stops[1]); glow.addColorStop(1, stops[2]);
    roundRect(ctx, f.l, f.t, f.r, f.b, radius * 0.7); ctx.fillStyle = glow; ctx.fill();
    ctx.save(); ctx.clip();
    const ink = lit ? rgb(52, 36, 22) : rgb(36, 28, 20), red = lit ? rgb(196, 36, 30) : rgb(110, 34, 28);
    const py = f.b + fh * 0.45, scale = fh * 1.15;
    const start = angleFor(deflection(-20)), zero = angleFor(deflection(0)), end = angleFor(1);
    const radial = (a, from, to) => { ctx.beginPath(); ctx.moveTo(cx + from * Math.sin(a), py - from * Math.cos(a)); ctx.lineTo(cx + to * Math.sin(a), py - to * Math.cos(a)); ctx.stroke(); };
    ctx.lineCap = 'butt';
    ctx.lineWidth = Math.max(1, fh * 0.012); ctx.strokeStyle = ink; ctx.beginPath(); ctx.arc(cx, py, scale, start - Math.PI / 2, zero - Math.PI / 2); ctx.stroke();
    ctx.lineWidth = fh * 0.05; ctx.strokeStyle = red; ctx.beginPath(); ctx.arc(cx, py, scale + fh * 0.025, zero - Math.PI / 2, end - Math.PI / 2); ctx.stroke();
    ctx.textAlign = 'center'; ctx.lineCap = 'round';
    for (const mark of MAJOR) {
      const a = angleFor(deflection(mark));
      ctx.strokeStyle = mark > 0 ? red : ink; ctx.lineWidth = Math.max(1, fh * 0.018); radial(a, scale, scale + fh * 0.09);
      ctx.fillStyle = mark > 0 ? red : ink; ctx.font = `${fh * 0.105}px Georgia, serif`;
      const lr = scale + fh * 0.17;
      ctx.fillText(mark > 0 ? `+${mark}` : `${Math.abs(mark)}`, cx + lr * Math.sin(a), py - lr * Math.cos(a) + fh * 0.105 * 0.35);
    }
    for (const mark of MINOR) {
      ctx.strokeStyle = mark > 0 ? red : ink; ctx.lineWidth = Math.max(0.8, fh * 0.01); radial(angleFor(deflection(mark)), scale, scale + fh * 0.05);
    }
    ctx.font = `${fh * 0.13}px Georgia, serif`;
    const signRadius = scale - fh * 0.1;
    ctx.fillStyle = ink; ctx.fillText('−', cx + signRadius * Math.sin(start), py - signRadius * Math.cos(start));
    ctx.fillStyle = red; ctx.fillText('+', cx + signRadius * Math.sin(end), py - signRadius * Math.cos(end));
    ctx.fillStyle = ink; ctx.font = `bold ${fh * 0.24}px Georgia, serif`; ctx.fillText('VU', cx, f.t + fh * 0.68);
    ctx.font = `${fh * 0.12}px Georgia, serif`; ctx.fillText(channel ? 'R' : 'L', f.l + fw * 0.08, f.t + fh * 0.7);
    // PEAK lamp, top-right corner.
    const lx = cx + fh * 1.12, ly = f.t + fh * 0.3, lr = fh * 0.045, on = lit && peakLit;
    if (on) {
      const halo = ctx.createRadialGradient(lx, ly, 0, lx, ly, lr * 3.5);
      halo.addColorStop(0, rgb(255, 60, 40, 0.67)); halo.addColorStop(1, rgb(255, 60, 40, 0));
      ctx.fillStyle = halo; ctx.beginPath(); ctx.arc(lx, ly, lr * 3.5, 0, Math.PI * 2); ctx.fill();
    }
    ctx.fillStyle = on ? rgb(255, 72, 48) : rgb(92, 24, 20); ctx.beginPath(); ctx.arc(lx, ly, lr, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = ink; ctx.font = `${fh * 0.075}px Georgia, serif`; ctx.fillText('PEAK', lx, ly - lr * 1.8);
    // Needle and its shadow.
    const na = angleFor(position), tip = scale + fh * 0.07, shadow = fh * 0.025;
    ctx.strokeStyle = rgb(40, 20, 0, lit ? 60 / 255 : 30 / 255); ctx.lineWidth = Math.max(1.2, fh * 0.028);
    ctx.beginPath(); ctx.moveTo(cx + shadow, py); ctx.lineTo(cx + shadow + tip * Math.sin(na), py - tip * Math.cos(na) + shadow); ctx.stroke();
    ctx.strokeStyle = rgb(20, 16, 12); ctx.lineWidth = Math.max(1, fh * 0.018); radial(na, 0, tip);
    // Movement cover and glass reflection.
    const cover = ctx.createLinearGradient(0, f.b - fh * 0.2, 0, f.b);
    cover.addColorStop(0, rgb(40, 32, 24)); cover.addColorStop(1, rgb(16, 12, 9));
    ctx.fillStyle = cover; ctx.beginPath(); ctx.moveTo(f.l, f.b); ctx.lineTo(f.l, f.b - fh * 0.08);
    ctx.quadraticCurveTo(cx, f.b - fh * 0.3, f.r, f.b - fh * 0.08); ctx.lineTo(f.r, f.b); ctx.closePath(); ctx.fill();
    const glass = ctx.createLinearGradient(0, f.t, 0, f.t + fh * 0.45);
    glass.addColorStop(0, rgb(255, 255, 255, (lit ? 70 : 30) / 255)); glass.addColorStop(1, rgb(255, 255, 255, 0));
    ctx.fillStyle = glass; ctx.fillRect(f.l, f.t, fw, fh * 0.45);
    ctx.restore();
    ctx.lineWidth = Math.max(1, inset * 0.5); ctx.strokeStyle = rgb(74, 60, 44); roundRect(ctx, f.l, f.t, f.r, f.b, radius * 0.7); ctx.stroke();
  }

  class StereoVuMeter {
    constructor(canvas) {
      this.canvas = canvas;
      this.widget = canvas.closest('.vehicle-widget') || canvas;
      this.needles = [new Needle(), new Needle()];
      this.lamps = [new PeakLamp(), new PeakLamp()];
      this.last = performance.now();
      this.frame = 0;
      this.dirty = true;
      this.onClick = () => { toggle(); };
      this.onKey = event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggle(); } };
      this.widget.addEventListener('click', this.onClick);
      this.widget.addEventListener('keydown', this.onKey);
      this.resizeObserver = new ResizeObserver(() => { this.dirty = true; });
      this.resizeObserver.observe(canvas);
      this.describe();
      this.loop = this.loop.bind(this);
      this.frame = requestAnimationFrame(this.loop);
    }

    describe() {
      const text = words();
      const label = `${text.label} · ${text.states[mode]}`;
      this.canvas.setAttribute('aria-label', label);
      this.widget.setAttribute('aria-label', label);
      this.dirty = true;
    }

    loop(now) {
      this.frame = requestAnimationFrame(this.loop);
      const dt = Math.max(0, (now - this.last) / 1000);
      this.last = now;
      let levels = null;
      if (mode === 'stereo' || mode === 'mono') {
        levels = measure();
        if (levels && mode === 'mono') {
          // Android's Visualizer only exposes the mixed level: both needles follow it.
          const mixed = { rms: Math.max(levels[0].rms, levels[1].rms), peak: Math.max(levels[0].peak, levels[1].peak) };
          levels = [mixed, mixed];
        }
      }
      for (let channel = 0; channel < 2; channel++) {
        const before = this.needles[channel].position, litBefore = this.lamps[channel].lit;
        this.needles[channel].step(levels ? deflectionFromDbfs(levels[channel].rms) : 0, dt);
        this.lamps[channel].update(levels ? levels[channel].peak : NaN, dt);
        if (Math.abs(this.needles[channel].position - before) > 1e-4 || litBefore !== this.lamps[channel].lit) this.dirty = true;
      }
      if (this.dirty) { this.dirty = false; this.draw(); }
    }

    draw() {
      const canvas = this.canvas, ratio = window.devicePixelRatio || 1;
      const cssWidth = canvas.clientWidth, cssHeight = canvas.clientHeight;
      if (!cssWidth || !cssHeight) return;
      const width = Math.round(cssWidth * ratio), height = Math.round(cssHeight * ratio);
      if (canvas.width !== width || canvas.height !== height) { canvas.width = width; canvas.height = height; }
      const ctx = canvas.getContext('2d');
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      const w = cssWidth, h = cssHeight;
      ctx.fillStyle = '#000'; ctx.fillRect(0, 0, w, h);
      const gap = Math.max(2, h * 0.05), statusHeight = h * 0.17;
      const dialHeight = h - statusHeight - gap * 1.5, dialWidth = (w - gap * 3) / 2;
      const lit = mode === 'stereo' || mode === 'mono';
      for (let channel = 0; channel < 2; channel++) {
        const left = gap + channel * (dialWidth + gap);
        drawDial(ctx, { l: left, t: gap, r: left + dialWidth, b: gap + dialHeight }, channel, this.needles[channel].position, lit, this.lamps[channel].lit);
      }
      const line = words()[mode];
      let size = statusHeight * 0.62;
      ctx.font = `bold ${size}px system-ui, sans-serif`;
      const measured = ctx.measureText(line).width;
      if (measured > w * 0.96) { size *= w * 0.96 / measured; ctx.font = `bold ${size}px system-ui, sans-serif`; }
      ctx.textAlign = 'center';
      ctx.fillStyle = lit ? rgb(247, 190, 100) : mode === 'unavailable' ? rgb(214, 120, 96) : rgb(150, 138, 120);
      ctx.fillText(line, w / 2, h - statusHeight * 0.3);
    }

    destroy() {
      cancelAnimationFrame(this.frame);
      this.resizeObserver.disconnect();
      this.widget.removeEventListener('click', this.onClick);
      this.widget.removeEventListener('keydown', this.onKey);
    }
  }

  window.BloboraVuMeter = {
    /** The page gives access to its current Howl; the meter only reads its audio element. */
    setSourceProvider(provider) { sourceProvider = typeof provider === 'function' ? provider : () => null; },
    connectWithin(root) { root.querySelectorAll('[data-stereo-vu-meter]').forEach(canvas => { if (!meters.has(canvas)) meters.set(canvas, new StereoVuMeter(canvas)); }); },
    disconnectWithin(root) { for (const [canvas, meter] of meters) { if (root.contains(canvas)) { meter.destroy(); meters.delete(canvas); } } },
    relabel() { for (const meter of meters.values()) meter.describe(); },
    /** Niveaux fictifs [{rms, peak}, {rms, peak}] en dBFS (mode vitrine) ; null rend la mesure réelle. */
    setDemoLevels(levels) {
      const valide = Array.isArray(levels) && levels.length === 2 && levels.every(level => Number.isFinite(level?.rms) && Number.isFinite(level?.peak));
      demoLevels = valide ? levels.map(level => ({ rms: Math.max(-96, Math.min(0, level.rms)), peak: Math.max(-96, Math.min(0, level.peak)) })) : null;
      if (demoLevels && mode === 'inactive') setMode('stereo');
    }
  };
})();
