// CLD-25 — cycles de démo de la galerie des widgets (`node --test tests/js`).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const demo = require('../../../public/assets/js/cloud/demo-widgets.js');

const echantillons = (type, options = {}, dureeMs = 120000, pasMs = 50) => {
  const valeurs = [];
  for (let t = 0; t <= dureeMs; t += pasMs) valeurs.push(demo.etat(type, t, options));
  return valeurs;
};

test('la galerie décrit les onze widgets du sélecteur, chacun dans une catégorie connue', () => {
  assert.deepEqual(demo.types(), ['speed', 'rpm', 'fuel', 'temperature', 'odometer', 'trip', 'vehicle', 'brand', 'carModel', 'oel', 'vumeter']);
  for (const widget of demo.WIDGETS) assert.ok(['vehicle', 'identity', 'audio', 'misc'].includes(widget.categorie), widget.type);
});

test('un widget inconnu est refusé', () => {
  assert.throws(() => demo.etat('radar', 0), RangeError);
});

test('chaque état est un snapshot simulé', () => {
  for (const type of demo.types()) assert.equal(demo.etat(type, 1234).state.origin, 'SIMULATED');
});

test('la vitesse va de 0 au maximum, revient à 0 puis marque une pause de 2 s', () => {
  const valeurs = echantillons('speed', {}, demo.dureeCycle('speed', 0)).map(e => e.state.speedKph);
  assert.equal(valeurs[0], 0);
  assert.ok(Math.max(...valeurs) >= 198, 'atteint au moins 90 % du maximum');
  assert.ok(valeurs.every(v => v >= 0 && v <= demo.LIMITES.speedKph));
  const fin = demo.dureeCycle('speed', 0);
  for (let t = fin - 2000; t < fin; t += 100) assert.equal(demo.etat('speed', t).state.speedKph, 0);
});

test('les cycles bouclent : le cycle suivant repart de sa valeur initiale', () => {
  const fin = demo.dureeCycle('speed', 0);
  assert.equal(demo.etat('speed', fin).state.speedKph, 0);
  assert.equal(demo.etat('rpm', demo.dureeCycle('rpm', 0)).state.rpm, 800);
  assert.equal(demo.etat('fuel', demo.dureeCycle('fuel', 0)).state.fuelPercent, 100);
});

test('le compte-tours traverse ses seuils et atteint la zone critique (5 200 tr/min)', () => {
  for (let n = 0; n < 20; n += 1) {
    const graine = n + 1;
    const valeurs = echantillons('rpm', { graine }, demo.dureeCycle('rpm', 0, graine), 20).map(e => e.state.rpm);
    assert.ok(Math.min(...valeurs) >= 800);
    assert.ok(Math.max(...valeurs) >= 5200, `graine ${graine}`);
    assert.ok(Math.max(...valeurs) <= demo.LIMITES.rpm);
  }
});

test('la température passe sous 3 °C pour déclencher l’alerte verglas', () => {
  const valeurs = echantillons('temperature').map(e => e.state.exteriorTempC);
  assert.ok(Math.min(...valeurs) <= 3);
  assert.ok(Math.max(...valeurs) <= 12.1);
});

test('le carburant baisse puis refait le plein instantanément', () => {
  const valeurs = echantillons('fuel').map(e => e.state.fuelPercent);
  assert.ok(valeurs.every(v => v >= 0 && v <= 100));
  const saut = valeurs.findIndex((v, i) => i > 0 && v - valeurs[i - 1] > 50);
  assert.ok(saut > 0, 'retour à 100 % en un pas');
});

test('les kilométrages défilent et le trajet repasse à 0', () => {
  assert.equal(demo.etat('odometer', 1000).state.odometerKm - demo.etat('odometer', 0).state.odometerKm, 2);
  const trajets = echantillons('trip').map(e => e.state.tripKm);
  assert.ok(Math.max(...trajets) > 20);
  assert.ok(trajets.slice(1).some((v, i) => v === 0 && trajets[i] > 20));
});

test('la variation reste dans ± 10 % et dépend de la graine', () => {
  const base = 4000 + 3000 + 2000;
  for (let n = 0; n < 50; n += 1) {
    const duree = demo.dureeCycle('speed', n, 7);
    assert.ok(duree >= 2000 + 7000 * 0.9 - 1e-6 && duree <= 2000 + 7000 * 1.1 + 1e-6, `cycle ${n}`);
  }
  assert.notEqual(demo.dureeCycle('speed', 0, 1), demo.dureeCycle('speed', 0, 2));
  assert.equal(demo.dureeCycle('speed', 3, 5), demo.dureeCycle('speed', 3, 5));
  assert.ok(base > 0);
});

test('mouvement réduit : les valeurs changent par paliers de 2 s', () => {
  const valeurs = echantillons('speed', { reduit: true }, 20000, 100).map(e => e.state.speedKph);
  for (let i = 1; i < valeurs.length; i += 1) {
    if (i % 20 !== 0) assert.equal(valeurs[i], valeurs[i - 1], `t = ${i * 100} ms`);
  }
});

test('la Voiture roule puis ouvre ses six ouvrants un par un', () => {
  const duree = demo.dureeCycle('carModel', 0);
  const etats = echantillons('carModel', {}, duree - 1, 100);
  assert.ok(Math.max(...etats.map(e => e.state.speedKph)) >= 80);
  const ouverts = new Set();
  for (const e of etats) {
    const portes = Object.entries(e.doors).filter(([, ouvert]) => ouvert).map(([porte]) => porte);
    assert.ok(portes.length <= 1, 'un ouvrant à la fois');
    portes.forEach(porte => ouverts.add(porte));
    if (portes.length) assert.equal(e.state.speedKph, 0, 'ouvrants à l’arrêt');
  }
  assert.deepEqual([...ouverts].sort(), [...demo.PORTES].sort());
});

test('Animation Pioneer : clip suivant toutes les 5 s', () => {
  assert.equal(demo.etat('oel', 4999).oelStep, 0);
  assert.equal(demo.etat('oel', 5000).oelStep, 1);
});

test('vu-mètre : niveaux fictifs gauche et droite bornés, au rythme d’un battement par demi-seconde', () => {
  const etats = echantillons('vumeter', {}, 10000, 25);
  for (const e of etats) {
    assert.equal(e.vuLevels.length, 2);
    for (const canal of e.vuLevels) {
      assert.ok(canal.rms >= -96 && canal.rms <= 0);
      assert.ok(canal.peak >= canal.rms && canal.peak <= 0);
    }
  }
  assert.ok(etats.some(e => e.vuLevels[0].rms !== e.vuLevels[1].rms), 'canaux distincts');
  assert.ok(demo.etat('vumeter', 0).vuLevels[0].rms > demo.etat('vumeter', 450).vuLevels[0].rms, 'décroissance après le battement');
});

test('Marque / Modèle affiche une identité d’exemple ; le logo n’a pas de cycle', () => {
  assert.deepEqual(demo.etat('vehicle', 0).state.vehiclePack, { brand: 'Blobora', model: 'Démo' });
  assert.deepEqual(Object.keys(demo.etat('brand', 5000)), ['state']);
});
