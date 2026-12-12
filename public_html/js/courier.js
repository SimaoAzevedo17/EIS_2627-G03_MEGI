/**
 * Courier page (presentation tier).
 *  - WP3: polls GET offers/current every 5 s and shows the 60 s proposal with a countdown
 *  - WP2: selects several available orders and adds them to the route (capacity checked by the server)
 *         and draws the multi-stop route with OSRM
 *  - WP4: re-weighing of a parcel (POST orders/{id}/weigh)
 *  - status changes: Initiated -> In Progress -> Completed (e-POD) / Cancelled (back to the list)
 */
const alertBox = document.getElementById('courier-order-alert');
const routeSummary = document.getElementById('route-summary');
const routeOrders = document.getElementById('route-orders');
const availableList = document.getElementById('courier-available-orders');
const poolTotal = document.getElementById('pool-total');
const poolVehicle = document.getElementById('pool-vehicle');
const poolVehicleRecommendation = document.getElementById('pool-vehicle-recommendation');
const completedBody = document.getElementById('completed-orders-body');
const vehiclesBody = document.getElementById('courier-vehicles-list');
let activeRoute = null;
let availableOrders = [];
let poolVehicleManuallySelected = false;

// ------------------------------------------------------------------ map
const courierMap = PandaMap.create('courier-map');
const routeLayer = L.featureGroup().addTo(courierMap);
PandaMap.legend(courierMap, [
    [PandaMap.COLORS.start, 'Início — a minha posição'],
    [PandaMap.COLORS.origin, 'Recolha (origem da encomenda)'],
    [PandaMap.COLORS.destination, 'Entrega (destino da encomenda)'],
    [PandaMap.COLORS.return, 'Devolução à origem (RTO)']
]);

async function drawActiveRoute() {
    routeLayer.clearLayers();
    if (!activeRoute || activeRoute.stops.length === 0) {
        L.marker(PandaMap.FEUP).addTo(routeLayer).bindPopup('FEUP — posição de referência');
        courierMap.setView(PandaMap.FEUP, 13);
        return;
    }
    const start = activeRoute.start.map(Number);
    PandaMap.labelMarker(start, '▶', PandaMap.COLORS.start, 'Início').addTo(routeLayer)
        .bindPopup('Início da rota — a minha posição (última entrega)');
    const points = [start];
    const lastIndex = activeRoute.stops.length - 1;
    activeRoute.stops.forEach((stop, index) => {
        const latLng = [stop.lat, stop.long];
        const isPickup = stop.type === 'pickup';
        const isReturn = stop.type === 'return'; // WP4: parcel taken back to origin after an RTO
        const label = isPickup ? 'Recolha' : (isReturn ? 'Devolução à origem' : 'Entrega');
        const color = isPickup ? PandaMap.COLORS.origin : (isReturn ? PandaMap.COLORS.return : PandaMap.COLORS.destination);
        // Always-visible label: what to do there and for which order; the last stop is marked as the end.
        const text = `${label} #${stop.order_id}${index === lastIndex ? ' (fim)' : ''}`;
        PandaMap.labelMarker(latLng, index + 1, color, text)
            .addTo(routeLayer)
            .bindPopup(`${index + 1}. ${label} da encomenda #${stop.order_id}`);
        points.push(latLng);
    });
    const info = await PandaMap.drawRoute(courierMap, routeLayer, points);
    if (info) {
        document.getElementById('route-map-info').textContent =
            `${activeRoute.stops.length} paragens · ${UI.number(info.distanceKm, 1)} km · cerca de ${Math.round(info.durationMin)} min (OSRM).`;
    }
}

