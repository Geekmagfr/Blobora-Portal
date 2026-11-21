/*
 * Lecture de QR codes par la caméra (inventaire) — amélioration progressive :
 * sans caméra ni JavaScript, on saisit le code ou on utilise une douchette.
 * Formulaire <form data-scan> : bouton [data-scan-demarrer], champ [data-scan-cible],
 * zone [data-scan-zone] avec <video data-scan-video>. Au premier QR lu, le code est
 * placé dans le champ et le formulaire envoyé ; data-scan-auto relance la caméra
 * au retour de la page (scan à la chaîne). Décodage par jsQR (Apache 2.0), local.
 */
(function () {
    'use strict';
    var formulaire = document.querySelector('form[data-scan]');
    if (!formulaire || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof window.jsQR !== 'function') {
        var indispo = formulaire && formulaire.querySelector('[data-scan-indisponible]');
        if (indispo && formulaire && navigator.mediaDevices === undefined) { indispo.hidden = false; }
        return;
    }
    var demarrer = formulaire.querySelector('[data-scan-demarrer]');
    var arreter = formulaire.querySelector('[data-scan-arreter]');
    var zone = formulaire.querySelector('[data-scan-zone]');
    var video = formulaire.querySelector('[data-scan-video]');
    var cible = formulaire.querySelector('[data-scan-cible]');
    var marqueur = formulaire.querySelector('[data-scan-camera]');
    var etat = formulaire.querySelector('[data-scan-etat]');
    var canevas = document.createElement('canvas');
    var contexte = canevas.getContext('2d', { willReadFrequently: true });
    var flux = null;
    var envoye = false;

    function stopper() {
        if (flux) { flux.getTracks().forEach(function (piste) { piste.stop(); }); }
        flux = null;
        zone.hidden = true;
        demarrer.hidden = false;
    }

    function lire() {
        if (!flux || envoye) { return; }
        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            canevas.width = video.videoWidth;
            canevas.height = video.videoHeight;
            contexte.drawImage(video, 0, 0, canevas.width, canevas.height);
            var image = contexte.getImageData(0, 0, canevas.width, canevas.height);
            var code = window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' });
            if (code && code.data) {
                envoye = true;
                cible.value = code.data;
                if (marqueur) { marqueur.value = '1'; }
                if (navigator.vibrate) { navigator.vibrate(80); }
                stopper();
                formulaire.requestSubmit ? formulaire.requestSubmit() : formulaire.submit();
                return;
            }
        }
        window.requestAnimationFrame(lire);
    }

    function lancer() {
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
            flux = s;
            video.srcObject = s;
            zone.hidden = false;
            demarrer.hidden = true;
            return video.play();
        }).then(function () {
            window.requestAnimationFrame(lire);
        }).catch(function () {
            stopper();
            if (etat) { etat.textContent = ''; }
            var indispo = formulaire.querySelector('[data-scan-indisponible]');
            if (indispo) { indispo.hidden = false; }
        });
    }

    demarrer.hidden = false;
    demarrer.addEventListener('click', lancer);
    if (arreter) { arreter.addEventListener('click', stopper); }
    if (formulaire.hasAttribute('data-scan-auto')) { lancer(); }
})();
