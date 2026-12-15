(() => {
    'use strict';
    const preferenceKey = 'blobora.launcher.preferences';
    const vehiclePackKey = 'blobora.cloud.vehiclePack';
    const defaults = Object.freeze({ unitSystem: 'metric', language: 'fr' });
    const readPreferences = () => {
        try {
            const value = JSON.parse(localStorage.getItem(preferenceKey) || 'null');
            return { unitSystem: value?.unitSystem === 'imperial' ? 'imperial' : 'metric', language: value?.language === 'en' ? 'en' : 'fr' };
        } catch { return { ...defaults }; }
    };
    const savePreferences = value => {
        const normalized = { unitSystem: value?.unitSystem === 'imperial' ? 'imperial' : 'metric', language: value?.language === 'en' ? 'en' : 'fr' };
        localStorage.setItem(preferenceKey, JSON.stringify(normalized));
        return normalized;
    };
    const getVehiclePack = () => {
        if (window.BLOBORA_VEHICLE_PACK && typeof window.BLOBORA_VEHICLE_PACK === 'object') return window.BLOBORA_VEHICLE_PACK;
        try {
            const pack = JSON.parse(localStorage.getItem(vehiclePackKey) || 'null');
            return pack && typeof pack === 'object' ? pack : {};
        } catch { return {}; }
    };
    const getSimulationLimits = pack => {
        const limits = pack?.simulationLimits || {};
        const positive = (value, fallback) => Number.isFinite(value) && value > 0 ? Math.round(value) : fallback;
        return { speedKph: positive(limits.speedKph, 220), rpm: positive(limits.rpm, 6000) };
    };
    window.BloboraCloudPreferences = Object.freeze({ key: preferenceKey, defaults, read: readPreferences, save: savePreferences });
    /**
     * CLD-24 : configuration dérivée du pack importé (marque, modèle, limites, seuils, powertrain.json validé).
     * Écrite à chaque import ou restauration du pack ; les autres onglets la reçoivent par l'événement storage.
     */
    const setVehiclePack = config => {
        const value = config && typeof config === 'object' ? config : {};
        try { localStorage.setItem(vehiclePackKey, JSON.stringify(value)); } catch { /* Stockage plein ou bloqué : la page courante reste à jour. */ }
        document.dispatchEvent(new CustomEvent('blobora:cloud-vehicle-config', { detail: value }));
    };
    window.BloboraCloudVehicleConfig = Object.freeze({ key: vehiclePackKey, getPack: getVehiclePack, getSimulationLimits, setPack: setVehiclePack });

    const form = document.querySelector('[data-cloud-preferences]');
    if (!(form instanceof HTMLFormElement)) return;
    const units = form.querySelector('[name="unitSystem"]');
    const language = form.querySelector('[name="language"]');
    const status = form.querySelector('[data-preferences-status]');
    const apply = prefs => {
        if (units instanceof HTMLSelectElement) units.value = prefs.unitSystem;
        if (language instanceof HTMLSelectElement) language.value = prefs.language;
    };
    apply(readPreferences());
    const save = () => {
        const prefs = savePreferences({ unitSystem: units?.value, language: language?.value });
        apply(prefs);
        if (status) status.textContent = prefs.language === 'en' ? 'Preferences saved on this device.' : 'Préférences enregistrées sur cet appareil.';
    };
    form.addEventListener('change', save);
    window.addEventListener('storage', event => { if (event.key === preferenceKey) apply(readPreferences()); });
})();