// ------------------------------------------------------------------ vehicles
function fillVehicleSelects(usableVehicles) {
    document.querySelectorAll('[data-usable-vehicles]').forEach((select) => {
        const previous = select.value;
        select.replaceChildren();
        if (usableVehicles.length === 0) {
            select.add(new Option('Sem veículos aprovados e válidos', ''));
        }
        usableVehicles.forEach((v) => {
            const label = `${v.type_name} ${v.license_plate} (${UI.number(v.max_weight_kg)} kg / ${UI.number(v.max_volume_m3, 3)} m³)`;
            const option = new Option(label, v.id);
            option.dataset.baseLabel = label;
            option.dataset.maxWeightKg = v.max_weight_kg;
            option.dataset.maxVolumeM3 = v.max_volume_m3;
            select.add(option);
        });
        // Explain why the box is locked (one active route = one vehicle).
        let note = select.parentNode.querySelector('.vehicle-lock-note');
        if (!note) {
            note = UI.el('p', '', 'field-hint vehicle-lock-note');
            select.after(note);
        }
        if (activeRoute) {
            select.value = activeRoute.vehicle_id; // the route keeps its vehicle
            select.disabled = true;
            note.textContent = `Bloqueado: a sua rota ativa #${activeRoute.id} usa ${activeRoute.type_name} ${activeRoute.license_plate}. `
                + 'As novas encomendas entram nessa rota. Para usar outro veículo, conclua ou cancele as encomendas da rota.';
            note.hidden = false;
        } else {
            select.disabled = false;
            note.hidden = true;
            if (previous) {
                select.value = previous;
            }
        }
    });
    updatePoolTotal();
}

async function loadVehicleTypes() {
    const types = await Api.get('vehicle-types');
    document.querySelectorAll('[data-vehicle-types]').forEach((select) => {
        select.replaceChildren(new Option('Selecione o tipo', ''));
        types.forEach((t) => select.add(new Option(`${t.type_name} (até ${UI.number(t.max_weight_kg)} kg / ${UI.number(t.max_volume_m3, 3)} m³)`, t.id)));
    });
}

const approvalLabels = { pending: 'Pendente', approved: 'Aprovado', rejected: 'Rejeitado' };
const docStateLabels = { ok: '', expiring: ' (expira em breve)', expired: ' (expirado)' };

function docCell(date, state, path, label) {
    const cell = UI.el('td');
    cell.append(UI.el('span', `${UI.date(date)}${docStateLabels[state]}`, `doc-state-${state}`), ' ', UI.docLink(path, label));
    return cell;
}

async function removeVehicle(vehicle) {
    const alert = document.querySelector('#new-vehicle-form .form-alert');
    if (!window.confirm(`Remover o veículo ${vehicle.license_plate} (${vehicle.model})?`)) {
        return;
    }
    try {
        await Api.del(`vehicles/${vehicle.id}`);
        UI.message(alert, `Veículo ${vehicle.license_plate} removido.`, 'success');
        loadVehicles();
        loadRoute();
    } catch (error) {
        UI.message(alert, error.message, 'error');
        alert.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

async function loadVehicles() {
    const vehicles = await Api.get('vehicles');
    vehiclesBody.replaceChildren();
    const select = document.getElementById('documents-vehicle');
    select.replaceChildren(new Option('Selecione um veículo', ''));
    if (vehicles.length === 0) {
        const row = UI.el('tr');
        const cell = UI.el('td', 'Ainda não registou veículos.');
        cell.colSpan = 7;
        row.append(cell);
        vehiclesBody.append(row);
    }
    vehicles.forEach((v) => {
        const actionsCell = UI.el('td');
        actionsCell.append(UI.button('Remover', 'approval-button', () => removeVehicle(v)));
        const row = UI.el('tr');
        row.append(
            UI.el('td', v.license_plate),
            UI.el('td', `${v.type_name} — ${v.model}`),
            UI.el('td', `${UI.number(v.max_weight_kg)} kg / ${UI.number(v.max_volume_m3, 3)} m³`),
            docCell(v.insurance_expiry_date, v.insurance_state, v.insurance_doc, 'doc.'),
            docCell(v.inspection_expiry_date, v.inspection_state, v.inspection_doc, 'doc.'),
            UI.el('td', approvalLabels[v.approval_status]),
            actionsCell
        );
        vehiclesBody.append(row);
        const option = new Option(`${v.license_plate} — ${v.model}`, v.id);
        option.dataset.insurance = v.insurance_expiry_date;
        option.dataset.inspection = v.inspection_expiry_date;
        select.add(option);
    });
}

function setupVehicleForms() {
    // Expiry dates can't be in the past (also checked by the server).
    const today = new Date().toISOString().slice(0, 10);
    document.querySelectorAll('#new-vehicle-form input[type="date"], #documents-update-form input[type="date"]')
        .forEach((input) => { input.min = today; });
    const newForm = document.getElementById('new-vehicle-form');
    newForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const alert = newForm.querySelector('.form-alert');
        if (!newForm.checkValidity()) {
            UI.message(alert, 'Preencha todos os campos obrigatórios com valores válidos.', 'error');
            newForm.reportValidity();
            return;
        }
        try {
            await Api.post('vehicles', new FormData(newForm));
            newForm.reset();
            UI.message(alert, 'Veículo enviado. Só poderá ser usado após aprovação do staff.', 'success');
            loadVehicles();
        } catch (error) {
            UI.message(alert, error.message, 'error');
        }
    });

    const docsForm = document.getElementById('documents-update-form');
    docsForm.elements.vehicle_id.addEventListener('change', () => {
        const option = docsForm.elements.vehicle_id.selectedOptions[0];
        docsForm.elements.insurance_expiry_date.value = option.dataset.insurance || '';
        docsForm.elements.inspection_expiry_date.value = option.dataset.inspection || '';
    });
    docsForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const alert = docsForm.querySelector('.form-alert');
        if (!docsForm.checkValidity()) {
            UI.message(alert, 'Preencha todos os campos obrigatórios.', 'error');
            docsForm.reportValidity();
            return;
        }
        try {
            await Api.post(`vehicles/${docsForm.elements.vehicle_id.value}/documents`, new FormData(docsForm));
            docsForm.reset();
            UI.message(alert, 'Documentos enviados. O veículo fica pendente até nova aprovação do staff.', 'success');
            loadVehicles();
            loadRoute();
        } catch (error) {
            UI.message(alert, error.message, 'error');
        }
    });
}

