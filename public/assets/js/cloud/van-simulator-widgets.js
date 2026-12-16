(() => {
    'use strict';

    const iconPaths = {
        car: '<path d="m4 11 2-5h12l2 5 1 2v6h-2v-2H5v2H3v-6l1-2Z"/><path d="M6 11h12M6 14h.01M18 14h.01"/>',
        engine: '<path d="M3 10h3l2-3h7l2 3h4v8h-4l-2 2H8l-2-2H3z"/><path d="M8 7V4h5M21 12h2v4h-2"/>',
        light: '<path d="M12 3a7 7 0 0 0-4 12.7V19h8v-3.3A7 7 0 0 0 12 3Z"/><path d="M9 22h6M3 10H1m4-5L3.5 3.5m13.5 1.5 2-2M21 10h2"/>',
        buttons: '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 13h8M8 17h4"/>',
        display: '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4M7 9h10m-10 4h6"/>',
        audio: '<path d="M4 10v4h4l5 4V6l-5 4H4Z"/><path d="M17 9a5 5 0 0 1 0 6m3-9a9 9 0 0 1 0 12"/>',
        climate: '<path d="M12 3v18M4.2 7.5l15.6 9M4.2 16.5l15.6-9"/><path d="m12 3 2 2m-2-2-2 2m2 16 2-2m-2 2-2-2M4.2 7.5l3 .2m-3-.2 1.2-2.7m14.4 11.7-3-.2m3 .2-1.2 2.7m-14.4-2.7 3-.2m-3 .2 1.2 2.7M19.8 7.5l-3 .2m3-.2-1.2-2.7"/>',
        wheel: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/><path d="m5.6 5.6 4.3 4.3m8.5-4.3-4.3 4.3m-7 8.5 3.5-3.5m7.8 3.5-3.5-3.5"/>',
        warning: '<path d="m12 3 10 18H2L12 3Z"/><path d="M12 9v5m0 3h.01"/>',
        lock: '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3m-4 5v2"/>',
        route: '<circle cx="6" cy="18" r="2"/><circle cx="18" cy="6" r="2"/><path d="M8 18h3a3 3 0 0 0 3-3v-1a3 3 0 0 1 3-3h1"/>',
        climatePressure: '<path d="M12 3v10"/><circle cx="12" cy="17" r="4"/><path d="M9 7h6"/>',
    };

    const bool = (key, label, icon = 'buttons') => ({ key, label, type: 'boolean', icon });
    const range = (key, label, min, max, step = 1, unit = '', icon = 'engine') => ({ key, label, type: 'range', min, max, step, unit, icon });
    const select = (key, label, values, icon = 'display') => ({ key, label, type: 'select', values, icon });
    const IDENS = [
        { id: 'E24', name: 'VIN / motorisation', icon: 'car', fields: [select('fuelFamily', 'Famille moteur', ['Inconnue', 'Essence', 'Diesel'])], note: 'Le VIN reste local et n’est jamais transmis.' },
        { id: '8A4', name: 'Moteur et combiné', icon: 'engine', fields: [bool('engineRunning', 'Moteur en marche', 'engine'), bool('reverse', 'Marche arrière', 'car'), range('coolantC', 'Température moteur', -40, 150, 1, '°C'), range('exteriorC', 'Température extérieure', -40, 60, 1, '°C'), range('odometerKm', 'Odomètre', 0, 1500000, 100, 'km')] },
        { id: '9C4', name: 'Commandes sous volant', icon: 'buttons', fields: [bool('next', 'Suivant'), bool('previous', 'Précédent'), bool('volumeUp', 'Volume +', 'audio'), bool('volumeDown', 'Volume −', 'audio'), bool('source', 'Source', 'audio'), range('wheel', 'Molette', -127, 127, 1)] },
        { id: '4FC', name: 'Éclairage et états', icon: 'light', fields: [bool('doorOpen', 'Porte ouverte', 'car'), bool('lowBeam', 'Feux de croisement', 'light'), bool('highBeam', 'Plein phare', 'light'), bool('hazard', 'Warnings', 'warning'), bool('leftIndicator', 'Clignotant gauche', 'light'), bool('rightIndicator', 'Clignotant droit', 'light'), range('fuelPercent', 'Carburant', 0, 100, 1, '%')] },
        { id: '8C4', name: 'Équipements autoradio', icon: 'audio', fields: [select('equipment', 'Équipement', ['Tuner', 'Cassette', 'CD', 'Changeur CD']), bool('present', 'Équipement présent', 'audio'), select('button', 'Commande reçue', ['Aucune', 'Volume +', 'Volume −', 'Recherche +', 'Recherche −', 'Source'], 'buttons')] },
        { id: '564', name: 'Portes et ordinateur de bord', icon: 'car', fields: [bool('driverDoor', 'Porte conducteur', 'car'), bool('passengerDoor', 'Porte passager', 'car'), bool('rearLeftDoor', 'Porte arrière gauche', 'car'), bool('rearRightDoor', 'Porte arrière droite', 'car'), bool('tailgate', 'Coffre', 'car'), range('averageSpeed', 'Vitesse moyenne', 0, 250, 1, 'km/h', 'route'), range('rangeKm', 'Autonomie', 0, 2500, 1, 'km', 'route')] },
        { id: '524', name: 'Alertes véhicule', icon: 'warning', fields: [select('alert', 'Alerte affichée', ['Aucune', 'Porte ouverte', 'Réserve carburant', 'Entretien requis', 'Température élevée', 'Défaut ESP'], 'warning'), bool('doorsLocked', 'Portes verrouillées', 'lock')] },
        { id: '824', name: 'Vitesse et régime', icon: 'engine', fields: [range('speedKph', 'Vitesse', 0, 250, 1, 'km/h'), range('rpm', 'Régime moteur', 0, 9000, 100, 'tr/min')] },
        { id: '664', name: 'Boutons du combiné', icon: 'buttons', fields: [bool('hazardButton', 'Bouton warnings', 'warning'), bool('doorsLocked', 'Verrouillage', 'lock'), range('brightness', 'Luminosité', 0, 100, 1, '%', 'display'), bool('esp', 'ESP activé', 'car'), range('fuelLitres', 'Carburant', 0, 100, 0.5, 'L')] },
        { id: '554', name: 'États autoradio', icon: 'audio', fields: [select('source', 'Source audio', ['Tuner', 'Cassette', 'CD', 'Changeur CD', 'Navigation'], 'audio'), range('frequencyMhz', 'Fréquence tuner', 87.5, 108, 0.1, 'MHz', 'audio'), select('trackState', 'Lecture', ['Arrêtée', 'Lecture', 'Pause'], 'audio')] },
        { id: '984', name: 'Langue et unités MFD', icon: 'display', fields: [select('language', 'Langue', ['Français', 'English', 'Deutsch', 'Español', 'Italiano', 'Nederlands']), select('temperatureUnit', 'Température', ['°C', '°F']), select('distanceUnit', 'Distance', ['km', 'miles']), select('timeFormat', 'Heure', ['12 h', '24 h'])] },
        { id: '4D4', name: 'Réglages audio', icon: 'audio', fields: [bool('power', 'Autoradio allumé', 'audio'), select('source', 'Source', ['Tuner', 'Cassette', 'CD', 'Changeur CD']), bool('mute', 'Silencieux', 'audio'), range('volume', 'Volume', 0, 30, 1, '', 'audio'), range('balance', 'Balance', -9, 9, 1, '', 'audio'), range('fader', 'Fader', -9, 9, 1, '', 'audio')] },
        { id: '5E4', name: 'Écran multifonction', icon: 'display', fields: [bool('displayOn', 'Écran allumé', 'display'), select('tripReset', 'Commande trajet', ['Aucune', 'Réinitialiser trajet 1', 'Réinitialiser trajet 2'], 'route')] },
        { id: '464', name: 'Climatisation', icon: 'climate', fields: [bool('aircon', 'Climatisation', 'climate'), bool('recirculation', 'Recyclage air', 'climate'), bool('rearDefrost', 'Dégivrage arrière', 'light'), range('fanSpeed', 'Ventilation rapportée', 0, 15, 1)] },
        { id: '4DC', name: 'Pression et évaporateur', icon: 'climatePressure', fields: [bool('compressor', 'Compresseur', 'climate'), range('condenserBar', 'Pression condenseur', 0, 40, 0.25, 'bar', 'climatePressure'), range('evaporatorC', 'Température évaporateur', -40, 80, 0.1, '°C', 'climate')] },
        { id: '4EC', name: 'Changeur CD', icon: 'audio', fields: [bool('cartridgePresent', 'Cartouche présente', 'audio'), select('state', 'État', ['Arrêté', 'Prêt', 'Lecture', 'Erreur'], 'audio')] },
        { id: '744', name: 'Vitesses des roues arrière', icon: 'wheel', fields: [range('leftWheelKph', 'Arrière gauche', 0, 250, 1, 'km/h', 'wheel'), range('rightWheelKph', 'Arrière droite', 0, 250, 1, 'km/h', 'wheel')] },
        { id: '8FC', name: 'Odomètre secondaire', icon: 'route', fields: [range('odometerKm', 'Kilométrage', 0, 1500000, 100, 'km', 'route')] },
        { id: '450', name: 'Commodo', icon: 'light', fields: [select('lightSwitch', 'Commande éclairage', ['Arrêt', 'Automatique', 'Veilleuses', 'Croisement', 'Plein phare']), bool('leftIndicator', 'Clignotant gauche', 'light'), bool('rightIndicator', 'Clignotant droit', 'light'), select('wiper', 'Essuie-glace', ['Arrêt', 'Intermittent', 'Lent', 'Rapide'], 'buttons'), select('audioButton', 'Commande audio', ['Aucune', 'Volume +', 'Volume −', 'Suivant', 'Précédent', 'Source'], 'audio')] },
        { id: '8EC', name: 'Commandes changeur CD', icon: 'audio', fields: [select('command', 'Commande reçue', ['Aucune', 'Marche', 'Arrêt', 'Disque suivant', 'Piste suivante', 'Piste précédente'])] },
        { id: '8D4', name: 'Commandes MFD vers autoradio', icon: 'display', fields: [select('command', 'Commande reçue', ['Aucune', 'Volume +', 'Volume −', 'Source', 'Recherche +', 'Recherche −', 'Valider', 'Retour'])] },
    ];

    const glyph = name => {
        const aliases = { speed: 'engine', fuel: 'buttons', temperature: 'climatePressure', identity: 'car' };
        return `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">${iconPaths[aliases[name] || name] || iconPaths.buttons}</svg>`;
    };
    const fieldValue = (idenState, field) => idenState && Object.prototype.hasOwnProperty.call(idenState, field.key) ? idenState[field.key] : null;
    const displayValue = (field, value) => {
        if (value === null || value === undefined) return '—';
        if (field.type === 'boolean') return value ? 'Actif' : 'Inactif';
        if (field.type === 'select') return field.values[Number(value)] ?? '—';
        return `${value}${field.unit ? ` ${field.unit}` : ''}`;
    };

    window.BloboraVanSimulatorWidgets = { IDENS, glyph, fieldValue, displayValue };
})();
