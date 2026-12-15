// Blobora Portal (CLD-20) — source locale des clips du widget Animation Pioneer.
// Les clips .lkd ne sont pas distribués par Portal (licence non déterminée) : chaque
// utilisateur importe les siens. Ils restent dans le stockage IndexedDB de ce navigateur
// et ne sont jamais envoyés au serveur.
(() => {
  'use strict';

  const DATABASE = 'blobora-cloud-oel-clips';
  const STORE = 'clips';
  const MAX_CLIPS = 100;
  const MAX_BYTES = 16 * 1024 * 1024;
  const SIGNATURE = [0x7a, 0x4c, 0x4b, 0x44];

  const openDatabase = () => new Promise((resolve, reject) => {
    const request = indexedDB.open(DATABASE, 1);
    request.onupgradeneeded = () => { if (!request.result.objectStoreNames.contains(STORE)) request.result.createObjectStore(STORE); };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error || new Error('Stockage local indisponible.'));
  });
  const run = async (mode, action) => {
    const database = await openDatabase();
    try {
      return await new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE, mode);
        const result = action(transaction.objectStore(STORE));
        transaction.oncomplete = () => resolve(result?.result);
        transaction.onerror = () => reject(transaction.error || new Error('Stockage local indisponible.'));
        transaction.onabort = () => reject(transaction.error || new Error('Opération locale interrompue.'));
      });
    } finally { database.close(); }
  };
  const safeName = name => {
    const base = String(name).replace(/\.lkd$/i, '').replace(/[^a-zA-Z0-9_.-]+/g, '_').replace(/^[._-]+/, '').slice(0, 80);
    return base ? `${base}.lkd` : null;
  };
  const hasSignature = async file => {
    const head = new Uint8Array(await file.slice(0, 4).arrayBuffer());
    return SIGNATURE.every((byte, index) => head[index] === byte);
  };

  async function importFiles(files) {
    const existing = new Set(await run('readonly', store => store.getAllKeys()));
    let added = 0, rejected = 0;
    for (const file of files) {
      const name = safeName(file.name);
      if (!name || file.size < 21 || file.size > MAX_BYTES || !(await hasSignature(file))) { rejected++; continue; }
      if (!existing.has(name) && existing.size >= MAX_CLIPS) { rejected++; continue; }
      await run('readwrite', store => store.put(file, name));
      existing.add(name); added++;
    }
    return {added, rejected};
  }

  let statusText = null;
  const refresh = () => window.BloboraPioneerOel?.refresh();

  function decorateGallery(dialog, english) {
    let bar = dialog.querySelector('[data-pioneer-local]');
    if (!bar) {
      bar = document.createElement('div');
      bar.className = 'pioneer-oel-local';
      bar.dataset.pioneerLocal = '';
      bar.innerHTML = '<button type="button" class="pioneer-oel-category" data-pioneer-local-import></button>'
        + '<button type="button" class="pioneer-oel-category" data-pioneer-local-clear></button>'
        + '<input type="file" accept=".lkd" multiple hidden data-pioneer-local-file>'
        + '<p class="pioneer-oel-local-status" role="status" data-pioneer-local-status></p>';
      const input = bar.querySelector('[data-pioneer-local-file]');
      bar.querySelector('[data-pioneer-local-import]').addEventListener('click', () => input.click());
      input.addEventListener('change', async () => {
        const files = [...input.files]; input.value = '';
        if (!files.length) return;
        try {
          const {added, rejected} = await importFiles(files);
          const en = document.documentElement.lang === 'en';
          statusText = language => language ? `${added} clip(s) imported${rejected ? `, ${rejected} rejected (not a .lkd file, over 16 MB or more than ${MAX_CLIPS} clips)` : ''}.`
            : `${added} clip(s) importé(s)${rejected ? `, ${rejected} refusé(s) (fichier non .lkd, plus de 16 Mo ou plus de ${MAX_CLIPS} clips)` : ''}.`;
        } catch (error) { statusText = language => language ? 'Local clip storage unavailable.' : 'Stockage local des clips indisponible.'; }
        refresh();
      });
      bar.querySelector('[data-pioneer-local-clear]').addEventListener('click', async () => {
        const en = document.documentElement.lang === 'en';
        if (!window.confirm(en ? 'Remove all clips imported in this browser?' : 'Retirer tous les clips importés dans ce navigateur ?')) return;
        try { await run('readwrite', store => store.clear()); statusText = language => language ? 'Imported clips removed.' : 'Clips importés retirés.'; } catch (error) { statusText = language => language ? 'Local clip storage unavailable.' : 'Stockage local des clips indisponible.'; }
        refresh();
      });
      const head = dialog.querySelector('.pioneer-oel-gallery-head');
      (head ? head.parentElement : dialog).insertBefore(bar, head ? head.nextSibling : null);
    }
    bar.querySelector('[data-pioneer-local-import]').textContent = english ? 'Import .lkd clips' : 'Importer des clips .lkd';
    bar.querySelector('[data-pioneer-local-clear]').textContent = english ? 'Remove imported clips' : 'Retirer les clips importés';
    bar.querySelector('[data-pioneer-local-status]').textContent = statusText?.(english) || (english
      ? 'Clips stay in this browser and are never sent to the server.'
      : 'Les clips restent dans ce navigateur et ne sont jamais envoyés au serveur.');
  }

  window.BloboraPioneerOelSource = {
    list: () => run('readonly', store => store.getAllKeys()).then(keys => keys.map(String).sort()),
    load: async name => {
      const file = await run('readonly', store => store.get(name));
      if (!file) throw new Error(`Clip ${name} introuvable dans ce navigateur`);
      return file.arrayBuffer();
    },
    decorateGallery
  };
})();