// ------------------------------------------------------------------ active route (WP2 + WP4)
async function orderAction(path, body, successText) {
    try {
        const result = await Api.post(path, body);
        UI.message(alertBox, result.message || successText, result.rto ? 'error' : 'success');
        await refreshOrders();
    } catch (error) {
        UI.message(alertBox, error.message, 'error');
    }
}

function buildRouteOrderCard(order) {
    const card = UI.el('article', null, 'order-card');
    const title = UI.el('h4', `#${order.id} `);
    const badge = UI.el('span', order.status_label, 'status-badge');
    badge.dataset.status = order.status;
    title.append(badge);
    card.append(title);
    card.append(UI.el('p', `Produtos: ${order.products.map((p) => `${p.description} × ${p.quantity}`).join(', ')}`));
    card.append(UI.el('p', `Declarado: ${UI.number(order.total_weight_kg)} kg · ${UI.number(order.total_volume_m3, 3)} m³`
        + (order.real_weight_kg ? ` · Pesado: ${UI.number(order.real_weight_kg)} kg` : '')));
    card.append(UI.el('p', `Recolha: ${UI.number(order.origin_lat, 5)}, ${UI.number(order.origin_long, 5)} · Entrega: ${UI.number(order.dest_lat, 5)}, ${UI.number(order.dest_long, 5)}`));

    if (order.status === 'rto_hold') {
        card.append(UI.el('p', `PARE A ENTREGA — ${order.rto_reason} A aguardar pagamento do cliente (${UI.euro(order.rto_amount_due)}).`, 'rto-notice'));
        return card;
    }

    if (order.rto_outcome === 'return') {
        card.append(UI.el('p', 'RTO pago — o cliente pediu a DEVOLUÇÃO À ORIGEM. Leve a encomenda de volta ao ponto de recolha.', 'rto-notice'));
    }

    const actions = UI.el('div', null, 'approval-actions');
    if (order.status === 'initiated') {
        actions.append(UI.button('Recolhida — iniciar entrega', 'approval-button approval-button-approve',
            () => orderAction(`orders/${order.id}/start`, {}, 'Entrega iniciada.')));
    } else if (order.status === 'in_progress') {
        const completeLabel = order.rto_outcome === 'return' ? 'Devolvida à origem — e-POD' : 'Concluir com e-POD';
        actions.append(UI.button(completeLabel, 'approval-button approval-button-approve', () => openProof(order.id)));
    }
    if (order.status === 'initiated') { // only before pickup
        actions.append(UI.button('Cancelar (devolver à lista)', 'approval-button',
            () => orderAction(`orders/${order.id}/release`, {}, 'Encomenda devolvida.')));
    }
    card.append(actions);

    // WP4 re-weighing (only once: after the parcel is weighed the form is no longer shown)
    if (order.real_weight_kg !== null && order.real_weight_kg !== undefined) {
        return card;
    }
    const weighForm = UI.el('div', null, 'inline-form');
    const label = UI.el('label', 'Peso real (kg)');
    const input = document.createElement('input');
    input.type = 'number';
    input.min = '0'; // arrows count from 0: 0.10, 0.20 ...
    UI.twoDecimals(input); // arrows go 0.10, 0.20, 0.30 ... kg
    input.id = `weigh-${order.id}`;
    label.htmlFor = input.id;
    const field = UI.el('div', null, 'field');
    field.append(label, input);
    weighForm.append(field, UI.button('Registar peso', 'secondary-button', () => {
        if (!(Number(input.value) > 0)) {
            UI.message(alertBox, 'Indique o peso real medido.', 'error');
            input.focus();
            return;
        }
        orderAction(`orders/${order.id}/weigh`, { real_weight_kg: Number(input.value) });
    }));
    card.append(weighForm);
    return card;
}

