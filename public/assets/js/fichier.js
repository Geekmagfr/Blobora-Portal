/*
 * Bouton de fichier en français — amélioration progressive.
 * Le champ <input type="file" class="bouton-fichier__champ"> est caché visuellement derrière
 * une étiquette-bouton (« Remplacer le logo… ») ; ce script affiche le nom du fichier choisi.
 * Sans script, le champ reste utilisable par l'étiquette.
 */
(function () {
    'use strict';

    document.querySelectorAll('.bouton-fichier__champ').forEach(function (champ) {
        champ.addEventListener('change', function () {
            var nom = champ.parentElement.querySelector('.bouton-fichier__nom');
            if (!nom) {
                return;
            }
            var fichier = champ.files && champ.files[0];
            nom.textContent = fichier ? (champ.dataset.fichierChoisi || '%nom%').replace('%nom%', fichier.name) : '';
        });
    });
}());
