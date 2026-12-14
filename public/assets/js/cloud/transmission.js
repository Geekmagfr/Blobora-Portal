/*
 * CLD-24 — Modèle de transmission du simulateur Auto Cloud.
 * Module pur : ni DOM, ni réseau, ni stockage. Il relie vitesse, rapport et régime,
 * embrayage engagé, selon modules/cloud/SPECIFICATION.md § CLD-24. Le modèle est statique :
 * aucune accélération, aucun couple, aucune masse n'est simulé. Valeurs toujours synthétiques.
 */
(function (root) {
  'use strict';

  const MAX_GEARS = 8;
  const STATUSES = Object.freeze(['coupled', 'slipping', 'clutch', 'cutoff', 'neutral']);

  /** Profil synthétique utilisé sans pack ou sans powertrain.json valide. */
  const DEFAULT_PROFILE = Object.freeze({
    synthetic: true,
    label: 'Profil synthétique',
    gears: Object.freeze([8.5, 15.5, 24.5, 33, 41, 49]),
    reverseKphPer1000Rpm: null,
    idleRpm: 800,
    cutoffRpm: 5800,
    speedometerMaxKph: 220,
    tachometerMaxRpm: 6000,
    upshiftMinRpm: 1800,
    downshiftBelowRpm: 1500,
    reverseMaxKph: 25,
    vmaxKph: null,
    rpmThresholds: null,
  });

  const isObject = value => value !== null && typeof value === 'object' && !Array.isArray(value);
  const isNumber = value => typeof value === 'number' && Number.isFinite(value);
  const within = (value, low, high) => isNumber(value) && value >= low && value <= high;
  const positiveInteger = value => Number.isInteger(value) && value > 0 && value <= 999;
  const teethPair = value => Array.isArray(value) && value.length === 2 && value.every(positiveInteger);

  /** Développement (km/h à 1 000 tr/min) calculé depuis les dentures, le pont et la circonférence. */
  const developmentFromTeeth = (teeth, finalTeeth, circumferenceMm) =>
    (teeth[0] / teeth[1]) * (finalTeeth[0] / finalTeeth[1]) * (circumferenceMm / 1000) * 60;

  /**
   * Développement de la marche arrière : dentures menant/mené (le pignon inverseur ne change
   * pas le rapport), sinon valeur déclarée, sinon null (régime inconnu).
   */
  function parseReverse(reverse, finalTeeth, circumference, warnings) {
    const declared = reverse.kphPer1000Rpm;
    if (declared !== undefined && declared !== null && !within(declared, 1, 100)) throw new RangeError('powertrain.json : développement de la marche arrière hors bornes.');
    if (reverse.teeth !== undefined && reverse.teeth !== null && !teethPair(reverse.teeth)) throw new RangeError('powertrain.json : denture de la marche arrière invalide.');
    if (reverse.idlerTeeth !== undefined && reverse.idlerTeeth !== null && !positiveInteger(reverse.idlerTeeth)) throw new RangeError('powertrain.json : denture du pignon inverseur invalide.');
    if (reverse.teeth && finalTeeth && circumference) {
      const development = developmentFromTeeth(reverse.teeth, finalTeeth, circumference);
      if (!within(development, 1, 100)) throw new RangeError('powertrain.json : développement calculé de la marche arrière hors bornes.');
      if (isNumber(declared) && Math.abs(development - declared) / declared > 0.01) {
        warnings.push(`Marche arrière : ${development.toFixed(2)} km/h calculés, ${declared} déclarés (écart > 1 %).`);
      }
      return Math.round(development * 1000) / 1000;
    }
    return isNumber(declared) ? declared : null;
  }

  /**
   * Valide un powertrain.json (format 1) et le convertit en profil de simulation.
   * @returns {{ok: true, profile: object, warnings: string[]} | {ok: false, error: string}}
   */
  function parsePowertrain(raw) {
    const fail = error => ({ ok: false, error });
    if (!isObject(raw) || raw.format !== 1) return fail('powertrain.json : format 1 attendu.');
    const warnings = [];
    const engine = isObject(raw.engine) ? raw.engine : {};
    const transmission = isObject(raw.transmission) ? raw.transmission : null;
    const instruments = isObject(raw.instruments) ? raw.instruments : {};
    const simulation = isObject(raw.simulation) ? raw.simulation : {};
    if (!transmission || !Array.isArray(transmission.gears)) return fail('powertrain.json : rapports absents.');
    const list = transmission.gears;
    if (list.length < 1 || list.length > MAX_GEARS) return fail('powertrain.json : 1 à 8 rapports avant attendus.');

    const finalTeeth = isObject(transmission.finalDrive) && teethPair(transmission.finalDrive.teeth) ? transmission.finalDrive.teeth : null;
    const tyres = isObject(raw.tyres) ? raw.tyres : {};
    const circumference = within(tyres.rollingCircumferenceMm, 1000, 3000) ? tyres.rollingCircumferenceMm : null;
    const gears = [];
    for (let index = 0; index < list.length; index += 1) {
      const entry = list[index];
      if (!isObject(entry) || entry.gear !== index + 1) return fail('powertrain.json : rapports numérotés de 1 à n sans trou attendus.');
      const declared = entry.kphPer1000Rpm;
      if (declared !== undefined && declared !== null && !within(declared, 1, 100)) return fail(`powertrain.json : développement du rapport ${index + 1} hors bornes.`);
      if (entry.teeth !== undefined && entry.teeth !== null && !teethPair(entry.teeth)) return fail(`powertrain.json : denture du rapport ${index + 1} invalide.`);
      let development = null;
      if (entry.teeth && finalTeeth && circumference) {
        development = developmentFromTeeth(entry.teeth, finalTeeth, circumference);
        if (!within(development, 1, 100)) return fail(`powertrain.json : développement calculé du rapport ${index + 1} hors bornes.`);
        if (isNumber(declared) && Math.abs(development - declared) / declared > 0.01) {
          warnings.push(`Rapport ${index + 1} : ${development.toFixed(2)} km/h calculés, ${declared} déclarés (écart > 1 %).`);
        }
      } else if (isNumber(declared)) {
        development = declared;
      } else {
        return fail(`powertrain.json : développement du rapport ${index + 1} inconnu.`);
      }
      if (index > 0 && development <= gears[index - 1]) return fail('powertrain.json : les développements doivent croître du 1er au dernier rapport.');
      gears.push(Math.round(development * 1000) / 1000);
    }

    const pick = (value, low, high, fallback, name) => {
      if (value === undefined || value === null) return fallback;
      if (!within(value, low, high)) throw new RangeError(`powertrain.json : ${name} hors bornes.`);
      return value;
    };
    let profile;
    try {
      const tachometerMaxRpm = pick(instruments.tachometerMaxRpm, 1000, 12000, DEFAULT_PROFILE.tachometerMaxRpm, 'graduation du compte-tours');
      const idleRpm = pick(engine.idleRpm, 300, 1500, DEFAULT_PROFILE.idleRpm, 'ralenti');
      const cutoffRpm = pick(engine.cutoffRpm, 1000, 12000, Math.min(DEFAULT_PROFILE.cutoffRpm, tachometerMaxRpm), 'régime de coupure');
      if (cutoffRpm <= idleRpm) return fail('powertrain.json : le ralenti doit être inférieur à la coupure.');
      if (cutoffRpm > tachometerMaxRpm) return fail('powertrain.json : la coupure dépasse la graduation du compte-tours.');
      const autoShift = isObject(simulation.autoShift) ? simulation.autoShift : {};
      const upshiftMinRpm = pick(autoShift.upshiftMinRpm, idleRpm, cutoffRpm, Math.min(Math.max(DEFAULT_PROFILE.upshiftMinRpm, idleRpm + 200), cutoffRpm), 'seuil de montée');
      const downshiftBelowRpm = pick(autoShift.downshiftBelowRpm, idleRpm, cutoffRpm, Math.max(idleRpm, upshiftMinRpm - 300), 'seuil de descente');
      if (downshiftBelowRpm >= upshiftMinRpm) return fail('powertrain.json : le seuil de descente doit être inférieur au seuil de montée.');
      const reverse = isObject(transmission.reverse) ? transmission.reverse : {};
      const reverseDevelopment = parseReverse(reverse, finalTeeth, circumference, warnings);
      const performance = isObject(raw.performance) ? raw.performance : {};
      profile = {
        synthetic: false,
        label: typeof raw.label === 'string' && raw.label.trim() ? raw.label.trim().slice(0, 120) : 'Pack voiture',
        gears: Object.freeze(gears),
        reverseKphPer1000Rpm: reverseDevelopment,
        idleRpm,
        cutoffRpm,
        speedometerMaxKph: pick(instruments.speedometerMaxKph, 40, 400, DEFAULT_PROFILE.speedometerMaxKph, 'graduation du compteur'),
        tachometerMaxRpm,
        upshiftMinRpm,
        downshiftBelowRpm,
        // Développement connu : la marche arrière va jusqu'à la coupure, sauf plafond déclaré par le pack.
        reverseMaxKph: pick(simulation.reverseMaxKph, 1, 60, reverseDevelopment ? null : DEFAULT_PROFILE.reverseMaxKph, 'vitesse en marche arrière'),
        vmaxKph: pick(performance.vmaxKph, 20, 450, null, 'vitesse maximale'),
        rpmThresholds: null,
      };
    } catch (error) {
      return fail(error instanceof RangeError ? error.message : 'powertrain.json invalide.');
    }
    const thresholds = simulation.rpmThresholds;
    if (thresholds !== undefined && thresholds !== null) {
      const keys = ['greenFrom', 'yellowFrom', 'orangeFrom', 'redFrom', 'criticalFrom'];
      const values = isObject(thresholds) ? keys.map(key => thresholds[key]) : [];
      const valid = values.length === keys.length && values.every(value => within(value, 0, 12000))
        && values.every((value, index) => index === 0 || value >= values[index - 1]);
      if (valid) profile.rpmThresholds = Object.freeze(Object.fromEntries(keys.map((key, index) => [key, values[index]])));
      else warnings.push('Seuils du compte-tours invalides : seuils par défaut conservés.');
    }
    return { ok: true, profile: Object.freeze(profile), warnings };
  }

  /** Rapports proposés par le sélecteur, dans l'ordre d'affichage : R, N, 1 … n. */
  const gearsFor = profile => ['R', 'N', ...profile.gears.map((_, index) => index + 1)];

  /** Courses des curseurs : graduations du compteur et du compte-tours. */
  const limitsFor = profile => ({ speedKph: profile.speedometerMaxKph, rpm: profile.tachometerMaxRpm });

  const rpmFor = (profile, gear, speedKph) => speedKph * 1000 / profile.gears[gear - 1];

  /** Plus haut rapport dont le régime atteint le seuil de montée ; à défaut, la 1re (règle 3). */
  function candidateGear(profile, speedKph) {
    for (let gear = profile.gears.length; gear >= 1; gear -= 1) {
      if (rpmFor(profile, gear, speedKph) >= profile.upshiftMinRpm) return gear;
    }
    return 1;
  }

  const normaliseGear = (profile, gear) => {
    if (gear === 'R' || gear === 'N') return gear;
    return Number.isInteger(gear) && gear >= 1 && gear <= profile.gears.length ? gear : null;
  };

  /** Applique le rapport `gear` (entier) à la vitesse donnée : patinage, embrayage, coupure. */
  function applyForwardGear(profile, gear, speedKph, mode) {
    return applyDevelopment(profile, profile.gears[gear - 1], gear, speedKph, mode);
  }

  /** Rapport de développement connu (avant ou marche arrière) : patinage en 1re et en R, embrayage, coupure. */
  function applyDevelopment(profile, development, gear, speedKph, mode) {
    let speed = speedKph;
    let rpm = speed * 1000 / development;
    let status = 'coupled';
    if (speed <= 0) {
      return { speedKph: 0, rpm: profile.idleRpm, gear, gearMode: mode, driveStatus: 'clutch' };
    }
    if (rpm < profile.idleRpm) {
      rpm = profile.idleRpm;
      status = gear === 1 || gear === 'R' ? 'slipping' : 'clutch';
    } else if (rpm > profile.cutoffRpm) {
      speed = Math.floor(profile.cutoffRpm * development / 1000);
      rpm = speed * 1000 / development;
      status = 'cutoff';
    }
    return { speedKph: speed, rpm: Math.round(rpm), gear, gearMode: mode, driveStatus: status };
  }

  /**
   * Calcule l'état lié vitesse/rapport/régime.
   * @param {object} profile profil issu de parsePowertrain ou DEFAULT_PROFILE
   * @param {{speedKph: number, gear?: string|number|null, gearMode?: 'auto'|'manual'}} input
   *   gear : rapport actuellement engagé (auto) ou imposé (manuel).
   */
  function compute(profile, input) {
    const mode = input && input.gearMode === 'manual' ? 'manual' : 'auto';
    const requested = Number(input && input.speedKph);
    let speed = Number.isFinite(requested) ? Math.min(profile.speedometerMaxKph, Math.max(0, requested)) : 0;
    const current = normaliseGear(profile, input ? input.gear : null);

    if (mode === 'manual' && current !== null) {
      if (current === 'N') {
        return { speedKph: speed, rpm: profile.idleRpm, gear: 'N', gearMode: mode, driveStatus: 'neutral' };
      }
      if (current === 'R') {
        if (profile.reverseMaxKph) speed = Math.min(speed, profile.reverseMaxKph);
        const known = profile.reverseKphPer1000Rpm;
        if (known) return applyDevelopment(profile, known, 'R', speed, mode);
        // Développement inconnu (règle 6) : régime inconnu, jamais 0.
        if (speed <= 0) return { speedKph: 0, rpm: profile.idleRpm, gear: 'R', gearMode: mode, driveStatus: 'clutch' };
        return { speedKph: speed, rpm: null, gear: 'R', gearMode: mode, driveStatus: 'coupled' };
      }
      return applyForwardGear(profile, current, speed, mode);
    }

    // Mode automatique (règles 1 à 3).
    if (speed <= 0) return { speedKph: 0, rpm: profile.idleRpm, gear: 'N', gearMode: 'auto', driveStatus: 'neutral' };
    const candidate = candidateGear(profile, speed);
    let gear = candidate;
    if (Number.isInteger(current)) {
      if (candidate > current) gear = candidate;
      else if (rpmFor(profile, current, speed) < profile.downshiftBelowRpm) gear = candidate;
      else gear = current;
    }
    return applyForwardGear(profile, gear, speed, 'auto');
  }

  /**
   * Règle 8 : la marche arrière (non synchronisée) ne s'engage et ne se quitte vers un rapport
   * avant ou Auto qu'à l'arrêt. Le point mort reste toujours accessible.
   * @param {{from: string|number, to: string|number, speedKph: number, reversing?: boolean}} change
   *   to : 'R', 'N', un rapport avant ou 'auto' ; reversing : la voiture recule (R, ou N après R).
   * @returns {null|'stop_for_reverse'} null si le changement est permis, sinon le motif du refus.
   */
  function shiftRefusal(change) {
    const { from, to, speedKph, reversing } = change;
    if (to === from || to === 'N' || !(speedKph > 0)) return null;
    if (to === 'R') return 'stop_for_reverse';
    if (from === 'R' || reversing) return 'stop_for_reverse';
    return null;
  }

  const api = Object.freeze({ DEFAULT_PROFILE, STATUSES, MAX_GEARS, parsePowertrain, compute, gearsFor, limitsFor, candidateGear, developmentFromTeeth, shiftRefusal });
  if (typeof module === 'object' && module && module.exports) module.exports = api;
  else root.BloboraTransmission = api;
})(typeof globalThis !== 'undefined' ? globalThis : this);
