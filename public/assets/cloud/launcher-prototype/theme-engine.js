/* CLD-31 / CLD-32 — thèmes intégrés, sans code ni ressource distante. */
((root, factory) => {
  const api = factory();
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.BloboraThemeEngine = api;
})(globalThis, () => {
  'use strict';
  const DEFAULT = 'blobora-origin';
  const STORAGE_KEY = 'blobora.launcher.interfaceTheme';
  const THEMES = Object.freeze([
    Object.freeze({ id: DEFAULT, name: 'Blobora Origin' }),
    Object.freeze({ id: 'blobora-horizon', name: 'Blobora Horizon' }),
    Object.freeze({ id: 'blobora-pulse', name: 'Blobora Pulse' }),
    Object.freeze({ id: 'blobora-heritage', name: 'Blobora Heritage' }),
    Object.freeze({ id: 'blobora-touring', name: 'Blobora Touring' }),
    Object.freeze({ id: 'blobora-vision', name: 'Blobora Vision' })
  ]);
  // Origin utilise les styles de base ; chaque alternative a sa propre feuille locale.
  const resolve = (id, availableThemeIds = null) => THEMES.some(t => t.id === id) &&
    (id === DEFAULT || availableThemeIds === null || availableThemeIds.includes(id)) ? id : DEFAULT;

  function mount({ body, buttons, storage, dashboard, isolated = false, availableThemeIds = null }) {
    const choices = Array.from(buttons);
    let active = DEFAULT;
    function apply(id, persist) {
      const selection = isolated ? DEFAULT : resolve(id, availableThemeIds);
      // La largeur des bureaux peut changer. Garder le bureau visible, sans
      // déplacer les instances, recréer les widgets ou toucher à leur stockage.
      const page = dashboard?.clientWidth ? Math.round(dashboard.scrollLeft / dashboard.clientWidth) : 0;
      active = selection;
      body.dataset.interfaceTheme = selection;
      choices.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.interfaceThemeChoice === selection)));
      if (dashboard?.clientWidth) {
        dashboard.scrollTo({ left: page * dashboard.clientWidth, behavior: 'instant' });
      }
      if (!isolated && persist) {
        try { storage()?.setItem(STORAGE_KEY, selection); } catch { /* fonctionne en mémoire */ }
      }
      return selection;
    }
    let saved;
    if (!isolated) {
      try { saved = storage()?.getItem(STORAGE_KEY); } catch { /* Origin */ }
    }
    apply(saved, false);
    if (!isolated) choices.forEach(button => {
      button.disabled = resolve(button.dataset.interfaceThemeChoice, availableThemeIds) !== button.dataset.interfaceThemeChoice;
      button.addEventListener('click', () => apply(button.dataset.interfaceThemeChoice, true));
    });
    return Object.freeze({ current: () => active, select: id => apply(id, true) });
  }
  return Object.freeze({ DEFAULT, STORAGE_KEY, THEMES, resolve, mount });
});
