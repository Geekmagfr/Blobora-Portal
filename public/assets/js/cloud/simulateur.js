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
    // CLD-24 : le pack importé dans ce navigateur fixe rapports, courses des curseurs et seuils.
    const Drive = window.BloboraDriveControls;
    const speedControl = page.querySelector('[data-sim-speed]');
    const rpmControl = page.querySelector('[data-sim-rpm]');
    let profile = null;
    let limits = { speedKph: 220, rpm: 6000 };
    let vehicleConfig = { simulationLimits: limits };
    let controls = null;
    /** Relit le pack de ce navigateur : profil, courses des curseurs, seuils des cadrans. */
    const chargerPack = () => {
        const pack = window.BloboraCloudVehicleConfig?.getPack() || {};
        profile = Drive ? Drive.profilDuPack(pack) : null;
        limits = profile ? window.BloboraTransmission.limitsFor(profile) : (window.BloboraCloudVehicleConfig?.getSimulationLimits(pack) || { speedKph: 220, rpm: 6000 });
        const thresholds = profile?.rpmThresholds || pack.rpmThresholds;
        vehicleConfig = { simulationLimits: limits, ...(thresholds ? { rpmThresholds: thresholds } : {}) };
        if (speedControl instanceof HTMLInputElement) speedControl.max = String(limits.speedKph);
        if (rpmControl instanceof HTMLInputElement) rpmControl.max = String(limits.rpm);
    };
    chargerPack();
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
        if (rpm) rpm.textContent = snapshot.state.rpm === null || snapshot.state.rpm === undefined ? '—' : String(snapshot.state.rpm);
        if (fuel) fuel.textContent = String(snapshot.state.fuelPercent);
        if (origin) origin.textContent = snapshot.state.origin;
        if (speedInput instanceof HTMLInputElement && document.activeElement !== speedInput) speedInput.value = String(Math.min(limits.speedKph, Math.max(0, snapshot.state.speedKph)));
        if (rpmInput instanceof HTMLInputElement && document.activeElement !== rpmInput && Number.isFinite(snapshot.state.rpm)) rpmInput.value = String(Math.min(limits.rpm, Math.max(0, snapshot.state.rpm)));
        controls?.reflect(snapshot.state);
        if (status) status.textContent = 'Révision ' + snapshot.revision + ' · SIMULATED';
        diffuser(snapshot);
    };

    if (mode === 'autoradio') afficher({
        revision,
        state: {
            speedKph: Number(page.dataset.initialSpeed || 0),
            rpm: page.dataset.initialRpm === '' ? null : Number(page.dataset.initialRpm || 0),
            gear: /^[1-8]$/.test(page.dataset.initialGear || '') ? Number(page.dataset.initialGear) : (page.dataset.initialGear === 'R' ? 'R' : 'N'),
            gearMode: page.dataset.initialGearMode === 'manual' ? 'manual' : 'auto',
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
        const driveRoot = page.querySelector('[data-drive-controls]');
        if (Drive && profile && driveRoot instanceof HTMLElement && speedInput instanceof HTMLInputElement && rpmInput instanceof HTMLInputElement) {
            const gearInitial = /^[1-8]$/.test(page.dataset.initialGear || '') ? Number(page.dataset.initialGear) : (page.dataset.initialGear === 'R' ? 'R' : 'N');
            controls = Drive.mount({
                root: driveRoot,
                speed: speedInput,
                rpm: rpmInput,
                profile,
                initial: { gear: gearInitial, gearMode: page.dataset.initialGearMode === 'manual' ? 'manual' : 'auto' },
                onState: fields => {
                    const speedOutput = page.querySelector('[data-sim-speed-output]');
                    if (speedOutput && Number.isFinite(fields.speedKph)) speedOutput.textContent = String(fields.speedKph);
                    if (fields.gear !== undefined) {
                        // Mode lié (ou rapport choisi en mode libre) : commande atomique setDrive.
                        const value = {
                            speedKph: Number.isFinite(fields.speedKph) ? fields.speedKph : Number(speedInput.value),
                            rpm: fields.rpm === null ? null : (Number.isFinite(fields.rpm) ? fields.rpm : Number(rpmInput.value)),
                            gear: fields.gear,
                            gearMode: fields.gearMode,
                            ...(fields.driveStatus ? { driveStatus: fields.driveStatus } : {}),
                        };
                        planifier({ type: 'setDrive', value });
                    } else if (Number.isFinite(fields.speedKph)) {
                        planifier({ type: 'setSpeed', value: Math.min(250, Math.max(0, fields.speedKph)) });
                    } else if (Number.isFinite(fields.rpm)) {
                        planifier({ type: 'setRpm', value: Math.min(9000, Math.max(0, fields.rpm)) });
                    }
                },
            });
        } else {
            speedInput?.addEventListener('input', () => planifier({ type: 'setSpeed', value: Math.min(limits.speedKph, Math.max(0, Number(speedInput.value))) }));
            rpmInput?.addEventListener('input', () => planifier({ type: 'setRpm', value: Math.min(limits.rpm, Math.max(0, Number(rpmInput.value))) }));
        }
        reset?.addEventListener('click', () => planifier({ type: 'reset' }));
    }

    // Pack importé ou remplacé dans un autre onglet (ou celui-ci) : profil, curseurs et cadrans suivent sans rechargement.
    const packChange = () => {
        chargerPack();
        if (controls && profile) controls.setProfile(profile);
        if (derniereSnapshot) diffuser(derniereSnapshot);
    };
    document.addEventListener('blobora:cloud-vehicle-config', packChange);
    window.addEventListener('storage', event => {
        if (event.key === 'blobora.cloud.vehiclePack' || event.key === null) packChange();
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') lire();
    });
    lire();
})();