async function loadRoute() {
    const data = await Api.get('courier/route');
    activeRoute = data.route;
    fillVehicleSelects(data.vehicles);
    routeOrders.replaceChildren();
    if (!activeRoute) {
        routeSummary.textContent = 'Sem rota ativa. Aceite uma proposta ou junte encomendas disponíveis.';
    } else {
        routeSummary.textContent = `Rota #${activeRoute.id} · ${activeRoute.type_name} ${activeRoute.license_plate} · `
            + `Carga: ${UI.number(activeRoute.load.weight_kg)} / ${UI.number(activeRoute.max_weight_kg)} kg, `
            + `${UI.number(activeRoute.load.volume_m3, 3)} / ${UI.number(activeRoute.max_volume_m3, 3)} m³`;
        if (activeRoute.capacity_problem) { // WP2 capacity after re-weighing (WP4)
            routeSummary.append(document.createElement('br'), UI.el('strong', `ATENÇÃO: ${activeRoute.capacity_problem}`, 'rto-notice'));
        }
        activeRoute.orders
            .filter((o) => !['completed', 'returned'].includes(o.status))
            .forEach((order) => routeOrders.append(buildRouteOrderCard(order)));
    }
    updatePoolTotal();
    drawActiveRoute();
}

// ------------------------------------------------------------------ available orders (WP2 pooling)
function updatePoolTotal() {
    const selected = availableOrders.filter((o) => document.getElementById(`pool-${o.id}`)?.checked);
    const weight = selected.reduce((sum, o) => sum + Number(o.real_weight_kg ?? o.total_weight_kg), 0);
    const volume = selected.reduce((sum, o) => sum + Number(o.total_volume_m3), 0);
    const routeLoad = activeRoute?.load ?? { weight_kg: 0, volume_m3: 0 };
    const totalWeight = Number(routeLoad.weight_kg) + weight;
    const totalVolume = Number(routeLoad.volume_m3) + volume;
    const recommendedVehicle = !activeRoute && selected.length
        ? findRecommendedVehicle(totalWeight, totalVolume)
        : null;

    updateRecommendedVehicleOption(recommendedVehicle);
    if (recommendedVehicle && !poolVehicleManuallySelected) {
        poolVehicle.value = recommendedVehicle.value;
    }

    if (activeRoute) {
        poolVehicleRecommendation.hidden = false;
        poolVehicleRecommendation.textContent = `A rota ativa mantém o veículo ${activeRoute.type_name} ${activeRoute.license_plate}. A capacidade considera a carga existente e as encomendas selecionadas.`;
    } else if (selected.length && !recommendedVehicle) {
        poolVehicleRecommendation.hidden = false;
        poolVehicleRecommendation.textContent = 'Nenhum veículo aprovado e válido suporta o peso e o volume desta seleção.';
    } else if (recommendedVehicle) {
        poolVehicleRecommendation.hidden = false;
        const recommendation = recommendedVehicle.dataset.baseLabel;
        poolVehicleRecommendation.textContent = poolVehicle.value === recommendedVehicle.value
            ? `Recomendado para esta carga: ${recommendation}.`
            : `Recomendado para esta carga: ${recommendation}. A sua escolha atual foi mantida.`;
    } else {
        poolVehicleRecommendation.textContent = '';
        poolVehicleRecommendation.hidden = true;
    }

    const vehicleOption = poolVehicle.selectedOptions[0];
    const capacity = activeRoute
        ? { weight: Number(activeRoute.max_weight_kg), volume: Number(activeRoute.max_volume_m3) }
        : {
            weight: Number(vehicleOption?.dataset.maxWeightKg),
            volume: Number(vehicleOption?.dataset.maxVolumeM3)
        };

    updateCapacityMeter('weight', totalWeight, capacity.weight, 'kg', 2);
    updateCapacityMeter('volume', totalVolume, capacity.volume, 'm³', 3);

    if (!Number.isFinite(capacity.weight) || capacity.weight <= 0
        || !Number.isFinite(capacity.volume) || capacity.volume <= 0) {
        poolTotal.textContent = 'Selecione um veículo aprovado e válido para consultar a capacidade.';
        return;
    }

    const overCapacity = totalWeight > capacity.weight || totalVolume > capacity.volume;
    const nearCapacity = totalWeight > capacity.weight * 0.8 || totalVolume > capacity.volume * 0.8;
    const loadSummary = selected.length
        ? activeRoute
            ? `Carga da rota ativa + ${selected.length} encomenda(s) selecionada(s).`
            : `${selected.length} encomenda(s) selecionada(s).`
        : activeRoute
            ? 'A mostrar a carga atual da rota; ainda não selecionou novas encomendas.'
            : 'Selecione encomendas para ver a carga total prevista.';
    const status = overCapacity
        ? 'Capacidade do veículo excedida. '
        : (nearCapacity ? 'Atenção: carga acima de 80% da capacidade. ' : '');
    poolTotal.textContent = `${status}${loadSummary}`;
}

