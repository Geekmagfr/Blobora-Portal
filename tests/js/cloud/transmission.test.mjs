// CLD-24 — Tests du modèle de transmission (node --test, bibliothèque standard uniquement).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const T = require('../../../public/assets/js/cloud/transmission.js');
const racine = new URL('../../../', import.meta.url);
const lirePack = nom => JSON.parse(readFileSync(fileURLToPath(new URL(`modules/cloud/packs/peugeot-307-sw-gris-fer/${nom}`, racine)), 'utf8'));
const brut307 = lirePack('powertrain.json');
const analyse307 = T.parsePowertrain(brut307);
const p307 = analyse307.profile;
const copie = valeur => JSON.parse(JSON.stringify(valeur));

/** Fait glisser le curseur de vitesse en mode automatique, comme l'interface. */
const glisser = (profil, vitesses, rapport = 'N') => vitesses.map(speedKph => {
  const etat = T.compute(profil, { speedKph, gear: rapport, gearMode: 'auto' });
  rapport = etat.gear;
  return etat;
});

test('le pack 307 est valide, sans avertissement, et donne 5 rapports', () => {
  assert.equal(analyse307.ok, true, analyse307.error);
  assert.deepEqual(analyse307.warnings, []);
  assert.equal(p307.gears.length, 5);
  assert.deepEqual(T.gearsFor(p307), ['R', 'N', 1, 2, 3, 4, 5]);
  assert.deepEqual(T.limitsFor(p307), { speedKph: 220, rpm: 6000 });
  assert.equal(p307.idleRpm, 800);
  assert.equal(p307.cutoffRpm, 4800);
  assert.ok(Math.abs(p307.reverseKphPer1000Rpm - 9.17) < 0.01, "marche arrière 12 × 40 : 9,17 km/h à 1 000 tr/min");
  assert.deepEqual(p307.rpmThresholds, { greenFrom: 1000, yellowFrom: 3000, orangeFrom: 4000, redFrom: 4500, criticalFrom: 4800 });
});

test('les développements calculés depuis les dentures concordent avec la fiche à 1 % près', () => {
  const fiche = [8.85, 16.35, 26.62, 37.18, 46.35];
  p307.gears.forEach((d, i) => assert.ok(Math.abs(d - fiche[i]) / fiche[i] < 0.01, `rapport ${i + 1} : ${d}`));
});

test('vecteurs de la fiche technique : régime par rapport à ± 1 %', () => {
  const vecteurs = [[1, 35.4, 4000], [3, 106.5, 4000], [2, 40.9, 2500], [3, 46.6, 1750], [4, 93.0, 2500], [5, 130, 2805], [5, 80, 1725], [5, 90, 1940], [5, 110, 2375]];
  for (const [gear, speedKph, attendu] of vecteurs) {
    const etat = T.compute(p307, { speedKph, gear, gearMode: 'manual' });
    assert.ok(Math.abs(etat.rpm - attendu) / attendu <= 0.01, `${gear}e à ${speedKph} km/h : ${etat.rpm} au lieu de ${attendu}`);
  }
});

test('règle 1 : à l\'arrêt, point mort et ralenti', () => {
  assert.deepEqual(T.compute(p307, { speedKph: 0, gear: 3, gearMode: 'auto' }), { speedKph: 0, rpm: 800, gear: 'N', gearMode: 'auto', driveStatus: 'neutral' });
});

test('règle 2 : sous ≈ 7 km/h, 1re et embrayage patiné au ralenti', () => {
  const etat = T.compute(p307, { speedKph: 5, gear: 'N', gearMode: 'auto' });
  assert.equal(etat.gear, 1);
  assert.equal(etat.rpm, 800);
  assert.equal(etat.driveStatus, 'slipping');
});

test('règle 3 : repli sur la 1re entre 7 et 14 km/h, y compris depuis le point mort', () => {
  for (const speedKph of [8, 10, 14]) {
    const etat = T.compute(p307, { speedKph, gear: 'N', gearMode: 'auto' });
    assert.equal(etat.gear, 1, `${speedKph} km/h`);
    assert.equal(etat.driveStatus, 'coupled');
  }
});

