// SCO-10, SCO-11 — moteur du calcul mental (`node --test tests/js`).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { NIVEAUX, COMPETENCES, competencesDe, creerSerie, creerQuestions, creerChoix, ecrireNombre, decimales, lireReponse, palier, couleurDuTemps, tempsEcoule } = require('../../../public/assets/js/sco/calcul-mental-moteur.js');
const textes = (questions) => questions.map((q) => q.texte);

/** Hasard reproductible (mulberry32). */
const hasard = (graine) => () => {
  graine = (graine + 0x6d2b79f5) | 0;
  let t = Math.imul(graine ^ (graine >>> 15), 1 | graine);
  t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
  return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};

const OPERATIONS = ['addition', 'soustraction', 'multiplication', 'division'];
const MOTS = { double: 'Double de', moitie: 'Moitié de' };
const lire = (texte) => Number(texte.replace(/\s/g, '').replace(',', '.'));

/** Recalcule le nombre cherché à partir de la seule question affichée, sans passer par le moteur. */
const calculer = ({ texte }) => {
  const proche = (x) => Math.round(x * 1e6) / 1e6;
  let m = texte.match(/^(Double|Moitié) de (.+) = \?$/);
  if (m) {
    return m[1] === 'Double' ? lire(m[2]) * 2 : lire(m[2]) / 2;
  }
  m = texte.match(/^(.+) ([+×]) \? = (.+)$/);
  if (m) {
    return m[2] === '+' ? lire(m[3]) - lire(m[1]) : lire(m[3]) / lire(m[1]);
  }
  m = texte.match(/^(.+) ([+−×÷]) (.+) = \?$/);
  assert.ok(m, `question illisible : ${texte}`);
  const [a, b] = [lire(m[1]), lire(m[3])];
  return proche({ '+': a + b, '−': a - b, '×': a * b, '÷': a / b }[m[2]]);
};
const nombres = (texte) => (texte.match(/\d[\d\u202f]*(?:,\d+)?/g) ?? []).map(lire);

