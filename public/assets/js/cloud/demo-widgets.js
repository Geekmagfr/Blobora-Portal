// Blobora Portal (CLD-25) — cycles de démo des widgets de la galerie.
// Module pur : ni DOM, ni réseau, ni stockage. Il calcule, pour un widget et un instant
// donnés, l'état fictif à envoyer au mode vitrine de la maquette Launcher.
// Utilisé par la galerie du poste de travail, le script de production des vignettes
// et les tests `node --test`.
(root => {
  'use strict';

  /** Ordre d'affichage de la galerie, catégories du sélecteur de widgets (CLD-23). */
  const WIDGETS = [
    { type: 'speed', categorie: 'vehicle' },
    { type: 'rpm', categorie: 'vehicle' },
    { type: 'fuel', categorie: 'vehicle' },
    { type: 'temperature', categorie: 'vehicle' },
    { type: 'odometer', categorie: 'vehicle' },
    { type: 'trip', categorie: 'vehicle' },
    { type: 'vehicle', categorie: 'identity' },
    { type: 'brand', categorie: 'identity' },
    { type: 'carModel', categorie: 'identity' },
    { type: 'oel', categorie: 'audio' },
    { type: 'vumeter', categorie: 'audio' }
  ];

  /** Bornes des widgets : celles de la maquette sans pack voiture. */
  const LIMITES = { speedKph: 220, rpm: 6000, fuelPercent: [0, 100], exteriorTempC: [-40, 60] };
  const PAS_REDUIT_MS = 2000;
  const VARIATION = 0.1;
  const IDENTITE_DEMO = { brand: 'Blobora', model: 'Démo' };
  const ODOMETRE_DEPART_KM = 12345;
  const PORTES = ['vehicle.doors.driver', 'vehicle.doors.passenger', 'vehicle.doors.rearLeft', 'vehicle.doors.rearRight', 'vehicle.tailgate', 'vehicle.hood'];

  const borner = (valeur, min, max) => Math.min(max, Math.max(min, valeur));

  /** Générateur pseudo-aléatoire déterministe (mulberry32) : même graine, même démo. */
  const aleatoire = graine => {
    let a = (graine >>> 0) || 1;
    return () => {
      a = (a + 0x6d2b79f5) >>> 0;
      let t = a;
      t = Math.imul(t ^ (t >>> 15), t | 1);
      t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  };

  /** Facteur de variation d'un cycle, dans [1 − 10 %, 1 + 10 %]. */
  const facteur = (graine, cycle, canal) => 1 - VARIATION + 2 * VARIATION * aleatoire(graine * 7919 + cycle * 104729 + canal * 15485863)();

  const lisse = x => x * x * (3 - 2 * x);

  /**
   * Valeur au temps local `t` d'une suite de segments [durée, départ, arrivée].
   * Un segment de durée nulle est un saut instantané.
   */
  const segments = (liste, t) => {
    let debut = 0;
    for (const [duree, de, a] of liste) {
      if (t < debut + duree) return de + (a - de) * lisse(duree > 0 ? (t - debut) / duree : 1);
      debut += duree;
    }
    return liste[liste.length - 1][2];
  };
  const dureeSegments = liste => liste.reduce((total, [duree]) => total + duree, 0);

  /** Description d'un cycle : segments du cycle `n` selon sa variation. */
  const CYCLES = {
    speed: (graine, n) => {
      const d = facteur(graine, n, 1), haut = borner(LIMITES.speedKph * facteur(graine, n, 2), 0, LIMITES.speedKph);
      return { champ: 'speedKph', min: 0, max: LIMITES.speedKph, segments: [[4000 * d, 0, haut], [3000 * d, haut, 0], [2000, 0, 0]] };
    },
    rpm: (graine, n) => {
      const d = facteur(graine, n, 1), haut = borner(5300 + 500 * (facteur(graine, n, 2) - 0.9) / 0.2, 5300, 5800);
      return { champ: 'rpm', min: 800, max: LIMITES.rpm, segments: [[4000 * d, 800, haut], [2000 * d, haut, 800], [2000, 800, 800]] };
    },
    fuel: (graine, n) => {
      const d = facteur(graine, n, 1), bas = borner(10 * facteur(graine, n, 2), 5, 15);
      return { champ: 'fuelPercent', min: 0, max: 100, segments: [[8000 * d, 100, bas], [1000, bas, bas], [0, bas, 100], [2000, 100, 100]] };
    },
    temperature: (graine, n) => {
      const d = facteur(graine, n, 1), bas = borner(-2 * facteur(graine, n, 2), -3, -1);
      return { champ: 'exteriorTempC', min: -40, max: 60, segments: [[6000 * d, 12, bas], [6000 * d, bas, 12], [2000, 12, 12]] };
    },
    trip: (graine, n) => {
      const d = facteur(graine, n, 1), haut = 25 * facteur(graine, n, 2);
      return { champ: 'tripKm', min: 0, max: 999999, segments: [[10000 * d, 0, haut], [0, haut, 0], [2000, 0, 0]] };
    },
    carModel: (graine, n) => {
      const d = facteur(graine, n, 1), haut = borner(90 * facteur(graine, n, 2), 0, LIMITES.speedKph);
      return { champ: 'speedKph', min: 0, max: LIMITES.speedKph, segments: [[5000 * d, 0, haut], [3000, haut, haut], [4000 * d, haut, 0], [2000, 0, 0]], portes: true };
    }
  };
  const DUREE_PORTE_MS = 1200;
  const PAUSE_PORTE_MS = 400;
  const DUREE_PORTES_MS = PORTES.length * (DUREE_PORTE_MS + PAUSE_PORTE_MS) + 2000;

  /** Durée totale du cycle `n` d'un widget à cycle. */
  const dureeCycle = (type, n, graine = 1) => {
    const cycle = CYCLES[type]?.(graine, n);
    if (!cycle) return 0;
    return dureeSegments(cycle.segments) + (cycle.portes ? DUREE_PORTES_MS : 0);
  };

  /** Retrouve le cycle en cours et le temps local à l'intérieur. */
  const situer = (type, t, graine) => {
    let n = 0, debut = 0;
    for (;;) {
      const duree = dureeCycle(type, n, graine);
      if (t < debut + duree) return { n, local: t - debut, cycle: CYCLES[type](graine, n) };
      debut += duree; n += 1;
    }
  };

  const portesA = local => {
    const etat = Object.fromEntries(PORTES.map(porte => [porte, false]));
    if (local < 0) return etat; // La voiture roule encore : tout est fermé.
    const index = Math.floor(local / (DUREE_PORTE_MS + PAUSE_PORTE_MS));
    if (index < PORTES.length && local % (DUREE_PORTE_MS + PAUSE_PORTE_MS) < DUREE_PORTE_MS) etat[PORTES[index]] = true;
    return etat;
  };

  /** Niveaux fictifs du vu-mètre (dBFS) : battement d'environ 120 par minute, gauche et droite distincts. */
  const niveauxVu = (t, graine) => {
    const periode = 500, battement = Math.floor(t / periode), phase = (t % periode) / periode;
    return [0, 1].map(canal => {
      const accent = 0.55 + 0.45 * aleatoire(graine * 31 + battement * 2 + canal)();
      const enveloppe = accent * Math.exp(-3.2 * phase);
      const rms = borner(-30 + 26 * enveloppe, -96, 0);
      return { rms: Math.round(rms * 10) / 10, peak: Math.round(borner(rms + 6, -96, 0) * 10) / 10 };
    });
  };

  /**
   * État de démo d'un widget au temps `tMs` depuis le début de la démo.
   * Options : `graine` (variation reproductible), `reduit` (mouvement réduit : paliers de 2 s).
   * Retour : `{ state, doors?, vuLevels?, oelStep? }`, `state` au format du snapshot simulateur.
   */
  const etat = (type, tMs, options = {}) => {
    if (!WIDGETS.some(widget => widget.type === type)) throw new RangeError(`Widget inconnu : ${type}`);
    const graine = Number.isInteger(options.graine) ? options.graine : 1;
    const t = Math.max(0, options.reduit ? Math.floor(tMs / PAS_REDUIT_MS) * PAS_REDUIT_MS : tMs);
    const state = { origin: 'SIMULATED' };
    const resultat = { state };
    if (CYCLES[type]) {
      const { local, cycle } = situer(type, t, graine);
      const enRoute = dureeSegments(cycle.segments);
      state[cycle.champ] = Math.round(borner(segments(cycle.segments, Math.min(local, enRoute)), cycle.min, cycle.max) * 10) / 10;
      if (cycle.portes) resultat.doors = portesA(local - enRoute);
      return resultat;
    }
    if (type === 'odometer') { state.odometerKm = ODOMETRE_DEPART_KM + Math.floor(t / 500); return resultat; }
    if (type === 'vehicle') { state.vehiclePack = { ...IDENTITE_DEMO }; return resultat; }
    if (type === 'oel') { resultat.oelStep = Math.floor(t / 5000); return resultat; }
    if (type === 'vumeter') { resultat.vuLevels = niveauxVu(t, graine); return resultat; }
    return resultat;
  };

  const api = Object.freeze({
    WIDGETS: Object.freeze(WIDGETS.map(widget => Object.freeze({ ...widget }))),
    LIMITES, PORTES, PAS_REDUIT_MS, VARIATION,
    types: () => WIDGETS.map(widget => widget.type),
    aCycle: type => Boolean(CYCLES[type]),
    dureeCycle,
    etat
  });
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.BloboraDemoWidgets = api;
})(typeof window === 'object' ? window : globalThis);