function findRecommendedVehicle(weight, volume) {
    return Array.from(poolVehicle.options)
        .filter((option) => {
            const maxWeight = Number(option.dataset.maxWeightKg);
            const maxVolume = Number(option.dataset.maxVolumeM3);
            return option.value !== '' && Number.isFinite(maxWeight) && maxWeight > 0
                && Number.isFinite(maxVolume) && maxVolume > 0
                && maxWeight >= weight && maxVolume >= volume;
        })
        .sort((a, b) => Number(a.dataset.maxWeightKg) - Number(b.dataset.maxWeightKg)
            || Number(a.dataset.maxVolumeM3) - Number(b.dataset.maxVolumeM3))[0] ?? null;
}

function updateRecommendedVehicleOption(recommendedVehicle) {
    Array.from(poolVehicle.options).forEach((option) => {
        if (option.dataset.baseLabel) {
            option.textContent = option === recommendedVehicle
                ? `${option.dataset.baseLabel} — Recomendado`
                : option.dataset.baseLabel;
        }
    });
}

function updateCapacityMeter(metric, total, limit, unit, decimals) {
    const meter = document.getElementById(`pool-${metric}-meter`);
    const progress = document.getElementById(`pool-${metric}-progress`);
    const label = document.getElementById(`pool-${metric}-label`);
    if (!Number.isFinite(limit) || limit <= 0) {
        meter.dataset.state = 'normal';
        progress.value = 0;
        progress.setAttribute('aria-valuetext', 'Capacidade indisponível');
        label.textContent = 'Limite indisponível';
        return;
    }

    const percentage = total / limit * 100;
    const state = percentage > 100 ? 'over' : (percentage > 80 ? 'warning' : 'normal');
    meter.dataset.state = state;
    progress.value = Math.min(percentage, 100);
    progress.setAttribute('aria-valuetext', `${UI.number(total, decimals)} / ${UI.number(limit, decimals)} ${unit}`);
    label.textContent = `${UI.number(total, decimals)} / ${UI.number(limit, decimals)} ${unit} · ${UI.number(percentage, 0)}%`;
}

async function loadAvailable() {
    const checkedIds = Array.from(availableList.querySelectorAll('input:checked'), (c) => c.value);
    availableOrders = await Api.get('courier/available-orders');
    availableList.replaceChildren();
    if (availableOrders.length === 0) {
        availableList.append(UI.el('p', 'Não existem encomendas disponíveis neste momento.'));
    }
    availableOrders.forEach((order) => {
        const card = UI.el('article', null, 'order-card pool-option');
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.id = `pool-${order.id}`;
        checkbox.value = order.id;
        checkbox.checked = checkedIds.includes(String(order.id)); // keep the selection on refresh
        checkbox.addEventListener('change', () => {
            poolVehicleManuallySelected = false;
            updatePoolTotal();
        });
        const body = UI.el('div');
        const label = UI.el('label', `#${order.id} — ${UI.number(order.total_weight_kg)} kg · ${UI.number(order.total_volume_m3, 3)} m³ · ${UI.number(order.distance_km)} km`);
        label.htmlFor = checkbox.id;
        const heading = UI.el('h4');
        heading.append(label);
        body.append(heading);
        body.append(UI.el('p', `Produtos: ${order.products.map((p) => `${p.description} × ${p.quantity}`).join(', ')}`));
        body.append(UI.el('p', `Recolha: ${UI.number(order.origin_lat, 5)}, ${UI.number(order.origin_long, 5)} · Entrega: ${UI.number(order.dest_lat, 5)}, ${UI.number(order.dest_long, 5)}`));
        card.append(checkbox, body);
        availableList.append(card);
    });
    updatePoolTotal();
}

