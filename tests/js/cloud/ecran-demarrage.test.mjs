// CLD-27 — aperçu de l'écran de démarrage (`node --test tests/js`).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { deflateRawSync } from 'node:zlib';

const require = createRequire(import.meta.url);
const ecran = require('../../../public/assets/cloud/launcher-prototype/ecran-demarrage.js');

/** Petit ZIP de test : une entrée sur deux est compressée. */
const zip = fichiers => {
  const locaux = [];
  const repertoire = [];
  let position = 0;
  Object.entries(fichiers).forEach(([nom, contenu], index) => {
    const brut = Buffer.from(contenu);
    const methode = index % 2 ? 0 : 8;
    const donnees = methode ? deflateRawSync(brut) : brut;
    const nomOctets = Buffer.from(nom);
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0); local.writeUInt16LE(methode, 8); local.writeUInt16LE(nomOctets.length, 26);
    const central = Buffer.alloc(46);
    central.writeUInt32LE(0x02014b50, 0); central.writeUInt16LE(methode, 10);
    central.writeUInt32LE(donnees.length, 20); central.writeUInt32LE(brut.length, 24);
    central.writeUInt16LE(nomOctets.length, 28); central.writeUInt32LE(position, 42);
    locaux.push(local, nomOctets, donnees);
    repertoire.push(central, nomOctets);
    position += 30 + nomOctets.length + donnees.length;
  });
  const central = Buffer.concat(repertoire);
  const fin = Buffer.alloc(22);
  fin.writeUInt32LE(0x06054b50, 0); fin.writeUInt16LE(Object.keys(fichiers).length, 10);
  fin.writeUInt32LE(central.length, 12); fin.writeUInt32LE(position, 16);
  return new Blob([...locaux, central, fin]);
};

test('les étapes se suivent dans l’ordre, dans les deux langues', () => {
  assert.deepEqual([0, 699, 700, 1500, 2500, 9000].map(ms => ecran.etapeA(ms).fr),
    ['Démarrage', 'Démarrage', 'Préparation de l’affichage', 'Chargement de l’accueil', 'Accueil chargé', 'Accueil chargé']);
  for (const etape of ecran.ETAPES) assert.ok(etape.en && etape.debutMs < ecran.DUREE_MS);
});

test('l’écran attend la page, mais jamais plus de dix secondes', () => {
  assert.equal(ecran.estFini(ecran.DUREE_MS - 1, true), false);
  assert.equal(ecran.estFini(ecran.DUREE_MS, true), true);
  assert.equal(ecran.estFini(ecran.DUREE_MS, false), false);
  assert.equal(ecran.estFini(ecran.LIMITE_MS, false), true);
});

test('le détail annonce le logo affiché et le véhicule', () => {
  assert.equal(ecran.texteDetail('choisi', 'Peugeot 307 SW', 'fr'), 'Logo : logo de marque choisi · Véhicule : Peugeot 307 SW');
  assert.equal(ecran.texteDetail('blobora', '', 'en'), 'Logo: Blobora');
});

test('le logo et le véhicule sont lus dans le pack', async () => {
  const pack = await ecran.lirePack(zip({
    'pack.json': JSON.stringify({ name: 'Nom du pack' }), '__MACOSX/img/logo.png': 'ressource macOS', 'vehicle.json': JSON.stringify({ brand: 'Peugeot', model: '307 SW' }),
    'img/car/hero_00.webp': 'image', 'img/manufacturer-logo.webp': 'contenu du logo'
  }));
  assert.equal(pack.vehicule, 'Peugeot 307 SW');
  assert.equal(pack.logo.type, 'image/webp');
  assert.equal(await pack.logo.text(), 'contenu du logo');
});

test('un pack sans logo ni fiche véhicule garde son nom', async () => {
  const pack = await ecran.lirePack(zip({ 'pack.json': JSON.stringify({ name: 'Peugeot 307 SW - Phase 1' }) }));
  assert.deepEqual(pack, { vehicule: 'Peugeot 307 SW - Phase 1', logo: null });
});

test('une archive invalide est refusée', async () => {
  await assert.rejects(ecran.lirePack(new Blob(['pas un zip'])));
});
