/*
 * Conduite d'une mise à jour du portail (docs/specifications/mises-a-jour.md §7, §15.3).
 * Appelle l'avancement étape par étape (une requête courte chacune) jusqu'à la fin. Chaque réponse
 * est un JSON : la page ne dépend pas du code qui est en train d'être remplacé.
 */
(function () {
    'use strict';
    var racine = document.querySelector('[data-mise-a-jour]');
    if (!racine) {
        return;
    }
    var adresse = racine.getAttribute('data-adresse');
    var operation = racine.getAttribute('data-operation');
    var barre = racine.querySelector('[data-mise-a-jour-barre]');
    var essais = 0;

    function ligne(etape) {
        return racine.querySelector('[data-etape="' + etape + '"]');
    }

    function marquer(etape, etat) {
        var l = ligne(etape);
        if (!l) {
            return;
        }
        var icones = {faite: '✔', en_cours: '⏳', echec: '✖'};
        l.classList.remove('etapes-maj__ligne--en-cours');
        l.classList.add('etapes-maj__ligne--' + etat.replace('_', '-'));
        l.querySelector('.etapes-maj__icone').textContent = icones[etat] || '○';
        l.querySelector('.etapes-maj__etat').textContent = racine.getAttribute('data-texte-' + etat.replace('_', '-')) || '';
        if (etat === 'en_cours') {
            l.setAttribute('aria-current', 'step');
        } else {
            l.removeAttribute('aria-current');
        }
    }

    function afficher(resultat, motif) {
        racine.querySelectorAll('[data-resultat]').forEach(function (bloc) {
            bloc.hidden = bloc.getAttribute('data-resultat') !== resultat;
        });
        if (motif) {
            racine.querySelector('[data-mise-a-jour-motif]').textContent = racine.getAttribute('data-texte-motif') + ' ' + motif;
        }
        if (resultat !== 'reseau') {
            racine.querySelector('[data-mise-a-jour-consigne]').hidden = true;
        }
    }

    function avancer() {
        var corps = new URLSearchParams();
        corps.append('operation', operation);
        fetch(adresse, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'X-Blobora-Mise-A-Jour': '1', 'Accept': 'application/json'},
            body: corps
        }).then(function (reponse) {
            return reponse.json();
        }).then(function (r) {
            essais = 0;
            (r.faites || []).forEach(function (e) { marquer(e, 'faite'); });
            if (barre) {
                barre.value = (r.faites || []).length;
            }
            if (r.statut === 'continuer') {
                marquer(r.etape, 'en_cours');
                avancer();
            } else if (r.statut === 'terminee') {
                afficher('terminee');
            } else if (r.statut === 'retour') {
                marquer(r.etape, 'echec');
                afficher('retour');
                window.location.assign(r.secours || racine.getAttribute('data-secours'));
            } else {
                marquer(r.etape, 'echec');
                afficher('echec', r.erreur);
            }
        }).catch(function () {
            // Coupure ou réponse illisible : une nouvelle tentative, puis la main à l'administrateur.
            essais += 1;
            if (essais < 3) {
                window.setTimeout(avancer, 3000);
            } else {
                afficher('reseau');
            }
        });
    }

    var reprendre = racine.querySelector('[data-mise-a-jour-reprendre]');
    if (reprendre) {
        reprendre.addEventListener('click', function () {
            essais = 0;
            afficher('');
            avancer();
        });
    }
    avancer();
}());