document.getElementById('pool-submit').addEventListener('click', async () => {
    const orderIds = Array.from(availableList.querySelectorAll('input[type="checkbox"]:checked'), (c) => Number(c.value));
    if (orderIds.length === 0) {
        UI.message(alertBox, 'Selecione pelo menos uma encomenda.', 'error');
        return;
    }
    const vehicleId = Number(document.getElementById('pool-vehicle').value);
    try {
        await Api.post('courier/route/orders', { vehicle_id: vehicleId, order_ids: orderIds });
        if (currentOffer && orderIds.includes(Number(currentOffer.order_id))) {
            showOffer(null); // the offered order is now on the route: the proposal is closed
        }
        UI.message(alertBox, `${orderIds.length} encomenda(s) adicionada(s) à rota.`, 'success');
        await refreshOrders();
    } catch (error) {
        UI.message(alertBox, error.message, 'error'); // e.g. capacity exceeded
    }
});

poolVehicle.addEventListener('change', () => {
    poolVehicleManuallySelected = true;
    updatePoolTotal();
});

// ------------------------------------------------------------------ history
async function loadHistory() {
    const orders = await Api.get('courier/history');
    completedBody.replaceChildren();
    orders.forEach((order) => {
        const row = UI.el('tr');
        const returned = order.status === 'returned'; // WP4: taken back to the origin
        row.append(
            UI.el('td', `#${order.id}`),
            UI.el('td', returned
                ? `${UI.number(order.origin_lat, 4)}, ${UI.number(order.origin_long, 4)} (origem)`
                : `${UI.number(order.dest_lat, 4)}, ${UI.number(order.dest_long, 4)}`),
            UI.el('td', UI.date(order.completed_at)),
            UI.el('td', returned ? 'Devolvida à origem' : 'Concluída', returned ? '' : 'order-status-completed')
        );
        completedBody.append(row);
    });
}

async function refreshOrders() {
    try {
        await Promise.all([loadRoute(), loadAvailable(), loadHistory()]);
    } catch (error) {
        UI.message(alertBox, error.message, 'error');
    }
}

// ------------------------------------------------------------------ WP3 offers (60 s window)
const offerSection = document.getElementById('offer-section');
const offerCountdown = document.getElementById('offer-countdown');
const offerDetails = document.getElementById('offer-details');
let currentOffer = null;
let offerDeadline = 0;

function showOffer(offer) {
    if (!offer) {
        currentOffer = null;
        offerSection.hidden = true;
        return;
    }
    if (!currentOffer || currentOffer.id !== offer.id) {
        offerDeadline = Date.now() + offer.seconds_left * 1000;
    }
    currentOffer = offer;
    offerDetails.replaceChildren(
        UI.el('p', `Encomenda #${offer.order_id} · ${UI.number(offer.total_weight_kg)} kg · ${UI.number(offer.total_volume_m3, 3)} m³`),
        UI.el('p', `Está a ${UI.number(offer.distance_to_pickup_km)} km da recolha · percurso de ${UI.number(offer.distance_km)} km · ${UI.euro(offer.price)}`)
    );
    offerSection.hidden = false;
}

async function pollOffer() {
    try {
        const data = await Api.get('offers/current');
        showOffer(data.offer);
        await loadAvailable(); // offers change which orders can be pooled (WP2 + WP3)
    } catch (error) {
        // ignore temporary network errors; next poll tries again
    }
}

setInterval(() => {
    if (!currentOffer) {
        return;
    }
    const seconds = Math.max(0, Math.round((offerDeadline - Date.now()) / 1000));
    offerCountdown.textContent = `${seconds} s`;
    if (seconds === 0) {
        showOffer(null);
        UI.message(alertBox, 'A proposta expirou e foi enviada ao próximo estafeta.', 'error');
    }
}, 1000);

