/**
 * Staff page (presentation tier): approve couriers and vehicles, see document alerts.
 */
const courierList = document.getElementById('courier-approvals-list');
const courierAlert = document.getElementById('courier-approvals-alert');
const vehicleList = document.getElementById('vehicle-approvals-list');
const vehicleAlert = document.getElementById('staff-vehicle-alert');
const vehicleFilter = document.getElementById('vehicle-document-filter');
const filterResult = document.getElementById('vehicle-filter-result');
let vehicles = [];

function emptyRow(tbody, text, columns) {
    const row = UI.el('tr');
    const cell = UI.el('td', text);
    cell.colSpan = columns;
    row.append(cell);
    tbody.append(row);
}

// ------------------------------------------------------------------ couriers
async function loadCouriers() {
    try {
        const couriers = await Api.get('users?role=courier&status=pending');
        courierList.replaceChildren();
        if (couriers.length === 0) {
            emptyRow(courierList, 'Não existem estafetas por aprovar.', 5);
        }
        couriers.forEach((courier) => {
            const row = UI.el('tr');
            const docs = UI.el('td');
            docs.append(
                UI.docLink(courier.driving_license_doc, 'Carta'), ' · ', UI.docLink(courier.citizen_card_doc, 'CC'),
                UI.el('div', `CC n.º ${courier.citizen_card_number || '—'} (válido até ${UI.date(courier.citizen_card_expiry)})`),
                UI.el('div', `Carta n.º ${courier.driving_license_number || '—'}`)
            );
            const actions = UI.el('div', null, 'approval-actions');
            actions.append(
                UI.button('Aprovar', 'approval-button approval-button-approve', () => reviewCourier(courier, 'active')),
                UI.button('Rejeitar', 'approval-button', () => reviewCourier(courier, 'rejected'))
            );
            const actionsCell = UI.el('td');
            actionsCell.append(actions);
            row.append(UI.el('td', courier.name), UI.el('td', courier.email), UI.el('td', UI.date(courier.created_at)), docs, actionsCell);
            courierList.append(row);
        });
    } catch (error) {
        UI.message(courierAlert, error.message, 'error');
    }
}

async function reviewCourier(courier, decision) {
    try {
        await Api.post(`users/${courier.id}/review`, { decision });
        UI.message(courierAlert, `${courier.name} ${decision === 'active' ? 'aprovado' : 'rejeitado'}.`, 'success');
        loadCouriers();
    } catch (error) {
        UI.message(courierAlert, error.message, 'error');
    }
}

// ------------------------------------------------------------------ vehicles
const stateText = { ok: '', expiring: 'A expirar', expired: 'Expirado' };
const approvalText = { pending: 'Pendente', approved: 'Aprovado', rejected: 'Rejeitado' };

function docCell(date, state, path) {
    const cell = UI.el('td');
    if (state !== 'ok') {
        cell.append(UI.el('span', stateText[state], state === 'expired' ? 'alert-badge' : 'alert-text'), ' ');
    }
    cell.append(UI.el('span', UI.date(date)), ' ', UI.docLink(path, 'doc.'));
    return cell;
}

function matchesFilter(vehicle) {
    switch (vehicleFilter.value) {
        case 'pending': return vehicle.approval_status === 'pending';
        case 'expired': return vehicle.insurance_state === 'expired' || vehicle.inspection_state === 'expired';
        case 'expiring': return vehicle.insurance_state === 'expiring' || vehicle.inspection_state === 'expiring';
        default: return true;
    }
}

function renderVehicles() {
    vehicleList.replaceChildren();
    const visible = vehicles.filter(matchesFilter);
    visible.forEach((v) => {
        const row = UI.el('tr');
        const actionsCell = UI.el('td');
        if (v.approval_status !== 'approved') {
            actionsCell.append(UI.button('Aprovar', 'approval-button approval-button-approve', () => reviewVehicle(v, 'approved')));
        }
        if (v.approval_status !== 'rejected') {
            actionsCell.append(UI.button('Rejeitar', 'approval-button', () => reviewVehicle(v, 'rejected')));
        }
        row.append(
            UI.el('td', `${v.license_plate} — ${v.type_name} ${v.model}`),
            UI.el('td', v.courier_name),
            docCell(v.insurance_expiry_date, v.insurance_state, v.insurance_doc),
            docCell(v.inspection_expiry_date, v.inspection_state, v.inspection_doc),
            UI.el('td', approvalText[v.approval_status]),
            actionsCell
        );
        vehicleList.append(row);
    });
    if (visible.length === 0) {
        emptyRow(vehicleList, 'Nenhum veículo corresponde ao filtro.', 6);
    }
    filterResult.textContent = visible.length === 1 ? '1 veículo apresentado.' : `${visible.length} veículos apresentados.`;
}

async function loadVehicles() {
    try {
        vehicles = await Api.get('vehicles');
        renderVehicles();
        // Staff alert (Sprint 1 requirement): pending documents and expired/expiring certificates.
        const pending = vehicles.filter((v) => v.approval_status === 'pending').length;
        const alerts = await Api.get('vehicles/alerts');
        const expired = alerts.filter((v) => v.insurance_state === 'expired' || v.inspection_state === 'expired').length;
        const parts = [];
        if (pending) parts.push(`${pending} veículo(s) com documentos por verificar`);
        if (expired) parts.push(`${expired} veículo(s) com documentação expirada`);
        if (alerts.length - expired) parts.push(`${alerts.length - expired} a expirar nos próximos 30 dias`);
        UI.message(document.getElementById('staff-alerts'), parts.length ? `Alertas: ${parts.join(' · ')}.` : '', parts.length ? 'error' : null);
    } catch (error) {
        UI.message(vehicleAlert, error.message, 'error');
    }
}

async function reviewVehicle(vehicle, decision) {
    try {
        await Api.post(`vehicles/${vehicle.id}/review`, { decision });
        UI.message(vehicleAlert, `Veículo ${vehicle.license_plate} ${decision === 'approved' ? 'aprovado' : 'rejeitado'}.`, 'success');
        loadVehicles();
    } catch (error) {
        UI.message(vehicleAlert, error.message, 'error');
    }
}

vehicleFilter.addEventListener('change', renderVehicles);
UI.tabs('.dashboard-tab');
loadCouriers();
loadVehicles();