test('règle 3 : seuils de la spécification en accélération (montée dès 1 600 tr/min)', () => {
  const etats = glisser(p307, Array.from({ length: 131 }, (_, i) => i));
  const rapportA = v => etats[v].gear;
  assert.equal(rapportA(0), 'N');
  assert.equal(rapportA(20), 1);
  assert.equal(rapportA(26), 1);
  assert.equal(rapportA(27), 2);
  assert.equal(rapportA(42), 2);
  assert.equal(rapportA(43), 3);
  assert.equal(rapportA(59), 3);
  assert.equal(rapportA(60), 4);
  assert.equal(rapportA(74), 4);
  assert.equal(rapportA(75), 5);
  assert.ok(Math.abs(etats[130].rpm - 2805) <= 28, `130 km/h : ${etats[130].rpm}`);
});

test('hystérésis : le rapport ne bascule pas autour du seuil, il descend sous 1 400 tr/min', () => {
  // En 3e à 45 km/h (1 690 tr/min) ; redescendre à 40 km/h garde la 3e (1 503 tr/min ≥ 1 400).
  let etat = T.compute(p307, { speedKph: 45, gear: 2, gearMode: 'auto' });
  assert.equal(etat.gear, 3);
  etat = T.compute(p307, { speedKph: 40, gear: etat.gear, gearMode: 'auto' });
  assert.equal(etat.gear, 3);
  etat = T.compute(p307, { speedKph: 44, gear: etat.gear, gearMode: 'auto' });
  assert.equal(etat.gear, 3);
  // 36 km/h en 3e : 1 352 tr/min < 1 400 → descente vers le candidat (2e).
  etat = T.compute(p307, { speedKph: 36, gear: 3, gearMode: 'auto' });
  assert.equal(etat.gear, 2);
  // Décélération jusqu'à 10 km/h : la descente s'arrête en 1re.
  etat = T.compute(p307, { speedKph: 10, gear: 2, gearMode: 'auto' });
  assert.equal(etat.gear, 1);
});

test('règle 4 : rapport imposé sous le ralenti → embrayage ; au-delà de la coupure → vitesse plafonnée', () => {
  const lent = T.compute(p307, { speedKph: 20, gear: 5, gearMode: 'manual' });
  assert.deepEqual([lent.gear, lent.rpm, lent.driveStatus, lent.gearMode], [5, 800, 'clutch', 'manual']);
  const rapide = T.compute(p307, { speedKph: 60, gear: 1, gearMode: 'manual' });
  assert.equal(rapide.driveStatus, 'cutoff');
  assert.equal(rapide.speedKph, 42);
  assert.ok(rapide.rpm <= 4800);
});

test('règle 5 : point mort en roulant → roue libre au ralenti', () => {
  assert.deepEqual(T.compute(p307, { speedKph: 70, gear: 'N', gearMode: 'manual' }), { speedKph: 70, rpm: 800, gear: 'N', gearMode: 'manual', driveStatus: 'neutral' });
});

test('règle 6 : marche arrière de la 307 calculée depuis les dentures 12 × 40, jusqu’à la coupure', () => {
  assert.ok(Math.abs(p307.reverseKphPer1000Rpm - 9.17) / 9.17 < 0.01);
  assert.equal(p307.reverseMaxKph, null, 'pas de plafond propre : la coupure limite');
  // Fiche RTA : 1 000 → 9,2 ; 1 750 → 16,0 ; 2 500 → 22,9 ; 4 000 → 36,7 km/h.
  for (const [vitesse, regime] of [[9.2, 1000], [16, 1750], [22.9, 2500], [36.7, 4000]]) {
    const etat = T.compute(p307, { speedKph: vitesse, gear: 'R', gearMode: 'manual' });
    assert.equal(etat.gear, 'R');
    assert.equal(etat.driveStatus, 'coupled');
    assert.ok(Math.abs(etat.rpm - regime) / regime < 0.01, `${vitesse} km/h : ${etat.rpm} tr/min`);
  }
  const manoeuvre = T.compute(p307, { speedKph: 5, gear: 'R', gearMode: 'manual' });
  assert.deepEqual([manoeuvre.rpm, manoeuvre.driveStatus], [800, 'slipping'], 'sous 7,3 km/h, embrayage patiné au ralenti');
  const coupure = T.compute(p307, { speedKph: 80, gear: 'R', gearMode: 'manual' });
  assert.equal(coupure.speedKph, 44);
  assert.equal(coupure.driveStatus, 'cutoff');
  assert.ok(coupure.rpm <= 4800);
  assert.deepEqual(T.compute(p307, { speedKph: 0, gear: 'R', gearMode: 'manual' }).driveStatus, 'clutch');
});