document.getElementById('offer-accept').addEventListener('click', async () => {
    try {
        await Api.post(`offers/${currentOffer.id}/accept`, { vehicle_id: Number(document.getElementById('offer-vehicle').value) });
        UI.message(alertBox, `Proposta aceite: encomenda #${currentOffer.order_id} adicionada à rota.`, 'success');
        showOffer(null);
        await refreshOrders();
    } catch (error) {
        UI.message(alertBox, error.message, 'error');
    }
});

document.getElementById('offer-decline').addEventListener('click', async () => {
    try {
        await Api.post(`offers/${currentOffer.id}/decline`);
        UI.message(alertBox, 'Proposta recusada.', 'success');
        showOffer(null);
    } catch (error) {
        UI.message(alertBox, error.message, 'error');
    }
});

// ------------------------------------------------------------------ e-POD (signature canvas from Sprint 1)
const epodSection = document.getElementById('epod-section');
const deliveryProofOrder = document.getElementById('delivery-proof-order');
const epodFeedback = document.getElementById('epod-feedback');
const signatureCanvas = document.getElementById('signature-canvas');
const signatureContext = signatureCanvas.getContext('2d');
const photoInput = document.getElementById('delivery-photo');
let drawing = false;
let hasSignature = false;
let proofOrderId = null;

function openProof(orderId) {
    proofOrderId = orderId;
    deliveryProofOrder.textContent = `#${orderId}`;
    signatureContext.clearRect(0, 0, signatureCanvas.width, signatureCanvas.height);
    photoInput.value = '';
    hasSignature = false;
    UI.message(epodFeedback, '');
    epodSection.hidden = false;
    epodSection.scrollIntoView({ behavior: 'smooth' });
    signatureCanvas.focus();
}

function getCanvasPoint(event) {
    const bounds = signatureCanvas.getBoundingClientRect();
    return {
        x: (event.clientX - bounds.left) * signatureCanvas.width / bounds.width,
        y: (event.clientY - bounds.top) * signatureCanvas.height / bounds.height
    };
}

signatureCanvas.addEventListener('pointerdown', (event) => {
    drawing = true;
    hasSignature = true;
    signatureCanvas.setPointerCapture(event.pointerId);
    const point = getCanvasPoint(event);
    signatureContext.beginPath();
    signatureContext.moveTo(point.x, point.y);
});
signatureCanvas.addEventListener('pointermove', (event) => {
    if (!drawing) {
        return;
    }
    const point = getCanvasPoint(event);
    signatureContext.lineTo(point.x, point.y);
    signatureContext.strokeStyle = '#1d2939';
    signatureContext.lineWidth = 2;
    signatureContext.lineCap = 'round';
    signatureContext.stroke();
});
signatureCanvas.addEventListener('pointerup', () => { drawing = false; });
signatureCanvas.addEventListener('pointercancel', () => { drawing = false; });

document.getElementById('clear-signature').addEventListener('click', () => {
    signatureContext.clearRect(0, 0, signatureCanvas.width, signatureCanvas.height);
    hasSignature = false;
});

document.getElementById('submit-epod').addEventListener('click', async () => {
    if (!hasSignature && photoInput.files.length === 0) {
        UI.message(epodFeedback, 'Desenhe uma assinatura ou selecione uma fotografia antes de concluir.', 'error');
        return;
    }
    const data = new FormData();
    if (hasSignature) {
        data.append('signature', signatureCanvas.toDataURL('image/png'));
    }
    if (photoInput.files.length > 0) {
        data.append('photo', photoInput.files[0]);
    }
    try {
        const result = await Api.post(`orders/${proofOrderId}/complete`, data);
        epodSection.hidden = true;
        UI.message(alertBox, result.status === 'returned'
            ? `Encomenda #${proofOrderId} devolvida à origem (RTO).`
            : `Encomenda #${proofOrderId} entregue e concluída.`, 'success');
        proofOrderId = null;
        await refreshOrders();
    } catch (error) {
        UI.message(epodFeedback, error.message, 'error');
    }
});

// ------------------------------------------------------------------ start
UI.tabs('.courier-tab', (tab) => {
    if (tab.id === 'courier-orders-tab') {
        courierMap.invalidateSize();
    }
});
setupVehicleForms();
loadVehicleTypes();
loadVehicles();
refreshOrders();
pollOffer();
setInterval(pollOffer, 5000); // also refreshes the available orders
