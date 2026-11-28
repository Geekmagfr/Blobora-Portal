/*
 * Page Paramètres → Modules (docs/specifications/modules.md §6 et §7.4).
 * Améliorations progressives : sans script, « Détails » ouvre une page et le lot se valide
 * avec les cases cochées. Avec script : case « Tout sélectionner », compteur, et Détails
 * ouvert dans une boîte de dialogue.
 */
(() => {
    const formulaire = document.querySelector('[data-modules-lot]');
    if (formulaire) {
        const cases = () => Array.from(formulaire.querySelectorAll('[data-modules-case]'));
        const tout = formulaire.querySelector('[data-modules-tout]');
        const compte = formulaire.querySelector('[data-modules-compte]');
        const actualiser = () => {
            const cochees = cases().filter((c) => c.checked).length;
            if (compte) {
                compte.textContent = cochees > 0 ? (compte.dataset.modele || '{nombre}').replace('{nombre}', String(cochees)) : '';
            }
            if (tout) {
                tout.checked = cochees > 0 && cochees === cases().length;
                tout.indeterminate = cochees > 0 && cochees < cases().length;
            }
        };
        if (tout) {
            tout.addEventListener('change', () => {
                cases().forEach((c) => { c.checked = tout.checked; });
                actualiser();
            });
        }
        formulaire.addEventListener('change', (e) => {
            if (e.target instanceof HTMLInputElement && e.target.matches('[data-modules-case]')) {
                actualiser();
            }
        });
        actualiser();
    }

    const dialogue = document.getElementById('dialogue-module');
    if (!dialogue || typeof dialogue.showModal !== 'function') {
        return;
    }
    const contenu = dialogue.querySelector('[data-modules-contenu]');
    let declencheur = null;
    document.querySelectorAll('[data-modules-details]').forEach((lien) => {
        lien.addEventListener('click', async (e) => {
            e.preventDefault();
            declencheur = lien;
            contenu.textContent = '…';
            dialogue.showModal();
            try {
                const reponse = await fetch(lien.href + '?fragment=1', { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
                if (!reponse.ok) {
                    throw new Error(String(reponse.status));
                }
                const doc = new DOMParser().parseFromString(await reponse.text(), 'text/html');
                const corps = doc.querySelector('.module-details');
                contenu.replaceChildren(...(corps ? [document.importNode(corps, true)] : []));
            } catch (erreur) {
                // Repli : la page Détails complète.
                window.location.href = lien.href;
            }
        });
    });
    dialogue.addEventListener('close', () => {
        if (declencheur) {
            declencheur.focus();
        }
    });
})();
