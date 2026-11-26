/*
 * Application installable (phase 22) et proposition d'installation (phase 28).
 * - Enregistre le service worker.
 * - Sur l'accueil, au téléphone, montre le bandeau « L'app de l'asso sur votre smartphone »
 *   si le portail n'est ni déjà installé, ni écarté par « Plus tard » (mémorisé dans ce navigateur).
 * - « Installer » : fenêtre d'installation native quand le navigateur la propose (Android : Chrome,
 *   Edge, Samsung), sinon la marche à suivre (iPhone : Partager → Sur l'écran d'accueil).
 * Sans script, rien ne s'affiche et la page /app reste accessible depuis « Plus ».
 */
'use strict';
(() => {
    const CLE_PLUS_TARD = 'portail-asso.installation.plus-tard';
    const memoire = {
        lire(cle) { try { return window.localStorage.getItem(cle); } catch (e) { return null; } },
        ecrire(cle, valeur) { try { window.localStorage.setItem(cle, valeur); } catch (e) { /* stockage indisponible : sans effet */ } },
    };
    const installe = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const ios = () => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const telephone = () => window.matchMedia('(max-width: 47.99rem), (pointer: coarse)').matches;
    let invite = null;

    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
        });
    }

    const tous = (selecteur) => Array.from(document.querySelectorAll(selecteur));

    /** Montre la bonne marche à suivre, et le bouton direct quand le navigateur l'offre. */
    const preparerInstructions = () => {
        const systeme = ios() ? 'ios' : 'android';
        tous('[data-installation-fenetre] [data-systeme]').forEach((bloc) => { bloc.hidden = bloc.dataset.systeme !== systeme; });
        tous('[data-installation-bouton], [data-installation-directe]').forEach((el) => { el.hidden = invite === null; });
        tous('[data-installation-etapes]').forEach((el) => { el.hidden = invite !== null; });
        tous('[data-installation-deja]').forEach((el) => { el.hidden = !installe(); });
    };

    const masquerBandeau = () => tous('[data-installation-bandeau]').forEach((b) => { b.hidden = true; });

    const afficherBandeau = () => {
        if (installe() || !telephone() || memoire.lire(CLE_PLUS_TARD) !== null) {
            return;
        }
        tous('[data-installation-bandeau]').forEach((b) => { b.hidden = false; });
    };

    const installerDirectement = async () => {
        if (invite === null) {
            return false;
        }
        const evenement = invite;
        invite = null;
        evenement.prompt();
        const choix = await evenement.userChoice.catch(() => null);
        preparerInstructions();
        if (choix && choix.outcome === 'accepted') {
            masquerBandeau();
        }
        return true;
    };

    window.addEventListener('beforeinstallprompt', (evenement) => {
        evenement.preventDefault();
        invite = evenement;
        preparerInstructions();
    });
    window.addEventListener('appinstalled', () => {
        masquerBandeau();
        tous('dialog[data-installation-fenetre]').forEach((f) => { if (f.open) { f.close(); } });
    });

    document.addEventListener('DOMContentLoaded', () => {
        preparerInstructions();
        afficherBandeau();
        if (installe()) {
            tous('[data-installation-lien]').forEach((l) => { l.hidden = true; });
        }

        tous('[data-installation-ouvrir]').forEach((lien) => {
            lien.addEventListener('click', async (e) => {
                const fenetre = document.querySelector('dialog[data-installation-fenetre]');
                if (invite !== null) {
                    e.preventDefault();
                    await installerDirectement();
                } else if (fenetre && typeof fenetre.showModal === 'function') {
                    e.preventDefault();
                    preparerInstructions();
                    fenetre.showModal();
                }
            });
        });
        tous('[data-installation-bouton]').forEach((bouton) => {
            bouton.addEventListener('click', () => { installerDirectement(); });
        });
        tous('[data-installation-plus-tard]').forEach((bouton) => {
            bouton.addEventListener('click', () => {
                memoire.ecrire(CLE_PLUS_TARD, new Date().toISOString());
                masquerBandeau();
                const titre = document.getElementById('titre-accueil');
                if (titre) { titre.setAttribute('tabindex', '-1'); titre.focus(); }
            });
        });
    });
})();