test('une table dans l’ordre va de 0 à 10', () => {
  const serie = creerQuestions({ tables: [6], ordre: 'ordre' });
  assert.equal(serie.length, 11);
  assert.equal(serie[0].texte, '0 × 6 = ?');
  assert.equal(serie[10].texte, '10 × 6 = ?');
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
    assert.ok(serie.every((q) => / × [29] = \?$/.test(q.texte) && calculer(q) === q.resultat));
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

test('chaque compétence : résultat juste, positif, écrit avec 4 choix différents', () => {
  for (const [cle, [operation, creer]] of Object.entries(COMPETENCES)) {
    assert.ok(OPERATIONS.includes(operation), cle);
    for (let graine = 0; graine < 1500; graine += 1) {
      const h = hasard(graine);
      const q = creer(h, MOTS);
      const ou = `${cle} : ${q.texte}`;
      assert.equal(q.texte.split('?').length, 2, ou);
      assert.equal(calculer(q), q.resultat, ou);
      assert.ok(q.resultat >= 0 && decimales(q.resultat) <= 5, ou);
      assert.equal(q.solution, q.texte.replace('?', ecrireNombre(q.resultat)), ou);
      assert.equal(lireReponse(ecrireNombre(q.resultat)), q.resultat, ou);
      const choix = creerChoix(q, h);
      assert.equal(new Set(choix.map(ecrireNombre)).size, 4, ou);
      assert.equal(choix.filter((c) => c === q.resultat).length, 1, ou);
      assert.ok(choix.every((c) => c >= 0 && lireReponse(ecrireNombre(c)) === c), ou);
    }
  }
});

test('chaque classe travaille les quatre opérations et reste dans ses nombres', () => {
  const plafonds = { cp: 100, ce1: 1000, ce2: 10000 };
  assert.deepEqual(Object.keys(NIVEAUX), ['cp', 'ce1', 'ce2', 'cm1', 'cm2', 'sixieme']);
  const utilisees = new Set();
  for (const [niveau, { competences, secondes }] of Object.entries(NIVEAUX)) {
    assert.ok([5, 10, 15, 20, 30].includes(secondes), niveau);
    competences.forEach((c) => utilisees.add(c));
    for (const operation of OPERATIONS) {
      assert.ok(competencesDe(niveau, [operation]).length >= (niveau === 'cp' ? 1 : 2), `${niveau} ${operation}`);
      for (let graine = 0; graine < 60; graine += 1) {
        for (const q of creerSerie({ niveau, operations: [operation], nombre: 30, mots: MOTS }, hasard(graine))) {
          const tous = [...nombres(q.texte), q.resultat];
          if (plafonds[niveau]) {
            assert.ok(tous.every((x) => x <= plafonds[niveau] && Number.isInteger(x)), `${niveau} : ${q.texte}`);
          }
          if (['cp', 'ce1'].includes(niveau)) {
            assert.ok(!q.texte.includes('÷'), `le signe ÷ arrive au CE2 : ${q.texte}`);
          }
        }
      }
    }
  }
  assert.deepEqual([...utilisees].sort(), Object.keys(COMPETENCES).sort(), 'aucune compétence oubliée');
});

test('un exercice de classe : nombre demandé, opérations à parts égales, jamais deux fois de suite', () => {
  for (const niveau of Object.keys(NIVEAUX)) {
    for (let graine = 0; graine < 40; graine += 1) {
      const serie = creerSerie({ niveau, operations: ['addition', 'soustraction'], nombre: 20, mots: MOTS }, hasard(graine));
      assert.equal(serie.length, 20);
      assert.equal(serie.filter((q) => q.texte.includes('+')).length, 10, niveau);
      const court = creerSerie({ niveau, operations: ['multiplication'], nombre: 50, mots: MOTS }, hasard(graine));
      assert.equal(court.length, 50);
      assert.ok(court.every((q, i) => i === 0 || q.texte !== court[i - 1].texte), niveau);
    }
  }
});

test('tables au choix : les quatre opérations, sans division par zéro', () => {
  const attendus = { addition: '3 + 7 = ?', soustraction: '10 − 7 = ?', multiplication: '3 × 7 = ?', division: '21 ÷ 7 = ?' };
  for (const operation of OPERATIONS) {
    const serie = creerQuestions({ operations: [operation], tables: [7] });
    assert.equal(serie.length, 11);
    assert.equal(serie[3].texte, attendus[operation]);
    serie.forEach((q) => assert.equal(calculer(q), q.resultat, q.texte));
  }
  const melange = creerQuestions({ operations: OPERATIONS, tables: [7], nombre: 30 }, hasard(3));
  assert.equal(new Set(textes(melange)).size, 30);
});

test('tables au choix : opérations à parts égales, même dans un exercice court', () => {
  const signe = (q) => q.texte.match(/ ([+−×÷]) /)[1];
  for (const [operations, tables, nombre] of [[['addition', 'division'], [7], 10], [['addition', 'soustraction', 'multiplication'], [2, 5], 20], [OPERATIONS, [3], 50]]) {
    for (let graine = 0; graine < 200; graine += 1) {
      const serie = creerQuestions({ operations, tables, nombre }, hasard(graine));
      assert.equal(serie.length, nombre);
      const comptes = Object.values(Object.groupBy(serie, signe)).map((liste) => liste.length);
      assert.equal(comptes.length, operations.length);
      assert.ok(Math.max(...comptes) - Math.min(...comptes) <= 1, `${operations} : ${comptes}`);
      assert.ok(serie.every((q, i) => i === 0 || q.texte !== serie[i - 1].texte));
      for (const liste of Object.values(Object.groupBy(serie, signe))) {
        const tour = liste.slice(0, 11 * tables.length);
        assert.equal(new Set(textes(tour)).size, tour.length, 'tous les calculs passent avant qu’un seul revienne');
      }
    }
  }
});

test('les nombres s’écrivent à la française', () => {
  assert.equal(ecrireNombre(0.35), '0,35');
  assert.equal(ecrireNombre(1000), '1\u202f000');
  assert.equal(ecrireNombre(1234567), '1\u202f234\u202f567');
  assert.equal(ecrireNombre(1234.5678), '1\u202f234,5678');
});

test('la bonne réponse du QCM n’est pas toujours à la même place', () => {
  const [q] = creerQuestions({ tables: [6] }).slice(7);
  const places = new Set(Array.from({ length: 60 }, (_, g) => creerChoix(q, hasard(g)).indexOf(42)));
  assert.equal(places.size, 4);
});

test('une réponse est un nombre positif, entier ou décimal', () => {
  assert.equal(lireReponse(' 42 '), 42);
  assert.equal(lireReponse('0'), 0);
  assert.equal(lireReponse('4,2'), 4.2);
  assert.equal(lireReponse('4.20'), 4.2);
  assert.equal(lireReponse('12 345'), 12345);
  for (const texte of ['', ' ', '-4', '4,', ',5', '1,2,3', '1e2', 'abc', '123456789']) {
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
