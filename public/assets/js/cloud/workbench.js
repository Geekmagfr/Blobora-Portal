(() => {
    'use strict';

    const root = document.querySelector('[data-cloud-workbench]');
    if (!(root instanceof HTMLElement)) return;

    const frame = root.querySelector('[data-workbench-frame]');
    const speed = root.querySelector('[data-local-speed]');
    const rpm = root.querySelector('[data-local-rpm]');
    const fuel = root.querySelector('[data-local-fuel]');
    const temperature = root.querySelector('[data-local-temperature]');
    const odometer = root.querySelector('[data-local-odometer]');
    const trip = root.querySelector('[data-local-trip]');
    const consoleList = root.querySelector('[data-local-console]');
    const flow = root.querySelector('[data-inspector-panel="diagram"]');
    let revision = Number(localStorage.getItem('blobora.cloud.simulator.revision') || 0);
    const sessionId = 'web-local';
    const Drive = window.BloboraDriveControls;
    let pack = window.BloboraCloudVehicleConfig?.getPack() || {};
    // CLD-24 : le profil de transmission du pack fixe les courses des curseurs (graduations des cadrans).
    let profile = Drive ? Drive.profilDuPack(pack) : null;
    const limitsOf = () => profile ? window.BloboraTransmission.limitsFor(profile) : (window.BloboraCloudVehicleConfig?.getSimulationLimits(pack) || { speedKph: 220, rpm: 6000 });
    let limits = limitsOf();
    if (speed instanceof HTMLInputElement) speed.max = String(limits.speedKph);
    if (rpm instanceof HTMLInputElement) rpm.max = String(limits.rpm);
    const buildVehicleConfig = () => {
        const thresholds = profile?.rpmThresholds || pack.rpmThresholds;
        return { simulationLimits: limits, ...(['brand', 'make', 'marque', 'model', 'modele'].reduce((fields, key) => { if (typeof pack[key] === 'string') fields[key] = pack[key]; return fields; }, {})), ...(pack.vehicle && typeof pack.vehicle === 'object' ? { vehicle: pack.vehicle } : {}), ...(thresholds ? { rpmThresholds: thresholds } : {}) };
    };
    let vehicleConfig = buildVehicleConfig();
    const state = { speedKph: 0, rpm: 800, gear: 'N', gearMode: 'auto', driveStatus: 'neutral', fuelPercent: 75, exteriorTempC: 8, odometerKm: 0, tripKm: 0, vanIdens: {}, vehiclePack: vehicleConfig, origin: 'SIMULATED' };
    const VanWidgets = window.BloboraVanSimulatorWidgets;
    const vanControls = root.querySelector('[data-van-simulator-controls]');
    const initVanValues = source => {
        const values = {};
        const defaults = { rpm: 800, exteriorC: 8, coolantC: 85, fuelPercent: 75, evaporatorC: 8 };
        for (const iden of VanWidgets?.IDENS || []) {
            const previous = source?.[iden.id] && typeof source[iden.id] === 'object' ? source[iden.id] : {};
            values[iden.id] = Object.fromEntries(iden.fields.map(field => {
                const fallback = field.type === 'boolean' ? false : field.type === 'range' ? (defaults[field.key] ?? (field.min < 0 && field.max > 0 ? 0 : field.min)) : 0;
                const value = Object.prototype.hasOwnProperty.call(previous, field.key) ? previous[field.key] : fallback;
                return [field.key, value];
            }));
        }
        return values;
    };
    const GEARS = ['R', 'N'];
    const copyDrive = source => {
        if (GEARS.includes(source?.gear) || (Number.isInteger(source?.gear) && source.gear >= 1 && source.gear <= 8)) state.gear = source.gear;
        if (source?.gearMode === 'auto' || source?.gearMode === 'manual') state.gearMode = source.gearMode;
        if (typeof source?.driveStatus === 'string' && window.BloboraTransmission?.STATUSES.includes(source.driveStatus)) state.driveStatus = source.driveStatus;
    };
    try {
        const saved = JSON.parse(localStorage.getItem('blobora.cloud.simulator.snapshot') || 'null');
        if (saved?.type === 'blobora.simulator.snapshot.v1' && saved.protocolVersion === 1 && saved.state?.origin === 'SIMULATED') {
            state.speedKph = Math.min(limits.speedKph, Math.max(0, Number(saved.state.speedKph) || 0));
            state.rpm = saved.state.rpm === null ? null : Math.min(limits.rpm, Math.max(0, Number(saved.state.rpm) || 0));
            copyDrive(saved.state);
            state.fuelPercent = Number(saved.state.fuelPercent) || 0;
            state.exteriorTempC = Number.isFinite(saved.state.exteriorTempC) ? saved.state.exteriorTempC : 8;
            state.odometerKm = Number.isFinite(saved.state.odometerKm) ? Math.max(0, saved.state.odometerKm) : 0;
            state.tripKm = Number.isFinite(saved.state.tripKm) ? Math.max(0, saved.state.tripKm) : 0;
            revision = Math.max(revision, Number(saved.revision) || 0);
            state.vanIdens = initVanValues(saved.state.vanIdens);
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
        if (!Number.isFinite(packet.state.speedKph) || !(Number.isFinite(packet.state.rpm) || packet.state.rpm === null) || !Number.isFinite(packet.state.fuelPercent)) return;
        state.speedKph = Math.min(limits.speedKph, Math.max(0, packet.state.speedKph));
        state.rpm = packet.state.rpm === null ? null : Math.min(limits.rpm, Math.max(0, packet.state.rpm));
        copyDrive(packet.state);
        state.fuelPercent = packet.state.fuelPercent;
        state.exteriorTempC = Number.isFinite(packet.state.exteriorTempC) ? packet.state.exteriorTempC : 8;
        state.odometerKm = Number.isFinite(packet.state.odometerKm) ? Math.max(0, packet.state.odometerKm) : 0;
        state.tripKm = Number.isFinite(packet.state.tripKm) ? Math.max(0, packet.state.tripKm) : 0;
        state.vanIdens = initVanValues(packet.state.vanIdens);
        revision = Math.max(revision, Number(packet.revision) || 0);
        for (const [input, output, value] of [
            [speed, root.querySelector('[data-local-speed-output]'), state.speedKph],
            [rpm, root.querySelector('[data-local-rpm-output]'), state.rpm ?? '—'],
            [fuel, root.querySelector('[data-local-fuel-output]'), state.fuelPercent],
            [temperature, root.querySelector('[data-local-temperature-output]'), state.exteriorTempC],
            [odometer, null, state.odometerKm],
            [trip, null, state.tripKm],
        ]) {
            if (input instanceof HTMLInputElement && document.activeElement !== input && value !== '—') input.value = String(value);
            if (output) output.textContent = String(value);
        }
        controls?.reflect(state);
        vanControls?.querySelectorAll('[data-van-iden-field]').forEach(input => {
            const frame = state.vanIdens[input.dataset.vanIden];
            if (!frame || document.activeElement === input) return;
            const value = frame[input.dataset.vanIdenField];
            if (input.type === 'checkbox') input.checked = value === true;
            else input.value = String(value ?? '');
            const output = input.closest('.cloud-van-widget__field')?.querySelector('output');
            if (output) output.textContent = VanWidgets?.displayValue(VanWidgets.IDENS.find(item => item.id === input.dataset.vanIden)?.fields.find(field => field.key === input.dataset.vanIdenField), value) || '—';
        });
        document.dispatchEvent(new CustomEvent('blobora:cloud-simulator-state', { detail: { ...state } }));
        frame?.contentWindow?.postMessage({ ...packet, state: { ...packet.state, speedKph: state.speedKph, rpm: state.rpm, gear: state.gear, gearMode: state.gearMode, driveStatus: state.driveStatus, odometerKm: state.odometerKm, tripKm: state.tripKm, vehiclePack: packet.state.vehiclePack || vehicleConfig } }, window.location.origin);
        pulse();
    };

    const transmit = (signal, value) => transmitFields({ [signal]: value });
    const transmitFields = fields => {
        Object.assign(state, fields);
        for (const [input, output, value] of [
            [speed, root.querySelector('[data-local-speed-output]'), state.speedKph],
            [rpm, root.querySelector('[data-local-rpm-output]'), state.rpm ?? '—'],
            [fuel, root.querySelector('[data-local-fuel-output]'), state.fuelPercent],
            [temperature, root.querySelector('[data-local-temperature-output]'), state.exteriorTempC],
            [odometer, null, state.odometerKm],
            [trip, null, state.tripKm],
        ]) {
            if (input instanceof HTMLInputElement && document.activeElement !== input && value !== '—') input.value = String(value);
            if (output) output.textContent = String(value);
        }
        controls?.reflect(state);
        revision += 1;
        const packet = {
            type: 'blobora.simulator.snapshot.v1',
            protocolVersion: 1,
            sessionId,
            revision,
            state: { ...state, vehiclePack: vehicleConfig },
        };
        localStorage.setItem('blobora.cloud.simulator.revision', String(revision));
        localStorage.setItem('blobora.cloud.simulator.snapshot', JSON.stringify(packet));
        log('TX snapshot v1', JSON.stringify(packet));
        frame?.contentWindow?.postMessage(packet, window.location.origin);
        channel?.postMessage(packet);
        document.dispatchEvent(new CustomEvent('blobora:cloud-simulator-state', { detail: { ...state } }));
        log('LOCAL', 'diffusé aux onglets de même origine · rendu Launcher');
        pulse();
    };

    const mountVanSimulator = () => {
        if (!(vanControls instanceof HTMLElement) || !VanWidgets) return;
        vanControls.replaceChildren();
        state.vanIdens = initVanValues(state.vanIdens);
        const signalFieldsFor = (iden, values) => {
            const fields = { vanIdens: { ...state.vanIdens, [iden.id]: { ...values } } };
            if (iden.id === '824') { fields.speedKph = values.speedKph; fields.rpm = values.rpm; }
            if (iden.id === '8A4') { fields.exteriorTempC = values.exteriorC; fields.odometerKm = values.odometerKm; }
            if (iden.id === '4FC') fields.fuelPercent = values.fuelPercent;
            if (iden.id === '8FC') fields.odometerKm = values.odometerKm;
            return fields;
        };
        for (const iden of VanWidgets.IDENS) {
            const card = document.createElement('article');
            card.className = 'cloud-van-widget';
            card.dataset.vanIden = iden.id;
            const heading = document.createElement('header');
            heading.className = 'cloud-van-widget__heading';
            const badge = document.createElement('span');
            badge.className = 'cloud-icon cloud-icon--iden';
            badge.innerHTML = VanWidgets.glyph(iden.icon);
            const title = document.createElement('h4');
            title.textContent = iden.name;
            const code = document.createElement('code');
            code.textContent = '0x' + iden.id;
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'cloud-widget-drawer-toggle';
            toggle.setAttribute('aria-label', `Replier le widget ${iden.id}`);
            toggle.setAttribute('aria-expanded', 'true');
            heading.append(badge, title, code, toggle);
            const body = document.createElement('div');
            body.className = 'cloud-van-widget__body';
            const fields = state.vanIdens[iden.id];
            for (const field of iden.fields) {
                const wrapper = document.createElement('label');
                wrapper.className = 'cloud-van-widget__field';
                wrapper.append(document.createTextNode(field.label));
                const input = document.createElement('input');
                input.dataset.vanIden = iden.id;
                input.dataset.vanIdenField = field.key;
                if (field.type === 'boolean') {
                    input.type = 'checkbox';
                } else if (field.type === 'select') {
                    input.type = 'hidden';
                    const select = document.createElement('select');
                    select.dataset.vanIden = iden.id;
                    select.dataset.vanIdenField = field.key;
                    field.values.forEach((value, index) => {
                        const option = document.createElement('option');
                        option.value = String(index);
                        option.textContent = value;
                        select.append(option);
                    });
                    select.value = String(fields[field.key]);
                    wrapper.append(select);
                    select.addEventListener('change', () => {
                        fields[field.key] = Number(select.value);
                        transmitFields(signalFieldsFor(iden, fields));
                    });
                    const output = document.createElement('output');
                    output.textContent = VanWidgets.displayValue(field, fields[field.key]);
                    wrapper.append(output);
                    body.append(wrapper);
                    continue;
                } else {
                    input.type = 'range';
                    input.min = String(field.min);
                    input.max = String(field.max);
                    input.step = String(field.step);
                }
                input.value = String(fields[field.key]);
                const output = document.createElement('output');
                output.textContent = VanWidgets.displayValue(field, fields[field.key]);
                wrapper.append(input, output);
                input.addEventListener(input.type === 'range' ? 'input' : 'change', () => {
                    fields[field.key] = input.type === 'checkbox' ? input.checked : Number(input.value);
                    output.textContent = VanWidgets.displayValue(field, fields[field.key]);
                    transmitFields(signalFieldsFor(iden, fields));
                });
                body.append(wrapper);
            }
            if (iden.note) {
                const note = document.createElement('small');
                note.className = 'cloud-van-widget__note';
                note.textContent = iden.note;
                body.append(note);
            }
            toggle.addEventListener('click', () => {
                const expanded = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', String(expanded));
                toggle.setAttribute('aria-label', `${expanded ? 'Replier' : 'Déplier'} le widget ${iden.id}`);
                body.hidden = !expanded;
            });
            card.append(heading, body);
            vanControls.append(card);
        }
    };
    mountVanSimulator();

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
        input.value = String(Math.min(Number(input.max), state[key]));
        if (output) output.textContent = input.value;
        input.addEventListener('input', () => {
            if (output) output.textContent = input.value;
            transmit(key, Number(input.value));
        });
    };
    // CLD-24 : vitesse, régime et rapport passent par les commandes de conduite (mode lié ou libre).
    const driveRoot = root.querySelector('[data-drive-controls]');
    const speedOutput = root.querySelector('[data-local-speed-output]');
    const controls = Drive && driveRoot instanceof HTMLElement && speed instanceof HTMLInputElement && rpm instanceof HTMLInputElement
        ? Drive.mount({
            root: driveRoot,
            speed,
            rpm,
            profile,
            initial: state,
            onState: fields => {
                if (speedOutput && Number.isFinite(fields.speedKph)) speedOutput.textContent = String(fields.speedKph);
                transmitFields(fields);
            },
        })
        : null;
    if (controls) {
        speed.value = String(Math.min(Number(speed.max), state.speedKph));
        if (speedOutput) speedOutput.textContent = speed.value;
        controls.reflect(state);
    } else {
        relier(speed, speedOutput, 'speedKph');
        relier(rpm, root.querySelector('[data-local-rpm-output]'), 'rpm');
    }
    const reloadPack = () => {
        pack = window.BloboraCloudVehicleConfig?.getPack() || {};
        profile = Drive ? Drive.profilDuPack(pack) : null;
        limits = limitsOf();
        vehicleConfig = buildVehicleConfig();
        state.vehiclePack = vehicleConfig;
        if (controls && profile) controls.setProfile(profile);
        else transmitFields({ speedKph: Math.min(limits.speedKph, state.speedKph) });
        log('PACK', profile && !profile.synthetic ? profile.label : 'profil synthétique');
    };
    document.addEventListener('blobora:cloud-vehicle-config', reloadPack);
    window.addEventListener('storage', event => { if (event.key === window.BloboraCloudVehicleConfig?.key) reloadPack(); });
    relier(fuel, root.querySelector('[data-local-fuel-output]'), 'fuelPercent');
    relier(temperature, root.querySelector('[data-local-temperature-output]'), 'exteriorTempC');
    relier(odometer, null, 'odometerKm');
    relier(trip, null, 'tripKm');

    root.querySelectorAll('[data-inspector-tab]').forEach(tab => {
        tab.addEventListener('click', () => {
            const selected = tab.dataset.inspectorTab;
            root.querySelectorAll('[data-inspector-tab]').forEach(button => button.setAttribute('aria-selected', String(button === tab)));
            root.querySelectorAll('[data-inspector-panel]').forEach(panel => { panel.hidden = panel.dataset.inspectorPanel !== selected; });
        });
    });

    const arranger = root.querySelector('[data-workbench-arranger]');
    if (arranger) {
        const main = root.querySelector('.cloud-workbench__main');
        const orderList = arranger.querySelector('[data-workbench-order]');
        const columnsSelect = arranger.querySelector('[data-workbench-columns]');
        const status = arranger.querySelector('[data-workbench-arranger-status]');
        const lanes = [...root.querySelectorAll('[data-workbench-lane]')];
        const wide = root.querySelector('[data-workbench-wide]');
        const widePanels = new Set(['widget-gallery', 'simulator-inspector']);
        const storageKey = 'blobora.cloud.workbench.layout.v1';
        const defaults = { order: ['launcher', 'simulator-controls', 'vehicle-pack', 'garage', 'widget-gallery', 'simulator-inspector'], visible: ['launcher', 'simulator-controls', 'vehicle-pack', 'garage', 'widget-gallery', 'simulator-inspector'], columns: 2 };
        const readLayout = () => {
            try {
                const saved = JSON.parse(localStorage.getItem(storageKey) || 'null');
                const hasCurrentPanelIds = Array.isArray(saved?.order) && saved.order.some(id => id === 'simulator-controls' || id === 'simulator-inspector');
                const ancienDefaut = ['launcher', 'simulator-controls', 'simulator-inspector', 'vehicle-pack', 'garage', 'widget-gallery'];
                const dispositionParDefaut = hasCurrentPanelIds && ancienDefaut.every((id, index) => saved.order[index] === id);
                const order = !hasCurrentPanelIds || dispositionParDefaut ? defaults.order.slice() : defaults.order.filter(id => saved.order.includes(id)).concat(defaults.order.filter(id => !saved.order.includes(id)));
                // Un panneau ajouté depuis l'enregistrement (ex. galerie CLD-25) arrive à la fin, visible.
                return { order, visible: hasCurrentPanelIds && Array.isArray(saved?.visible) ? defaults.visible.filter(id => saved.visible.includes(id) || !saved.order.includes(id)) : defaults.visible.slice(), columns: [1, 2, 3].includes(Number(saved?.columns)) ? Number(saved.columns) : defaults.columns };
            } catch { return {...defaults, order:defaults.order.slice(), visible:defaults.visible.slice()}; }
        };
        let layout = readLayout();
        const panelFor = id => main.querySelector(`[data-workbench-panel="${id}"]`);
        const saveLayout = () => { try { localStorage.setItem(storageKey, JSON.stringify(layout)); } catch { /* La disposition reste active jusqu’au rechargement. */ } };
        const applyLayout = () => {
            main.classList.add('has-workbench-layout');
            main.style.setProperty('--workbench-columns', String(layout.columns));
            columnsSelect.value = String(layout.columns);
            let narrowIndex = 0;
            for (const id of layout.order) {
                const panel = panelFor(id);
                if (panel) {
                    if (widePanels.has(id)) wide?.append(panel);
                    else lanes[narrowIndex++ % layout.columns]?.append(panel);
                }
                const item = orderList.querySelector(`[data-arranger-item="${id}"]`);
                if (item) orderList.append(item);
                const checkbox = item?.querySelector('[data-arranger-visible]');
                if (checkbox) checkbox.checked = layout.visible.includes(id);
                if (panel) panel.hidden = !layout.visible.includes(id);
            }
        };
        const moveItem = (item, direction) => {
            const index = layout.order.indexOf(item.dataset.arrangerItem);
            const next = index + direction;
            if (index < 0 || next < 0 || next >= layout.order.length) return;
            [layout.order[index], layout.order[next]] = [layout.order[next], layout.order[index]];
            const sibling = orderList.querySelector(`[data-arranger-item="${layout.order[index]}"]`);
            if (direction < 0) orderList.insertBefore(item, sibling); else orderList.insertBefore(sibling, item);
            applyLayout(); saveLayout();
        };
        orderList.querySelectorAll('[data-arranger-item]').forEach(item => {
            item.addEventListener('dragstart', event => { event.dataTransfer?.setData('text/plain', item.dataset.arrangerItem); if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'; });
            item.addEventListener('dragover', event => { event.preventDefault(); });
            item.addEventListener('drop', event => {
                event.preventDefault();
                const source = event.dataTransfer?.getData('text/plain');
                const target = item.dataset.arrangerItem;
                const from = layout.order.indexOf(source), to = layout.order.indexOf(target);
                if (from < 0 || to < 0 || from === to) return;
                layout.order.splice(to, 0, layout.order.splice(from, 1)[0]);
                layout.order.forEach(id => { const orderedItem = orderList.querySelector(`[data-arranger-item="${id}"]`); if (orderedItem) orderList.append(orderedItem); });
                applyLayout(); saveLayout();
            });
            item.querySelectorAll('[data-arranger-move]').forEach(button => button.addEventListener('click', () => moveItem(item, button.dataset.arrangerMove === 'up' ? -1 : 1)));
            item.querySelector('[data-arranger-visible]')?.addEventListener('change', event => {
                const id = item.dataset.arrangerItem;
                layout.visible = event.target.checked ? [...new Set([...layout.visible, id])] : layout.visible.filter(value => value !== id);
                applyLayout(); saveLayout();
            });
        });
        columnsSelect.addEventListener('change', () => { layout.columns = Number(columnsSelect.value); applyLayout(); saveLayout(); });
        arranger.querySelector('[data-workbench-reset]')?.addEventListener('click', () => {
            layout = {...defaults, order:defaults.order.slice(), visible:defaults.visible.slice()};
            [...orderList.children].sort((a,b) => defaults.order.indexOf(a.dataset.arrangerItem) - defaults.order.indexOf(b.dataset.arrangerItem)).forEach(item => orderList.append(item));
            applyLayout(); saveLayout(); if (status) status.textContent = 'Disposition réinitialisée.';
        });
        applyLayout();
    }
})();
