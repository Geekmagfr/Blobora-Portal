/*
 * Ajout rapide (phase 29, ADR 0027). Tout fonctionne sans script ; ce fichier ajoute :
 * - l'aperçu de la désignation qui sera construite si le champ reste vide ;
 * - le champ « Propriétaire » montré seulement pour un objet confié ;
 * - la liste des photos choisies avant l'envoi ;
 * - les boutons − / + de la quantité d'une pièce ;
 * - l'envoi immédiat du formulaire d'ajout de photos d'une fiche (data-envoi-auto).
 */
'use strict';
(() => {
    const tous = (racine, selecteur) => Array.from(racine.querySelectorAll(selecteur));

    tous(document, 'form[data-ajout-rapide]').forEach((form) => {
        const designation = form.querySelector('[name="designation"]');
        const famille = form.dataset.famille || '';
        const apercu = () => {
            if (!designation) { return; }
            const choisie = form.querySelector('[name="categorie"]:checked');
            let categorie = choisie ? choisie.parentElement.textContent.trim() : '';
            const valeur = (nom) => { const c = form.querySelector('[name="' + nom + '"]'); return c ? c.value.trim() : ''; };
            const morceaux = [];
            if (categorie && categorie.toLowerCase() !== 'autre' && !categorie.toLowerCase().includes(famille.toLowerCase())) {
                morceaux.push(categorie.toUpperCase() === categorie ? categorie : categorie.charAt(0).toLowerCase() + categorie.slice(1));
            }
            ['marque', 'modele', 'couleur'].forEach((nom) => { if (valeur(nom)) { morceaux.push(valeur(nom)); } });
            designation.placeholder = morceaux.length ? famille + ' ' + morceaux.join(' ') : (form.dataset.aDecrire || '');
        };
        form.addEventListener('input', apercu);
        form.addEventListener('change', apercu);
        apercu();

        const mode = form.querySelector('[name="mode_entree"]');
        const proprietaire = form.querySelector('[data-si-confie]');
        if (mode && proprietaire && form.dataset.confie) {
            const basculer = () => { proprietaire.hidden = mode.value !== form.dataset.confie; };
            mode.addEventListener('change', basculer);
            basculer();
        }
    });

    tous(document, 'input[data-photos-apercu]').forEach((champ) => {
        const liste = document.getElementById(champ.dataset.photosApercu);
        champ.addEventListener('change', () => {
            if (!liste) { return; }
            liste.textContent = '';
            Array.from(champ.files || []).forEach((fichier) => {
                const li = document.createElement('li');
                const img = document.createElement('img');
                img.alt = '';
                img.src = URL.createObjectURL(fichier);
                img.onload = () => URL.revokeObjectURL(img.src);
                const nom = document.createElement('span');
                nom.textContent = fichier.name;
                li.append(img, nom);
                liste.append(li);
            });
        });
    });

    tous(document, '[data-quantite]').forEach((bloc) => {
        const champ = bloc.querySelector('input');
        tous(bloc, '[data-pas]').forEach((bouton) => {
            bouton.hidden = false;
            bouton.addEventListener('click', () => {
                const actuelle = parseFloat((champ.value || '0').replace(',', '.')) || 0;
                const suivante = Math.max(0, actuelle + parseInt(bouton.dataset.pas, 10));
                champ.value = String(suivante).replace('.', ',');
                champ.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });
    });

    tous(document, 'form[data-envoi-auto]').forEach((form) => {
        tous(form, '[data-sans-js]').forEach((el) => { el.hidden = true; });
        const champ = form.querySelector('input[type="file"]');
        if (champ) {
            champ.addEventListener('change', () => {
                if (champ.files && champ.files.length > 0) {
                    if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
                }
            });
        }
    });
})();
