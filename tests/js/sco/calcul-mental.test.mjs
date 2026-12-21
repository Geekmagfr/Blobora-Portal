// SCO-10 — moteur du calcul mental (`node --test tests/js`).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { creerQuestions, creerChoix, lireReponse, palier, couleurDuTemps, tempsEcoule } = require('../../../public/assets/js/sco/calcul-mental-moteur.js');
const textes = (questions) => questions.map((q) => q.texte);

/** Hasard reproductible (mulberry32). */
const hasard = (graine) => () => {
  graine = (graine + 0x6d2b79f5) | 0;
  let t = Math.imul(graine ^ (graine >>> 15), 1 | graine);
  t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
  return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};

test('une table dans l’ordre va de 0 à 10', () => {
  const serie = creerQuestions({ tables: [6], ordre: 'ordre' });
  assert.equal(serie.length, 11);
  assert.equal(serie[0].texte, '0 × 6');
  assert.equal(serie[10].texte, '10 × 6');
  assert.deepEqual(serie.map((q) => q.resultat), [0, 6, 12, 18, 24, 30, 36, 42, 48, 54, 60]);
});

test('une table au hasard garde ses 11 opérations, une fois chacune', () => {
  const ordre = textes(creerQuestions({ tables: [7], ordre: 'ordre' }));
  const serie = textes(creerQuestions({ tables: [7], ordre: 'aleatoire' }, hasard(1)));
  assert.notDeepEqual(serie, ordre);
  assert.deepEqual([...serie].sort(), [...ordre].sort());
});

test('plusieurs tables : nombre demandé, tables choisies, pas de répétition avant épuisement ni à la suite', () => {
  for (let graine = 0; graine < 200; graine += 1) {
    const serie = creerQuestions({ tables: [2, 9], nombre: 50 }, hasard(graine));
    assert.equal(serie.length, 50);
    assert.ok(serie.every((q) => [2, 9].includes(q.table) && q.resultat === q.a * q.table));
    assert.equal(new Set(textes(serie.slice(0, 22))).size, 22);
    assert.ok(serie.every((q, i) => i === 0 || q.texte !== serie[i - 1].texte));
  }
  assert.equal(creerQuestions({ tables: [2, 3], nombre: 10 }).length, 10);
});

test('le QCM propose toujours 4 réponses différentes et positives, dont une seule bonne', () => {
  for (let table = 1; table <= 10; table += 1) {
    for (const q of creerQuestions({ tables: [table] })) {
      for (let graine = 0; graine < 20; graine += 1) {
        const choix = creerChoix(q, hasard(graine));
        assert.equal(choix.length, 4, q.texte);
        assert.equal(new Set(choix).size, 4, q.texte);
        assert.equal(choix.filter((c) => c === q.resultat).length, 1, q.texte);
        assert.ok(choix.every((c) => Number.isInteger(c) && c >= 0), q.texte);
      }
    }
  }
});

test('la bonne réponse du QCM n’est pas toujours à la même place', () => {
  const [q] = creerQuestions({ tables: [6] }).slice(7);
  const places = new Set(Array.from({ length: 60 }, (_, g) => creerChoix(q, hasard(g)).indexOf(42)));
  assert.equal(places.size, 4);
});

test('seul un nombre entier est une réponse', () => {
  assert.equal(lireReponse(' 42 '), 42);
  assert.equal(lireReponse('0'), 0);
  for (const texte of ['', ' ', '-4', '4,2', '1e2', 'abc', '12345']) {
    assert.equal(lireReponse(texte), null, texte);
  }
});

test('paliers du score : 80 % et 50 % compris', () => {
  assert.equal(palier(10, 10), 'reussite');
  assert.equal(palier(8, 10), 'reussite');
  assert.equal(palier(8, 11), 'ecrit');
  assert.equal(palier(5, 10), 'ecrit');
  assert.equal(palier(5, 11), 'try_again');
  assert.equal(palier(0, 1), 'try_again');
});

test('la barre du temps va du violet au jaune', () => {
  assert.equal(couleurDuTemps(1), 'rgb(139, 92, 246)');
  assert.equal(couleurDuTemps(0), 'rgb(250, 204, 21)');
  assert.equal(couleurDuTemps(-1), couleurDuTemps(0));
  assert.match(couleurDuTemps(0.5), /^rgb\(\d+, \d+, \d+\)$/);
});

test('le temps passé page cachée ou en veille n’est pas décompté', () => {
  assert.equal(tempsEcoule(104, false, 100), 104);
  assert.equal(tempsEcoule(800, true, 100), 0);
  assert.equal(tempsEcoule(60000, true, 100), 0);
  assert.equal(tempsEcoule(60000, false, 100), 100, 'veille sans signal de la page');
});
