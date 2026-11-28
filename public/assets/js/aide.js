/*
 * Panneau d'aide (module Aide, modules/aide/SPECIFICATION.md §3.2).
 * - Le bouton Aide de l'en-tête est un lien vers l'article de l'écran : sans script, il ouvre la page.
 * - Avec script, il ouvre l'article dans un <dialog> (volet à droite, plein écran au téléphone),
 *   sans quitter la page ni perdre une saisie en cours.
 * - Touche « ? » (hors champ de saisie) : ouvre le panneau ; Échap le ferme (comportement natif du dialog).
 * - À la fermeture, le focus revient au bouton Aide.
 */
'use strict';
(() => {
    const bouton = document.querySelector('[data-aide-panneau]');
    const panneau = document.getElementById('aide-panneau');
    if (!bouton || !panneau || typeof panneau.showModal !== 'function') {
        return;
    }
    const contenu = panneau.querySelector('[data-aide-contenu]');
    let charge = false;

    const message = (texte) => {
        const p = document.createElement('p');
        p.className = 'note';
        p.textContent = texte;
        contenu.replaceChildren(p);
    };

    const charger = async () => {
        message(panneau.dataset.chargement || '');
        try {
            const reponse = await fetch(bouton.dataset.aidePanneau, {
                credentials: 'same-origin',
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'fetch' },
            });
            if (!reponse.ok) {
                throw new Error(String(reponse.status));
            }
            // Fragment rendu par le serveur à partir de contenu compilé et échappé.
            const modele = document.createElement('template');
            modele.innerHTML = await reponse.text();
            contenu.replaceChildren(modele.content);
            charge = true;
        } catch (e) {
            message(panneau.dataset.erreur || '');
            const lien = document.createElement('a');
            lien.href = bouton.getAttribute('href');
            lien.textContent = panneau.dataset.ouvrir || bouton.getAttribute('href');
            contenu.append(lien);
        }
    };

    const ouvrir = () => {
        if (panneau.open) {
            return;
        }
        panneau.showModal();
        if (!charge) {
            charger();
        }
        const fermer = panneau.querySelector('[data-aide-fermer]');
        if (fermer) {
            fermer.focus();
        }
    };

    bouton.addEventListener('click', (evenement) => {
        if (evenement.ctrlKey || evenement.metaKey || evenement.shiftKey || evenement.button !== 0) {
            return; // ouvrir dans un nouvel onglet : on laisse faire le navigateur
        }
        evenement.preventDefault();
        ouvrir();
    });

    // Un clic sur le fond (hors du volet) ferme le panneau.
    panneau.addEventListener('click', (evenement) => {
        if (evenement.target === panneau) {
            panneau.close();
        }
    });

    panneau.addEventListener('close', () => bouton.focus());

    document.addEventListener('keydown', (evenement) => {
        if (evenement.key !== '?' || evenement.ctrlKey || evenement.metaKey || evenement.altKey) {
            return;
        }
        const cible = evenement.target;
        if (cible instanceof HTMLElement && (cible.isContentEditable || cible.closest('input, textarea, select'))) {
            return;
        }
        evenement.preventDefault();
        ouvrir();
    });
})();

/*
 * Bouton « Copier » sur les blocs de code des articles d'aide (commandes, fichiers de
 * configuration). Sans script, le texte reste sélectionnable à la main. Les libellés
 * viennent des attributs data-* posés par le gabarit (chaînes dans translations/).
 * Les articles chargés plus tard dans le panneau sont équipés aussi (MutationObserver).
 */
(() => {
    const equiper = (racine) => {
        racine.querySelectorAll('.aide-texte[data-copier] pre').forEach((bloc) => {
            if (bloc.parentElement && bloc.parentElement.classList.contains('aide-code')) {
                return;
            }
            const texte = bloc.closest('.aide-texte');
            const enveloppe = document.createElement('div');
            enveloppe.className = 'aide-code';
            bloc.replaceWith(enveloppe);
            enveloppe.append(bloc);

            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'bouton bouton--secondaire aide-code__copier';
            const libelle = texte.dataset.copier || 'Copier';
            bouton.textContent = libelle;
            const annonce = document.createElement('span');
            annonce.className = 'visuellement-cache';
            annonce.setAttribute('aria-live', 'polite');
            enveloppe.append(bouton, annonce);

            const signaler = (message) => {
                bouton.textContent = message;
                annonce.textContent = message;
                window.setTimeout(() => {
                    bouton.textContent = libelle;
                    annonce.textContent = '';
                }, 2500);
            };

            bouton.addEventListener('click', async () => {
                const contenu = (bloc.querySelector('code') || bloc).textContent.replace(/\n$/, '');
                try {
                    await navigator.clipboard.writeText(contenu);
                    signaler(texte.dataset.copie || '✓');
                } catch (e) {
                    // Presse-papiers refusé (page non sécurisée, navigateur ancien) : on sélectionne le texte.
                    const selection = window.getSelection();
                    const plage = document.createRange();
                    plage.selectNodeContents(bloc);
                    selection.removeAllRanges();
                    selection.addRange(plage);
                    signaler(texte.dataset.copieEchec || '');
                }
            });
        });
    };

    equiper(document);
    new MutationObserver((changements) => {
        changements.forEach((changement) => changement.addedNodes.forEach((noeud) => {
            if (noeud instanceof Element) {
                equiper(noeud);
            }
        }));
    }).observe(document.body, { childList: true, subtree: true });
})();
