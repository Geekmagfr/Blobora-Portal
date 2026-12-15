(() => {
    const root = document.querySelector('[data-cloud-maintenance]');
    if (!root) return;

    const today = new Date();
    const isoToday = () => new Date().toISOString().slice(0, 10);
    const formatDate = (value) => value ? new Date(`${value}T12:00:00`).toLocaleDateString('fr-FR') : 'Non renseignée';
    const formatKm = (value) => new Intl.NumberFormat('fr-FR').format(Number(value || 0));
    const icons = { oil: '◉', inspection: '🔧', air: '⌁', cabin: '◌', fuel: '⛽', brake: '◉', timing: '◷', technical: '✓', custom: '＋' };

    let odometer = 127240;
    let selectedId = 'oil';
    let filter = 'all';
    let nextId = 1;
    const items = [
        { id: 'oil', name: 'Vidange + filtre à huile', icon: 'oil', lastDate: '2026-06-15', lastKm: 121200, everyKm: 15000, everyMonths: 12, note: 'Huile 5W-30 · vérifier la norme dans le carnet.', active: true, history: [{ date: '2026-06-15', km: 121200, note: 'Vidange et filtre remplacés.' }] },
        { id: 'inspection', name: 'Révision (inspection)', icon: 'inspection', lastDate: '2024-12-01', lastKm: 104000, everyKm: 30000, everyMonths: 24, note: '', active: true, history: [{ date: '2024-12-01', km: 104000, note: 'Révision périodique.' }] },
        { id: 'air', name: 'Filtre à air', icon: 'air', lastDate: '2025-01-15', lastKm: 115000, everyKm: 60000, everyMonths: 48, note: '', active: true, history: [{ date: '2025-01-15', km: 115000, note: '' }] },
        { id: 'cabin', name: 'Filtre d’habitacle', icon: 'cabin', lastDate: '2025-09-10', lastKm: 118000, everyKm: 30000, everyMonths: 24, note: 'Filtre à pollen.', active: true, history: [{ date: '2025-09-10', km: 118000, note: 'Filtre remplacé.' }] },
        { id: 'fuel', name: 'Filtre à gasoil', icon: 'fuel', lastDate: '2025-02-01', lastKm: 68000, everyKm: 60000, everyMonths: 0, note: '', active: true, history: [{ date: '2025-02-01', km: 68000, note: '' }] },
        { id: 'brake', name: 'Liquide de frein', icon: 'brake', lastDate: '2024-10-10', lastKm: null, everyKm: 0, everyMonths: 24, note: 'Purge complète.', active: true, history: [{ date: '2024-10-10', km: null, note: 'Liquide remplacé et circuit purgé.' }] },
        { id: 'timing', name: 'Courroie de distribution', icon: 'timing', lastDate: '2026-12-15', lastKm: 120000, everyKm: 120000, everyMonths: 60, note: 'Kit complet et pompe à eau.', active: true, history: [{ date: '2026-12-15', km: 120000, note: 'Kit complet remplacé.' }] },
        { id: 'technical', name: 'Contrôle technique', icon: 'technical', lastDate: '2024-11-28', lastKm: null, everyKm: 0, everyMonths: 24, note: '', active: true, history: [{ date: '2024-11-28', km: null, note: 'Contrôle périodique.' }] },
        { id: 'custom-demo', name: 'Pneus avant', icon: 'custom', lastDate: '2026-03-20', lastKm: 119000, everyKm: 20000, everyMonths: 36, note: 'Contrôler aussi l’usure et la pression.', active: true, history: [{ date: '2026-03-20', km: 119000, note: 'Deux pneus remplacés.' }], custom: true },
    ];

    const statusOf = (item) => {
        if (item.isDraft) return { code: 'unknown', label: 'À renseigner', detail: 'Complétez le nom et les seuils de rappel.' };
        if (!item.active) return { code: 'inactive', label: 'Désactivé', detail: 'Rappel désactivé' };
        if (!item.name.trim() || !item.lastDate || (!item.everyKm && !item.everyMonths)) return { code: 'unknown', label: 'À renseigner', detail: 'Complétez la dernière intervention et un intervalle.' };
        const remaining = [];
        if (item.everyKm > 0 && item.lastKm !== null && item.lastKm !== '') remaining.push({ kind: 'km', value: Number(item.lastKm) + Number(item.everyKm) - odometer });
        if (item.everyMonths > 0) {
            const due = new Date(`${item.lastDate}T12:00:00`);
            due.setMonth(due.getMonth() + Number(item.everyMonths));
            remaining.push({ kind: 'days', value: Math.ceil((due.getTime() - today.getTime()) / 86400000) });
        }
        if (!remaining.length) return { code: 'unknown', label: 'À renseigner', detail: 'Saisissez le kilométrage de référence ou une échéance en mois.' };
        const due = remaining.some((part) => part.value <= 0);
        const soon = remaining.some((part) => part.kind === 'km' ? part.value <= 1000 : part.value <= 30);
        const parts = remaining.map((part) => part.kind === 'km' ? `${formatKm(Math.max(0, part.value))} km` : `${Math.max(0, part.value)} j`);
        return { code: due ? 'due' : soon ? 'soon' : 'ok', label: due ? 'Échéance dépassée' : soon ? 'À prévoir bientôt' : 'À jour', detail: due ? 'Au moins un des seuils est atteint.' : `Prochaine échéance dans ${parts.join(' ou ')}.` };
    };

    const summaryText = (item) => {
        const intervals = [];
        if (item.everyKm > 0) intervals.push(`tous les ${formatKm(item.everyKm)} km`);
        if (item.everyMonths > 0) intervals.push(`tous les ${item.everyMonths} mois`);
        return `Fait le ${formatDate(item.lastDate)}${item.lastKm !== null && item.lastKm !== '' ? ` · ${formatKm(item.lastKm)} km` : ''} · ${intervals.length ? intervals.join(' / ') : 'intervalle à préciser'}`;
    };

    const visibleItems = () => items.filter((item) => {
        const status = statusOf(item).code;
        if (filter === 'all') return true;
        if (filter === 'active') return item.active;
        if (filter === 'inactive') return !item.active;
        return status === filter;
    });

    const renderList = () => {
        const list = root.querySelector('[data-maintenance-items]');
        list.replaceChildren();
        visibleItems().forEach((item) => {
            const status = statusOf(item);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'cloud-maintenance__item';
            button.dataset.maintenanceId = item.id;
            button.setAttribute('aria-current', String(item.id === selectedId));
            const icon = document.createElement('span');
            icon.className = 'cloud-maintenance__item-icon';
            icon.setAttribute('aria-hidden', 'true');
            icon.textContent = icons[item.icon] || icons.custom;
            const copy = document.createElement('span');
            copy.className = 'cloud-maintenance__item-copy';
            const title = document.createElement('strong');
            title.textContent = item.name || 'Nouvel entretien';
            const summary = document.createElement('span');
            summary.textContent = summaryText(item);
            copy.append(title, summary);
            const badge = document.createElement('span');
            badge.className = `cloud-maintenance__item-state cloud-maintenance__item-state--${status.code}`;
            badge.textContent = status.label;
            button.append(icon, copy, badge);
            button.addEventListener('click', () => { selectedId = item.id; render(); });
            list.append(button);
        });
        if (!list.childElementCount) {
            const empty = document.createElement('p');
            empty.className = 'cloud-maintenance__detail-empty';
            empty.textContent = 'Aucun entretien dans ce filtre.';
            list.append(empty);
        }
    };

    const renderDetail = () => {
        const panel = root.querySelector('[data-maintenance-detail]');
        const item = items.find((entry) => entry.id === selectedId);
        if (!item) {
            panel.innerHTML = '<div class="cloud-maintenance__detail-empty">Sélectionnez un poste pour consulter ou modifier son rappel.</div>';
            return;
        }
        const status = statusOf(item);
        const history = item.history.length
            ? `<ol>${[...item.history].reverse().map((entry) => `<li>${formatDate(entry.date)}${entry.km !== null ? ` · ${formatKm(entry.km)} km` : ''}${entry.note ? ` — ${escapeHtml(entry.note)}` : ''}</li>`).join('')}</ol>`
            : '<p>Aucune intervention enregistrée.</p>';
        panel.innerHTML = `
            <header class="cloud-maintenance__detail-header">
                <span class="cloud-maintenance__detail-icon" aria-hidden="true">${icons[item.icon] || icons.custom}</span>
                <div class="cloud-maintenance__detail-heading"><h2 id="maintenance-detail-title">${escapeHtml(item.name || 'Nouvel entretien')}</h2><p>Le rappel arrive au premier des seuils atteint. Vérifiez les valeurs dans le carnet d’entretien.</p></div>
            </header>
            <form class="cloud-maintenance__detail-body" data-maintenance-form>
                <div class="cloud-maintenance__detail-status"><span>État du rappel</span><span class="cloud-maintenance__item-state cloud-maintenance__item-state--${status.code}">${status.label}</span></div>
                <div class="cloud-maintenance__form-grid">
                    ${item.custom ? '<label class="cloud-maintenance__field cloud-maintenance__field--wide">Nom de l’entretien<input name="name" required maxlength="80" value="' + escapeAttribute(item.name) + '" placeholder="Ex. Pneus avant"></label>' : ''}
                    <label class="cloud-maintenance__field">Fait le<input name="lastDate" type="date" value="${escapeAttribute(item.lastDate || '')}"></label>
                    <label class="cloud-maintenance__field">À (km)<input name="lastKm" type="number" min="0" step="1" value="${item.lastKm ?? ''}" placeholder="Facultatif"></label>
                    <label class="cloud-maintenance__field">Tous les (km)<input name="everyKm" type="number" min="0" step="500" value="${Number(item.everyKm || 0)}"></label>
                    <label class="cloud-maintenance__field">Ou tous les (mois)<input name="everyMonths" type="number" min="0" step="1" value="${Number(item.everyMonths || 0)}"></label>
                    <label class="cloud-maintenance__field cloud-maintenance__field--wide">Note (pièce, garage, prix…) <textarea name="note" maxlength="500" placeholder="Ajouter une note">${escapeHtml(item.note || '')}</textarea></label>
                </div>
                <p class="cloud-maintenance__helper">Mettez 0 pour désactiver l’un des intervalles. Renseignez au moins un seuil pour calculer un rappel.</p>
                <section class="cloud-maintenance__history" aria-label="Historique des interventions"><h3>Historique</h3>${history}</section>
                <div class="cloud-maintenance__detail-actions">
                    <button class="cloud-maintenance__primary" type="submit">Enregistrer</button>
                    ${item.isDraft ? '<button class="cloud-maintenance__secondary" type="button" data-maintenance-cancel>Annuler</button>' : `<button class="cloud-maintenance__secondary" type="button" data-maintenance-toggle>${item.active ? 'Désactiver le rappel' : 'Activer le rappel'}</button>`}
                </div>
            </form>`;

        panel.querySelector('[data-maintenance-form]').addEventListener('submit', (event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const name = form.get('name');
            if (item.custom && !String(name || '').trim()) {
                event.currentTarget.elements.name.focus();
                return;
            }
            if (item.custom) item.name = String(name).trim();
            const previousDate = item.lastDate;
            const previousKm = item.lastKm;
            item.lastDate = String(form.get('lastDate') || '');
            item.lastKm = form.get('lastKm') === '' ? null : Number(form.get('lastKm'));
            item.everyKm = Number(form.get('everyKm') || 0);
            item.everyMonths = Number(form.get('everyMonths') || 0);
            item.note = String(form.get('note') || '').trim();
            if (item.isDraft) {
                item.isDraft = false;
                item.active = true;
            }
            if (item.lastDate && (item.lastDate !== previousDate || item.lastKm !== previousKm)) {
                item.history.push({ date: item.lastDate, km: item.lastKm, note: item.note || 'Intervention enregistrée.' });
            }
            root.querySelector('[data-maintenance-status]').textContent = 'Rappel mis à jour dans la maquette. Rien n’est envoyé au serveur.';
            render();
        });
        panel.querySelector('[data-maintenance-toggle]')?.addEventListener('click', () => {
            item.active = !item.active;
            root.querySelector('[data-maintenance-status]').textContent = `Rappel ${item.active ? 'activé' : 'désactivé'} dans la maquette.`;
            render();
        });
        panel.querySelector('[data-maintenance-cancel]')?.addEventListener('click', () => {
            items.splice(items.indexOf(item), 1);
            selectedId = items[0]?.id || null;
            root.querySelector('[data-maintenance-status]').textContent = 'Création annulée.';
            render();
        });
    };

    const renderCounts = () => {
        root.querySelector('[data-maintenance-count="due"]').textContent = items.filter((item) => statusOf(item).code === 'due').length;
        root.querySelector('[data-maintenance-count="soon"]').textContent = items.filter((item) => statusOf(item).code === 'soon').length;
        root.querySelector('[data-maintenance-count="active"]').textContent = items.filter((item) => item.active && !item.isDraft).length;
        const vehicle = root.querySelector('.cloud-maintenance__vehicle span b');
        if (vehicle) vehicle.textContent = `${formatKm(odometer)} km`;
    };

    const render = () => { renderCounts(); renderList(); renderDetail(); };
    const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
    const escapeAttribute = escapeHtml;

    root.querySelectorAll('[data-maintenance-filter]').forEach((button) => button.addEventListener('click', () => {
        filter = button.dataset.maintenanceFilter;
        root.querySelectorAll('[data-maintenance-filter]').forEach((entry) => entry.setAttribute('aria-pressed', String(entry === button)));
        renderList();
    }));
    root.querySelector('[data-maintenance-add]').addEventListener('click', () => {
        const id = `custom-${nextId++}`;
        items.push({ id, name: '', icon: 'custom', lastDate: isoToday(), lastKm: odometer, everyKm: 0, everyMonths: 12, note: '', active: false, isDraft: true, history: [], custom: true });
        selectedId = id;
        filter = 'all';
        root.querySelectorAll('[data-maintenance-filter]').forEach((entry) => entry.setAttribute('aria-pressed', String(entry.dataset.maintenanceFilter === 'all')));
        root.querySelector('[data-maintenance-status]').textContent = 'Nouvel entretien : choisissez son nom et ses seuils de rappel.';
        render();
        root.querySelector('[data-maintenance-detail] input[name="name"]')?.focus();
    });
    root.querySelector('[data-maintenance-change-mileage]').addEventListener('click', () => {
        const value = window.prompt('Kilométrage actuel du véhicule (km)', String(odometer));
        if (value === null) return;
        const parsed = Number(value.replace(/[\s\u202f]/g, ''));
        if (!Number.isFinite(parsed) || parsed < 0) {
            root.querySelector('[data-maintenance-status]').textContent = 'Saisissez un kilométrage positif.';
            return;
        }
        odometer = Math.round(parsed);
        root.querySelector('[data-maintenance-status]').textContent = 'Kilométrage de démonstration mis à jour.';
        render();
    });

    render();
})();
