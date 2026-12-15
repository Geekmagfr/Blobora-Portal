// CLD-28 — parcours d'apprentissage du Launcher (`node --test tests/js`).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { etapesPour, creerParcours, lireNombre, releverValeur, lireEtat, REPOS_MS, STABLE_MS, AIDE_MS } = require('../../../public/assets/cloud/launcher-prototype/apprentissage.js');

const faire = (parcours, depart) => {
  let t = depart;
  ['ouvrir', 'fermer'].forEach(phase => {
    assert.equal(parcours.phase, phase);
    parcours.observer(parcours.cle, phase === 'ouvrir', t);
    parcours.avancer(t + STABLE_MS - 1);
    assert.equal(parcours.phase, phase, 'attend une valeur stable');
    t += STABLE_MS;
    parcours.avancer(t);
  });
  return t;
};

test('six étapes pour 3 portes, huit pour 5 portes', () => {
  assert.equal(etapesPour(3).length, 6);
  assert.equal(etapesPour(5).length, 8);
});

test('le repos précède la première étape et chaque élément est ouvert puis refermé', () => {
  const parcours = creerParcours(3, 0);
  parcours.avancer(REPOS_MS - 1);
  assert.equal(parcours.phase, 'repos');
  parcours.avancer(REPOS_MS);
  let t = REPOS_MS;
  while (parcours.phase !== 'fini') t = faire(parcours, t);
  assert.deepEqual(parcours.reconnus, etapesPour(3));
});

test('un élément confirmé sans détection ou passé n’est pas reconnu', () => {
  const parcours = creerParcours(3, 0);
  parcours.avancer(REPOS_MS);
  parcours.observer('trunk', true, REPOS_MS);
  parcours.avancer(REPOS_MS + STABLE_MS);
  assert.equal(parcours.phase, 'ouvrir', 'un autre élément ne compte pas');
  assert.equal(parcours.aideUtile(REPOS_MS + AIDE_MS), true);
  parcours.confirmer(20000); parcours.confirmer(21000);
  assert.equal(parcours.cle, 'fr');
  while (parcours.phase !== 'fini') parcours.passer(22000);
  assert.deepEqual(parcours.reconnus, []);
});

test('une valeur est confirmée par un second relevé différent, ou par un kilométrage exact', () => {
  const premier = releverValeur('outside', 12);
  assert.equal(premier.etat, 'probable');
  assert.equal(releverValeur('outside', 12, premier).etat, 'probable');
  assert.equal(releverValeur('outside', 8, premier).etat, 'trouve');
  assert.equal(releverValeur('odo', 184532).etat, 'trouve');
});

test('nombres saisis et stockage invalide', () => {
  assert.equal(lireNombre('184 532'), 184532);
  assert.equal(lireNombre('-3,5'), -3.5);
  assert.equal(lireNombre('12 km'), null);
  assert.deepEqual(lireEtat('{'), { portes: [], valeurs: {}, application: null });
  assert.deepEqual(lireEtat('{"valeurs":{"outside":{"etat":"probable","valeur":999}}}').valeurs, {}, 'hors bornes');
  assert.deepEqual(lireEtat('{"portes":["fl","x"],"valeurs":{"odo":{"etat":"faux","valeur":1}},"application":"3"}'), { portes: ['fl'], valeurs: {}, application: null });
});

test('CLD-29: translations cover every signal and field with identical stable IDs', () => {
  const { ELEMENTS, VALEURS, traduire } = require('../../../public/assets/cloud/launcher-prototype/apprentissage.js');
  for (const element of Object.values(ELEMENTS)) {
    for (const name of [element.nom, element.ouvrir, element.fermer]) {
      assert.notEqual(traduire(name, 'en'), name);
      assert.equal(traduire(name, 'fr'), name);
    }
  }
  for (const {nom} of Object.values(VALEURS)) assert.notEqual(traduire(nom,'en'), nom);
  assert.equal(traduire('tr/min','en'),'rpm');
});
