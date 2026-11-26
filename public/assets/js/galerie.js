/*
 * Galerie d'une fiche (phase 29) : flèches et vignettes changent la grande photo,
 * « Agrandir » ouvre la visionneuse plein écran (<dialog>) où l'on glisse d'une
 * photo à l'autre ; flèches ← → du clavier, Échap pour fermer. Le zoom au doigt
 * est celui du navigateur. Sans script, chaque vignette ouvre la photo.
 */
'use strict';
(() => {
    document.querySelectorAll('[data-diaporama]').forEach((bloc) => {
        const vignettes = Array.from(bloc.querySelectorAll('[data-diaporama-vignette]'));
        const image = bloc.querySelector('[data-diaporama-image]');
        const lien = bloc.querySelector('[data-diaporama-agrandir]');
        const fenetre = bloc.querySelector('[data-diaporama-fenetre]');
        const grande = bloc.querySelector('[data-diaporama-image-grande]');
        const telecharger = bloc.querySelector('[data-diaporama-telecharger]');
        const compteurs = Array.from(bloc.querySelectorAll('[data-diaporama-compteur]'));
        const sources = vignettes.length ? vignettes.map((v) => ({ url: v.dataset.grande, alt: v.querySelector('img').alt }))
            : [{ url: lien.getAttribute('href'), alt: image.alt }];
        let courant = Math.max(0, vignettes.findIndex((v) => v.getAttribute('aria-current') === 'true'));

        const afficher = (index) => {
            courant = (index + sources.length) % sources.length;
            const source = sources[courant];
            image.src = source.url;
            image.alt = source.alt;
            lien.href = source.url;
            if (grande && fenetre && fenetre.open) { grande.src = source.url; grande.alt = source.alt; }
            if (telecharger) { telecharger.href = source.url; }
            vignettes.forEach((v, i) => { if (i === courant) { v.setAttribute('aria-current', 'true'); } else { v.removeAttribute('aria-current'); } });
            const texte = (bloc.dataset.texteCompteur || '{numero} / {total}').replace('{numero}', courant + 1).replace('{total}', sources.length);
            compteurs.forEach((c) => { c.textContent = texte; });
        };
        const ouvrir = () => {
            if (!fenetre || typeof fenetre.showModal !== 'function') { return false; }
            fenetre.showModal();
            afficher(courant);
            return true;
        };

        bloc.querySelectorAll('[data-diaporama-pas]').forEach((bouton) => {
            bouton.hidden = false;
            bouton.addEventListener('click', () => afficher(courant + parseInt(bouton.dataset.diaporamaPas, 10)));
        });
        vignettes.forEach((v, i) => v.addEventListener('click', (e) => { e.preventDefault(); afficher(i); }));
        const agrandir = bloc.querySelector('[data-diaporama-ouvrir]');
        if (agrandir && fenetre && typeof fenetre.showModal === 'function') {
            agrandir.hidden = false;
            agrandir.addEventListener('click', ouvrir);
            lien.addEventListener('click', (e) => { if (ouvrir()) { e.preventDefault(); } });
        }
        bloc.addEventListener('keydown', (e) => {
            if (sources.length < 2 || e.target.closest('input, textarea, select')) { return; }
            if (e.key === 'ArrowLeft') { afficher(courant - 1); e.preventDefault(); }
            if (e.key === 'ArrowRight') { afficher(courant + 1); e.preventDefault(); }
        });
        // Glisser du doigt dans la visionneuse.
        const zone = bloc.querySelector('[data-diaporama-glisser]');
        if (zone) {
            let depart = null;
            zone.addEventListener('touchstart', (e) => { depart = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
            zone.addEventListener('touchend', (e) => {
                if (depart === null || sources.length < 2) { return; }
                const ecart = e.changedTouches[0].clientX - depart;
                if (Math.abs(ecart) > 50) { afficher(courant + (ecart < 0 ? 1 : -1)); }
                depart = null;
            });
        }
        afficher(courant);
    });
})();