test('règle 6 : sans développement, marche arrière limitée à 25 km/h et régime inconnu', () => {
  const etat = T.compute(T.DEFAULT_PROFILE, { speedKph: 60, gear: 'R', gearMode: 'manual' });
  assert.equal(etat.speedKph, 25);
  assert.equal(etat.rpm, null, 'régime inconnu, jamais 0');
  const plafonne = T.parsePowertrain({ ...copie(brut307), simulation: { ...copie(brut307.simulation), reverseMaxKph: 20 } }).profile;
  assert.equal(T.compute(plafonne, { speedKph: 30, gear: 'R', gearMode: 'manual' }).speedKph, 20, 'plafond déclaré par le pack respecté');
});

test('marche arrière : denture et écart avec la valeur déclarée contrôlés', () => {
  const ecart = T.parsePowertrain({ ...copie(brut307), transmission: { ...copie(brut307.transmission), reverse: { teeth: [12, 40], kphPer1000Rpm: 10 } } });
  assert.ok(ecart.ok);
  assert.ok(ecart.warnings.some(w => w.startsWith('Marche arrière')));
  const declare = T.parsePowertrain({ ...copie(brut307), transmission: { ...copie(brut307.transmission), reverse: { kphPer1000Rpm: 8 } } });
  assert.equal(T.compute(declare.profile, { speedKph: 16, gear: 'R', gearMode: 'manual' }).rpm, 2000);
  for (const reverse of [{ teeth: [12] }, { teeth: [12, 0] }, { kphPer1000Rpm: 500 }, { teeth: [12, 40], idlerTeeth: -1 }]) {
    assert.equal(T.parsePowertrain({ ...copie(brut307), transmission: { ...copie(brut307.transmission), reverse } }).ok, false, JSON.stringify(reverse));
  }
});

test('règle 8 : marche arrière non synchronisée, engagée ou quittée seulement à l’arrêt', () => {
  const refus = (from, to, speedKph, reversing = false) => T.shiftRefusal({ from, to, speedKph, reversing });
  assert.equal(refus('N', 'R', 0), null);
  assert.equal(refus(3, 'R', 0), null);
  assert.equal(refus(3, 'R', 30), 'stop_for_reverse');
  assert.equal(refus('N', 'R', 5), 'stop_for_reverse');
  assert.equal(refus('R', 1, 10, true), 'stop_for_reverse');
  assert.equal(refus('R', 'auto', 10, true), 'stop_for_reverse');
  assert.equal(refus('R', 'N', 10, true), null, 'le point mort reste accessible');
  assert.equal(refus('N', 2, 10, true), 'stop_for_reverse', 'au point mort en reculant, pas de rapport avant');
  assert.equal(refus('N', 2, 10, false), null);
  assert.equal(refus('R', 1, 0), null);
  assert.equal(refus(2, 4, 80), null, 'les rapports avant restent libres');
});

test('règle 7 : la vitesse est bornée par la graduation du compteur', () => {
  assert.equal(T.compute(p307, { speedKph: 300, gear: 5, gearMode: 'auto' }).speedKph, 220);
  const r210 = T.compute(p307, { speedKph: 210, gear: 5, gearMode: 'auto' });
  assert.equal(r210.driveStatus, 'coupled');
  assert.ok(Math.abs(r210.rpm - 4531) <= 45, `210 km/h : ${r210.rpm}`);
});

test('profil par défaut : 6 rapports synthétiques, 220 km/h, 6 000 tr/min', () => {
  const p = T.DEFAULT_PROFILE;
  assert.equal(p.synthetic, true);
  assert.deepEqual(T.gearsFor(p), ['R', 'N', 1, 2, 3, 4, 5, 6]);
  assert.deepEqual(T.limitsFor(p), { speedKph: 220, rpm: 6000 });
  assert.equal(glisser(p, [0, 50, 100, 150, 220]).at(-1).gear, 6);
});

