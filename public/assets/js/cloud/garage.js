(() => {
  const garage = document.querySelector('[data-cloud-garage]');
  if (!garage) return;
  const status = garage.querySelector('[data-cloud-garage-status]');

  garage.querySelectorAll('[data-cloud-garage-load]').forEach(button => {
    button.addEventListener('click', async () => {
      button.disabled = true;
      if (status) status.textContent = 'Chargement du pack…';
      try {
        const response = await fetch(`/cloud/packs/${button.dataset.cloudGarageLoad}`, {credentials: 'same-origin'});
        if (!response.ok) throw new Error('Téléchargement du pack impossible.');
        const archive = await response.blob();
        const titre = button.closest('.cloud-garage-pack')?.querySelector('h3')?.textContent?.trim() || 'Pack voiture';
        const file = new File([archive], `${titre}.zip`, {type: 'application/zip'});
        window.dispatchEvent(new CustomEvent('blobora:cloud-vehicle-pack', {detail: {file}}));
        if (status) status.textContent = `${titre} envoyé à la visionneuse du Poste de travail.`;
      } catch (error) {
        if (status) status.textContent = error instanceof Error ? error.message : 'Échec du chargement.';
      } finally {
        button.disabled = false;
      }
    });
  });

  const form = garage.querySelector('[data-cloud-garage-upload]');
  const file = form?.querySelector('[data-cloud-garage-file]');
  const select = form?.querySelector('[data-cloud-garage-select]');
  select?.addEventListener('click', () => {
    if (file instanceof HTMLInputElement) {
      file.value = '';
      file.click();
    }
  });
  file?.addEventListener('change', () => {
    if (file instanceof HTMLInputElement && file.files?.length) form?.requestSubmit();
  });
  form?.addEventListener('submit', async event => {
    event.preventDefault();
    if (!(form instanceof HTMLFormElement)) return;
    const bouton = form.querySelector('[data-cloud-garage-select]');
    if (bouton instanceof HTMLButtonElement) bouton.disabled = true;
    if (status) status.textContent = 'Téléversement du pack…';
    try {
      const response = await fetch(form.action, {method: 'POST', body: new FormData(form), credentials: 'same-origin'});
      const resultat = await response.json();
      if (!response.ok) throw new Error(resultat.erreur || 'Échec de l’ajout au Garage.');
      window.location.reload();
    } catch (error) {
      if (status) status.textContent = error instanceof Error ? error.message : 'Échec de l’ajout au Garage.';
      if (bouton instanceof HTMLButtonElement) bouton.disabled = false;
    }
  });
})();
