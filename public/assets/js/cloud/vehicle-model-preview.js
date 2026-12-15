(() => {
  const input = document.querySelector('[data-cloud-car-pack]');
  const widget = document.querySelector('[data-cloud-car-model]');
  const status = document.querySelector('[data-cloud-car-pack-status]');
  const buttons = [...document.querySelectorAll('[data-cloud-car-door]')];
  const viewButtons = [...document.querySelectorAll('[data-cloud-car-view]')];
  if (!input || !widget || !status) return;

  const signals = {
    driver: 'vehicle.doors.driver',
    passenger: 'vehicle.doors.passenger',
    rearLeft: 'vehicle.doors.rearLeft',
    rearRight: 'vehicle.doors.rearRight',
    tailgate: 'vehicle.tailgate',
    hood: 'vehicle.hood'
  };
  const state = {};
  const frame = document.querySelector('[data-workbench-frame]');
  const databaseName = 'blobora-cloud-vehicle-packs';
  const databaseVersion = 1;
  let currentFile = null;
  const setDoorButtonsEnabled = enabled => buttons.forEach(button => { button.disabled = !enabled; });
  const setViewButtonsEnabled = enabled => viewButtons.forEach(button => {
    const visible = Boolean(enabled && widget.supportsView(button.dataset.cloudCarView));
    button.hidden = !visible;
    button.disabled = !visible;
    button.setAttribute('aria-pressed', String(visible && widget.view === button.dataset.cloudCarView));
  });
  widget.addEventListener('viewchange', event => {
    const view = event.detail?.view;
    if (!['side','top','cockpit'].includes(view)) return;
    setViewButtonsEnabled(Boolean(widget.packInfo));
    syncViewToLauncher(view);
  });
  const openDatabase = () => new Promise((resolve, reject) => {
    if (!('indexedDB' in window)) return reject(new Error('Stockage local indisponible.'));
    const request = indexedDB.open(databaseName, databaseVersion);
    request.onupgradeneeded = () => request.result.createObjectStore('packs');
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error || new Error('Ouverture du stockage local impossible.'));
  });
  const savePack = async file => {
    const database = await openDatabase();
    await new Promise((resolve, reject) => {
      const transaction = database.transaction('packs', 'readwrite');
      transaction.objectStore('packs').put(file, 'active');
      transaction.oncomplete = resolve;
      transaction.onerror = () => reject(transaction.error || new Error('Écriture locale impossible.'));
      transaction.onabort = () => reject(transaction.error || new Error('Écriture locale interrompue.'));
    });
    database.close();
  };
  const readPack = async () => {
    const database = await openDatabase();
    const file = await new Promise((resolve, reject) => {
      const request = database.transaction('packs', 'readonly').objectStore('packs').get('active');
      request.onsuccess = () => resolve(request.result || null);
      request.onerror = () => reject(request.error || new Error('Lecture locale impossible.'));
    });
    database.close();
    return file;
  };
  const syncViewToLauncher = (view = widget.view) => {
    if (!['side','top','cockpit'].includes(view)) return;
    try { frame?.contentDocument?.querySelectorAll('[data-car-widget-model]').forEach(model => model.setView?.(view)); } catch { /* Le message prend le relais si le document n’est pas accessible. */ }
    frame?.contentWindow?.postMessage({type:'blobora.vehicle.model.view.v1', view}, window.location.origin);
  };
  const sendPackToLauncher = () => {
    if (currentFile) frame?.contentWindow?.postMessage({type:'blobora.vehicle.model.pack.v1', file:currentFile}, window.location.origin);
    syncViewToLauncher(widget.view);
  };
  /**
   * CLD-24 : transmet au simulateur la configuration technique du pack (powertrain.json validé,
   * limites des curseurs, seuils du compte-tours). Retourne le complément du message d’état.
   */
  const publishTechnical = pack => {
    const technical = pack?.technical || {};
    const car = pack?.config?.car || {};
    const vehicle = technical.vehicle || {};
    const config = {
      ...(typeof (vehicle.brand || car.brand) === 'string' ? { brand: vehicle.brand || car.brand } : {}),
      ...(typeof (vehicle.model || car.name) === 'string' ? { model: vehicle.model || car.name } : {}),
    };
    let detail;
    const T = window.BloboraTransmission;
    if (technical.powertrainError) detail = ' · données techniques ignorées : ' + technical.powertrainError;
    else if (!technical.powertrain) detail = ' · sans données techniques (profil synthétique)';
    else if (!T) detail = ' · données techniques non lues';
    else {
      const result = T.parsePowertrain(technical.powertrain);
      if (result.ok) {
        config.powertrain = technical.powertrain;
        config.simulationLimits = T.limitsFor(result.profile);
        if (result.profile.rpmThresholds) config.rpmThresholds = result.profile.rpmThresholds;
        detail = ' · ' + result.profile.gears.length + ' rapports, ' + result.profile.speedometerMaxKph + ' km/h' + (result.warnings.length ? ' · ' + result.warnings.join(' ') : '');
      } else detail = ' · données techniques ignorées : ' + result.error;
    }
    window.BloboraCloudVehicleConfig?.setPack(config);
    return detail;
  };
  frame?.addEventListener('load', sendPackToLauncher);
  if (frame?.contentDocument?.readyState === 'complete') sendPackToLauncher();
  const restorePack = async () => {
    try {
      const stored = await readPack();
      if (!stored) return;
      currentFile = stored instanceof File ? stored : new File([stored], stored.name || 'vehicle-pack.zip', {type:'application/zip'});
      const pack = await widget.loadPack(currentFile);
      widget.setVehicleState(state, {simulated:true});
      setDoorButtonsEnabled(true);
      setViewButtonsEnabled(true);
      status.textContent = pack.name + ' · pack conservé dans ce navigateur' + publishTechnical(pack);
      sendPackToLauncher();
    } catch { /* L’import reste disponible si le stockage local est bloqué ou absent. */ }
  };
  const applyPackFile = async (file, persist = true, forwardToLauncher = true) => {
    setDoorButtonsEnabled(false);
    setViewButtonsEnabled(false);
    status.textContent = 'Lecture locale du pack…';
    try {
      const pack = await widget.loadPack(file);
      currentFile = file instanceof File ? file : new File([file], file.name || 'vehicle-pack.zip', {type:'application/zip'});
      widget.setVehicleState(state, {simulated:true});
      setViewButtonsEnabled(true);
      if (forwardToLauncher) sendPackToLauncher();
      let saved = !persist;
      if (persist) { try { await savePack(currentFile); saved = true; } catch { saved = false; } }
      setDoorButtonsEnabled(true);
      status.textContent = pack.name + ' · format ' + pack.format + (saved ? ' · conservé dans ce navigateur' : ' · fichier traité localement') + publishTechnical(pack);
    } catch (error) {
      setViewButtonsEnabled(Boolean(widget.packInfo));
      status.textContent = 'Import impossible : ' + (error && error.message ? error.message : 'erreur de lecture');
      throw error;
    }
  };

  window.addEventListener('blobora:cloud-vehicle-pack', event => {
    const file = event.detail?.file;
    if (file instanceof Blob) applyPackFile(file, true).catch(() => {});
  });

  setDoorButtonsEnabled(false);
  restorePack();
  input.addEventListener('change', async () => {
    const file = input.files && input.files[0];
    if (!file) return;
    try { await applyPackFile(file, true); } catch { /* Le statut décrit déjà l’erreur. */ }
  });

  window.addEventListener('message', event => {
    if (event.origin !== window.location.origin || event.source !== frame?.contentWindow || event.data?.type !== 'blobora.vehicle.model.pack.v1' || !(event.data.file instanceof Blob)) return;
    applyPackFile(event.data.file, true, false).catch(() => {});
  });

  // CLD-21 : la visionneuse suit la vitesse du simulateur de la page, comme le widget du Launcher.
  const applySpeed = value => widget.setSpeed?.(Number.isFinite(value) ? value : null);
  document.addEventListener('blobora:cloud-simulator-state', event => applySpeed(event.detail?.speedKph));
  try { applySpeed(JSON.parse(localStorage.getItem('blobora.cloud.simulator.snapshot') || 'null')?.state?.speedKph); } catch { /* Snapshot local invalide ignoré. */ }

  viewButtons.forEach(button => button.addEventListener('click', () => widget.setView(button.dataset.cloudCarView)));
  setViewButtonsEnabled(false);

  buttons.forEach(button => button.addEventListener('click', () => {
    if (!widget.packInfo) return;
    const signal = signals[button.dataset.cloudCarDoor];
    if (!signal) return;
    state[signal] = state[signal] !== true;
    button.setAttribute('aria-pressed', String(state[signal]));
    widget.setVehicleState(state, {simulated:true});
    frame?.contentWindow?.postMessage({type:'blobora.vehicle.model.doors.v1', state}, window.location.origin);
  }));
})();