test('un pack de test à 210 km/h et 4 rapports adapte les limites et masque les rapports absents', () => {
  const brut = copie(brut307);
  brut.transmission.gears = brut.transmission.gears.slice(0, 4);
  brut.instruments.speedometerMaxKph = 210;
  const { ok, profile } = T.parsePowertrain(brut);
  assert.equal(ok, true);
  assert.deepEqual(T.gearsFor(profile), ['R', 'N', 1, 2, 3, 4]);
  assert.equal(T.limitsFor(profile).speedKph, 210);
  assert.equal(T.compute(profile, { speedKph: 150, gear: 4, gearMode: 'auto' }).gear, 4);
});

test('repli sur kphPer1000Rpm sans dentures ; écart > 1 % signalé', () => {
  const sansDentures = copie(brut307);
  delete sansDentures.tyres;
  const a = T.parsePowertrain(sansDentures);
  assert.equal(a.ok, true);
  assert.deepEqual([...a.profile.gears], [8.85, 16.35, 26.62, 37.18, 46.35]);
  const ecart = copie(brut307);
  ecart.transmission.gears[4].kphPer1000Rpm = 49;
  const b = T.parsePowertrain(ecart);
  assert.equal(b.ok, true);
  assert.equal(b.warnings.length, 1);
});

test('powertrain.json invalides refusés avec un message', () => {
  const cas = {
    'format absent': { ...copie(brut307), format: 2 },
    'aucun rapport': { ...copie(brut307), transmission: { gears: [] } },
    'neuf rapports': { ...copie(brut307), transmission: { gears: Array.from({ length: 9 }, (_, i) => ({ gear: i + 1, kphPer1000Rpm: 8 + i * 5 })) } },
    'trou de numérotation': { ...copie(brut307), transmission: { gears: [{ gear: 1, kphPer1000Rpm: 9 }, { gear: 3, kphPer1000Rpm: 20 }] } },
    'développement non croissant': { format: 1, transmission: { gears: [{ gear: 1, kphPer1000Rpm: 20 }, { gear: 2, kphPer1000Rpm: 10 }] } },
    'développement inconnu': { format: 1, transmission: { gears: [{ gear: 1, kphPer1000Rpm: null }] } },
    'denture invalide': { ...copie(brut307), transmission: { ...copie(brut307.transmission), gears: [{ gear: 1, teeth: [0, 38] }] } },
    'coupure au-delà du compte-tours': { ...copie(brut307), engine: { idleRpm: 800, cutoffRpm: 7000 } },
    'ralenti au-dessus de la coupure': { ...copie(brut307), engine: { idleRpm: 1400, cutoffRpm: 1200 } },
    'compteur hors bornes': { ...copie(brut307), instruments: { speedometerMaxKph: 900 } },
    'seuils de passage inversés': { ...copie(brut307), simulation: { autoShift: { upshiftMinRpm: 1400, downshiftBelowRpm: 1600 } } },
    'texte au lieu de nombre': { ...copie(brut307), engine: { idleRpm: '800' } },
    'pas un objet': [1, 2],
  };
  for (const [nom, brut] of Object.entries(cas)) {
    const resultat = T.parsePowertrain(brut);
    assert.equal(resultat.ok, false, nom);
    assert.match(resultat.error, /powertrain\.json/, nom);
  }
});

test('seuils du compte-tours invalides : ignorés avec avertissement, le pack reste utilisable', () => {
  const brut = copie(brut307);
  brut.simulation.rpmThresholds = { greenFrom: 3000, yellowFrom: 1000, orangeFrom: 4000, redFrom: 4500, criticalFrom: 4800 };
  const resultat = T.parsePowertrain(brut);
  assert.equal(resultat.ok, true);
  assert.equal(resultat.profile.rpmThresholds, null);
  assert.equal(resultat.warnings.length, 1);
});

test('vehicle.json de référence : JSON objet sans VIN', () => {
  const vehicule = lirePack('vehicle.json');
  assert.equal(vehicule.format, 1);
  assert.equal(JSON.stringify(vehicule).toLowerCase().includes('vin"'), false);
});
