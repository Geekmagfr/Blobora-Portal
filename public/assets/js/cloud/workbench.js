(() => {
    'use strict';

    const root = document.querySelector('[data-cloud-workbench]');
    if (!(root instanceof HTMLElement)) return;

    const frame = root.querySelector('[data-workbench-frame]');
    const speed = root.querySelector('[data-local-speed]');
    const rpm = root.querySelector('[data-local-rpm]');
    const fuel = root.querySelector('[data-local-fuel]');
    const consoleList = root.querySelector('[data-local-console]');
    const flow = root.querySelector('[data-inspector-panel="diagram"]');
    let revision = Number(localStorage.getItem('blobora.cloud.simulator.revision') || 0);
    const sessionId = 'web-local';
    const state = { speedKph: 0, rpm: 0, fuelPercent: 75, origin: 'SIMULATED' };
    try {
        const saved = JSON.parse(localStorage.getItem('blobora.cloud.simulator.snapshot') || 'null');
        if (saved?.type === 'blobora.simulator.snapshot.v1' && saved.protocolVersion === 1 && saved.state?.origin === 'SIMULATED') {
            state.speedKph = Number(saved.state.speedKph) || 0;
            state.rpm = Number(saved.state.rpm) || 0;
            state.fuelPercent = Number(saved.state.fuelPercent) || 0;
            revision = Math.max(revision, Number(saved.revision) || 0);
        }
    } catch { /* Une valeur locale invalide est ignorée. */ }
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('blobora-cloud-simulator-v1') : null;

    const log = (label, detail) => {
        if (!(consoleList instanceof HTMLOListElement)) return;
        const item = document.createElement('li');
        const time = document.createElement('time');
        const now = new Date();
        time.dateTime = now.toISOString();
        time.textContent = now.toLocaleTimeString('fr-FR', { hour12: false });
        const message = document.createElement('span');
        message.textContent = label + ' · ' + detail;
        item.append(time, message);
        consoleList.prepend(item);
        while (consoleList.children.length > 30) consoleList.lastElementChild?.remove();
    };

    const pulse = () => {
        if (!(flow instanceof HTMLElement)) return;
        flow.classList.remove('is-active');
        root.querySelectorAll('[data-flow-node]').forEach(node => node.classList.remove('is-active'));
        window.requestAnimationFrame(() => {
            flow.classList.add('is-active');
            root.querySelector('[data-flow-node="simulator"]')?.classList.add('is-active');
            window.setTimeout(() => root.querySelector('[data-flow-node="launcher"]')?.classList.add('is-active'), 180);
            window.setTimeout(() => {
                flow.classList.remove('is-active');
                root.querySelectorAll('[data-flow-node]').forEach(node => node.classList.remove('is-active'));
            }, 1100);
        });
    };

    const appliquer = packet => {
        if (!packet || packet.type !== 'blobora.simulator.snapshot.v1' || packet.protocolVersion !== 1 || packet.state?.origin !== 'SIMULATED') return;
        if (!Number.isFinite(packet.state.speedKph) || !Number.isFinite(packet.state.rpm) || !Number.isFinite(packet.state.fuelPercent)) return;
        state.speedKph = packet.state.speedKph;
        state.rpm = packet.state.rpm;
        state.fuelPercent = packet.state.fuelPercent;
        revision = Math.max(revision, Number(packet.revision) || 0);
        for (const [input, output, value] of [
            [speed, root.querySelector('[data-local-speed-output]'), state.speedKph],
            [rpm, root.querySelector('[data-local-rpm-output]'), state.rpm],
            [fuel, root.querySelector('[data-local-fuel-output]'), state.fuelPercent],
        ]) {
            if (input instanceof HTMLInputElement && document.activeElement !== input) input.value = String(value);
            if (output) output.textContent = String(value);
        }
        frame?.contentWindow?.postMessage(packet, window.location.origin);
        pulse();
    };

    const transmit = (signal, value) => {
        state[signal] = value;
        revision += 1;
        const packet = {
            type: 'blobora.simulator.snapshot.v1',
            protocolVersion: 1,
            sessionId,
            revision,
            state: { ...state },
        };
        localStorage.setItem('blobora.cloud.simulator.revision', String(revision));
        localStorage.setItem('blobora.cloud.simulator.snapshot', JSON.stringify(packet));
        log('TX snapshot v1', JSON.stringify(packet));
        frame?.contentWindow?.postMessage(packet, window.location.origin);
        channel?.postMessage(packet);
        log('LOCAL', 'diffusé aux onglets de même origine · rendu Launcher');
        pulse();
    };

    channel?.addEventListener('message', event => {
        if (event.data?.sessionId === sessionId && event.data.revision > revision) {
            appliquer(event.data);
            log('RX', 'état reçu d’un autre onglet · révision ' + event.data.revision);
        }
    });
    window.addEventListener('storage', event => {
        if (event.key !== 'blobora.cloud.simulator.snapshot' || !event.newValue) return;
        try {
            const packet = JSON.parse(event.newValue);
            if (packet.sessionId === sessionId && packet.revision > revision) {
                appliquer(packet);
                log('RX', 'état reçu d’un autre onglet · révision ' + packet.revision);
            }
        } catch { /* Une valeur locale invalide est ignorée. */ }
    });

    frame?.addEventListener('load', () => {
        log('LINK', 'maquette Launcher prête · même origine');
        const saved = localStorage.getItem('blobora.cloud.simulator.snapshot');
        if (saved) {
            try { appliquer(JSON.parse(saved)); } catch { transmit('speedKph', state.speedKph); }
        } else transmit('speedKph', state.speedKph);
    }, { once: true });

    const relier = (input, output, key) => {
        if (!(input instanceof HTMLInputElement)) return;
        input.value = String(state[key]);
        if (output) output.textContent = input.value;
        input.addEventListener('input', () => {
            if (output) output.textContent = input.value;
            transmit(key, Number(input.value));
        });
    };
    relier(speed, root.querySelector('[data-local-speed-output]'), 'speedKph');
    relier(rpm, root.querySelector('[data-local-rpm-output]'), 'rpm');
    relier(fuel, root.querySelector('[data-local-fuel-output]'), 'fuelPercent');

    root.querySelectorAll('[data-inspector-tab]').forEach(tab => {
        tab.addEventListener('click', () => {
            const selected = tab.dataset.inspectorTab;
            root.querySelectorAll('[data-inspector-tab]').forEach(button => button.setAttribute('aria-selected', String(button === tab)));
            root.querySelectorAll('[data-inspector-panel]').forEach(panel => { panel.hidden = panel.dataset.inspectorPanel !== selected; });
        });
    });
})();
