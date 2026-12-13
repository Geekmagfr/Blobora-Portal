(() => {
    'use strict';

    const home = document.querySelector('[data-cloud-creer-session]');
    if (home instanceof HTMLButtonElement) {
        home.addEventListener('click', async () => {
            const status = document.querySelector('[data-cloud-session-status]');
            const links = document.querySelector('[data-cloud-session-liens]');
            home.disabled = true;
            if (status) status.textContent = 'Création de la session…';
            try {
                const response = await fetch('/cloud/api/v1/simulator/sessions', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json', 'X-CSRF-Token': home.dataset.csrf || '' },
                });
                const data = await response.json();
                if (!response.ok || typeof data.sessionId !== 'string') throw new Error('Session indisponible');
                const id = encodeURIComponent(data.sessionId);
                const control = document.querySelector('[data-cloud-lien-controle]');
                const display = document.querySelector('[data-cloud-lien-autoradio]');
                if (control instanceof HTMLAnchorElement) control.href = '/cloud/simulateur/' + id + '/controle';
                if (display instanceof HTMLAnchorElement) display.href = '/cloud/simulateur/' + id + '/autoradio';
                if (links instanceof HTMLElement) links.hidden = false;
                if (status) status.textContent = 'Session prête. Ouvrez les deux liens dans deux appareils connectés au même compte Portal.';
            } catch {
                if (status) status.textContent = 'La session n’a pas pu être créée. Actualisez la page et réessayez.';
            } finally {
                home.disabled = false;
            }
        });
    }

    const page = document.querySelector('[data-sim-mode]');
    if (!(page instanceof HTMLElement)) return;
    const mode = page.dataset.simMode;
    const sessionId = page.dataset.sessionId || '';
    const status = page.querySelector('[data-sim-status]');
    const stateUrl = page.dataset.stateUrl || '';
    const commandUrl = page.dataset.commandUrl || '';
    const csrf = page.dataset.csrf || '';
    let revision = Number(page.dataset.initialRevision || 0);
    let derniereSnapshot = null;
    const frame = page.querySelector('[data-sim-frame]');
    const pack = window.BloboraCloudVehicleConfig?.getPack() || {};
    const limits = window.BloboraCloudVehicleConfig?.getSimulationLimits(pack) || { speedKph: 220, rpm: 6000 };
    const vehicleConfig = { simulationLimits: limits, ...(pack.rpmThresholds ? { rpmThresholds: pack.rpmThresholds } : {}) };
    const speedControl = page.querySelector('[data-sim-speed]');
    const rpmControl = page.querySelector('[data-sim-rpm]');
    if (speedControl instanceof HTMLInputElement) speedControl.max = String(limits.speedKph);
    if (rpmControl instanceof HTMLInputElement) rpmControl.max = String(limits.rpm);
    let stopped = false;
    let retryDelay = 1000;

    const diffuser = snapshot => {
        derniereSnapshot = snapshot;
        if (mode === 'autoradio' && frame instanceof HTMLIFrameElement && frame.contentWindow) {
            frame.contentWindow.postMessage({
                type: 'blobora.simulator.snapshot.v1',
                protocolVersion: 1,
                sessionId,
                revision: snapshot.revision,
                state: { ...snapshot.state, vehiclePack: snapshot.state.vehiclePack || vehicleConfig },
            }, window.location.origin);
        }
    };

    frame?.addEventListener('load', () => { if (derniereSnapshot) diffuser(derniereSnapshot); });

    const afficher = snapshot => {
        revision = snapshot.revision;
        retryDelay = 1000;
        const speed = page.querySelector('[data-sim-speed-output], [data-sim-speed-value]');
        const rpm = page.querySelector('[data-sim-rpm-output], [data-sim-rpm-value]');
        const fuel = page.querySelector('[data-sim-fuel-value]');
        const origin = page.querySelector('[data-sim-origin]');
        const speedInput = page.querySelector('[data-sim-speed]');
        const rpmInput = page.querySelector('[data-sim-rpm]');
        if (speed) speed.textContent = String(snapshot.state.speedKph);
        if (rpm) rpm.textContent = String(snapshot.state.rpm);
        if (fuel) fuel.textContent = String(snapshot.state.fuelPercent);
        if (origin) origin.textContent = snapshot.state.origin;
        if (speedInput instanceof HTMLInputElement && document.activeElement !== speedInput) speedInput.value = String(Math.min(limits.speedKph, Math.max(0, snapshot.state.speedKph)));
        if (rpmInput instanceof HTMLInputElement && document.activeElement !== rpmInput) rpmInput.value = String(Math.min(limits.rpm, Math.max(0, snapshot.state.rpm)));
        if (status) status.textContent = 'Révision ' + snapshot.revision + ' · SIMULATED';
        diffuser(snapshot);
    };

    if (mode === 'autoradio') afficher({
        revision,
        state: {
            speedKph: Number(page.dataset.initialSpeed || 0),
            rpm: Number(page.dataset.initialRpm || 0),
            fuelPercent: Number(page.dataset.initialFuel || 0),
            origin: page.dataset.initialOrigin || 'SIMULATED',
        },
    });

    const lire = async () => {
        if (stopped || document.visibilityState !== 'visible') return;
        try {
            const response = await fetch(stateUrl + '?afterRevision=' + revision, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (response.status === 404 || response.status === 401) {
                stopped = true;
                if (status) status.textContent = 'Session expirée ou indisponible.';
                return;
            }
            if (response.status === 200) afficher(await response.json());
            else if (response.status !== 204) throw new Error('Lecture impossible');
            retryDelay = 1000;
        } catch {
            if (status) status.textContent = 'Connexion interrompue ; nouvelle tentative…';
            retryDelay = Math.min(retryDelay * 2, 8000);
        }
        window.setTimeout(lire, retryDelay);
    };

    let pending = null;
    let commandeEnCours = false;
    const envoyer = async commande => {
        const payload = {
            protocolVersion: 1,
            sessionId,
            commandId: crypto.randomUUID(),
            baseRevision: revision,
            ...commande,
        };
        commandeEnCours = true;
        try {
            const options = {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify(payload),
            };
            let response;
            try {
                response = await fetch(commandUrl, options);
            } catch {
                await new Promise(resolve => window.setTimeout(resolve, 1000));
                response = await fetch(commandUrl, options);
            }
            if (response.status === 409) {
                if (status) status.textContent = 'État modifié ailleurs ; synchronisation…';
                await lire();
            } else if (response.ok) {
                afficher(await response.json());
            } else if (status) {
                status.textContent = 'Commande refusée ; la session reste en lecture.';
            }
        } catch {
            if (status) status.textContent = 'Commande non confirmée. Réessayez après synchronisation.';
        } finally {
            commandeEnCours = false;
            if (pending) {
                const next = pending;
                pending = null;
                envoyer(next);
            }
        }
    };
    const planifier = commande => {
        pending = commande;
        if (commandeEnCours) return;
        window.clearTimeout(planifier.timer);
        planifier.timer = window.setTimeout(() => {
            if (!commandeEnCours && pending) {
                const next = pending;
                pending = null;
                envoyer(next);
            }
        }, 200);
    };

    if (mode === 'controle') {
        const speedInput = page.querySelector('[data-sim-speed]');
        const rpmInput = page.querySelector('[data-sim-rpm]');
        const reset = page.querySelector('[data-sim-reset]');
        speedInput?.addEventListener('input', () => planifier({ type: 'setSpeed', value: Math.min(limits.speedKph, Math.max(0, Number(speedInput.value))) }));
        rpmInput?.addEventListener('input', () => planifier({ type: 'setRpm', value: Math.min(limits.rpm, Math.max(0, Number(rpmInput.value))) }));
        reset?.addEventListener('click', () => planifier({ type: 'reset' }));
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') lire();
    });
    lire();
})();
