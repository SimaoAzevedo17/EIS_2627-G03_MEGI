/**
 * Admin page (presentation tier): KPI dashboard, staff approvals, pricing, CSV.
 */
const kpiGrid = document.getElementById('kpi-grid');
const monthNames = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
const statusInfo = {
    completed: ['Concluídas', 'status-completed'],
    returned: ['Devolvidas (RTO)', 'status-cancelled'],
    initiated: ['Aceites', 'status-progress'],
    in_progress: ['Em curso', 'status-progress'],
    pending: ['À espera de estafeta', 'status-pending'],
    awaiting_payment: ['A aguardar pagamento', 'status-pending'],
    rto_hold: ['Retidas (RTO)', 'status-cancelled'],
    cancelled: ['Canceladas', 'status-cancelled']
};

function kpi(label, value) {
    const card = UI.el('article', null, 'kpi-card');
    card.append(UI.el('p', label, 'kpi-label'), UI.el('p', value, 'kpi-value'));
    kpiGrid.append(card);
}

/** Draws a bar chart in an <ol class="bar-chart"> using the Sprint 1 styles. */
function barChart(list, rows, valueKey, format) {
    list.replaceChildren();
    list.style.gridTemplateColumns = `repeat(${Math.max(rows.length, 1)}, minmax(0, 1fr))`;
    const max = Math.max(...rows.map((r) => Number(r[valueKey])), 1);
    rows.forEach((row, index) => {
        const value = Number(row[valueKey]);
        const [year, month] = row.month.split('-');
        const item = UI.el('li');
        const track = UI.el('span', null, 'bar-track');
        const fill = UI.el('span', null, index === rows.length - 1 ? 'bar-fill bar-fill-highlight' : 'bar-fill');
        fill.style.setProperty('--bar-height', `${Math.round(value * 100 / max)}%`);
        track.append(fill);
        item.append(UI.el('span', format(value), 'bar-value'), track, UI.el('span', `${monthNames[month - 1]} ${year.slice(2)}`, 'bar-label'));
        list.append(item);
    });
    if (rows.length === 0) {
        list.append(UI.el('li', 'Sem dados.'));
    }
}

function statusChart(byStatus, total) {
    const chart = document.getElementById('status-chart');
    const legend = document.getElementById('status-legend');
    chart.replaceChildren();
    legend.replaceChildren();
    Object.entries(statusInfo).forEach(([status, [label, cssClass]]) => {
        const count = byStatus[status] || 0;
        const percent = total ? (count * 100 / total) : 0;
        const segment = UI.el('span', null, `status-segment ${cssClass}`);
        segment.style.setProperty('--segment-size', `${percent}%`);
        chart.append(segment);
        const item = UI.el('li');
        item.append(UI.el('span', null, `legend-swatch ${cssClass}`), UI.el('span', label), UI.el('strong', `${count} · ${Math.round(percent)}%`));
        legend.append(item);
    });
    chart.setAttribute('aria-label', `Distribuição de ${total} encomendas por estado`);
}

async function loadStats() {
    try {
        const s = await Api.get('stats/admin');
        kpiGrid.replaceChildren();
        kpi('Encomendas concluídas', s.orders_completed);
        kpi('Em trânsito', s.orders_in_transit);
        kpi('Estafetas ativos', s.active_couriers);
        kpi('Receita (12 meses)', UI.euro(s.revenue_total));
        kpi('Tempo médio de entrega', s.avg_delivery_minutes === null ? '—' : `${Math.round(s.avg_delivery_minutes)} min`);
        kpi('Taxa de incidentes RTO', `${UI.number(s.rto_rate_percent, 1)}% (${s.rto_incidents})`);

        barChart(document.getElementById('revenue-chart'), s.revenue_by_month, 'revenue', (v) => `${Math.round(v)} €`);
        barChart(document.getElementById('orders-chart'), s.orders_by_month, 'total', (v) => v);
        statusChart(s.orders_by_status, s.orders_total);

        const table = document.getElementById('vehicles-by-type');
        table.replaceChildren();
        const roleNames = { client: 'Clientes', courier: 'Estafetas', staff: 'Staff', admin: 'Administradores' };
        s.vehicles_by_type.forEach((t) => {
            const row = UI.el('tr');
            row.append(UI.el('th', `Veículos: ${t.type_name}`), UI.el('td', t.total));
            table.append(row);
        });
        s.users_by_role.forEach((r) => {
            const row = UI.el('tr');
            row.append(UI.el('th', roleNames[r.role] || r.role), UI.el('td', r.total));
            table.append(row);
        });
    } catch (error) {
        UI.message(document.getElementById('kpi-alert'), error.message, 'error');
    }
}

// ------------------------------------------------------------------ staff approvals
const staffList = document.getElementById('staff-approvals-list');
const staffAlert = document.getElementById('staff-approvals-alert');

async function loadPendingStaff() {
    try {
        const staff = await Api.get('users?role=staff&status=pending');
        staffList.replaceChildren();
        if (staff.length === 0) {
            const row = UI.el('tr');
            const cell = UI.el('td', 'Não existem pedidos pendentes.');
            cell.colSpan = 4;
            row.append(cell);
            staffList.append(row);
        }
        staff.forEach((member) => {
            const actions = UI.el('div', null, 'approval-actions');
            actions.append(
                UI.button('Aprovar', 'approval-button approval-button-approve', () => reviewStaff(member, 'active')),
                UI.button('Rejeitar', 'approval-button', () => reviewStaff(member, 'rejected'))
            );
            const actionsCell = UI.el('td');
            actionsCell.append(actions);
            const row = UI.el('tr');
            row.append(UI.el('td', member.name), UI.el('td', member.email), UI.el('td', UI.date(member.created_at)), actionsCell);
            staffList.append(row);
        });
    } catch (error) {
        UI.message(staffAlert, error.message, 'error');
    }
}

async function reviewStaff(member, decision) {
    try {
        await Api.post(`users/${member.id}/review`, { decision });
        UI.message(staffAlert, `${member.name} ${decision === 'active' ? 'aprovado' : 'rejeitado'}.`, 'success');
        loadPendingStaff();
        loadStats();
    } catch (error) {
        UI.message(staffAlert, error.message, 'error');
    }
}

// ------------------------------------------------------------------ pricing
const pricingForm = document.getElementById('pricing-form');

function fillPricing(rates) {
    pricingForm.elements.base_fee.value = rates.base_fee;
    pricingForm.elements.rate_km.value = rates.rate_km;
    pricingForm.elements.rate_kg.value = rates.rate_kg;
    document.getElementById('pricing-updated').textContent = `Última alteração: ${UI.dateTime(rates.updated_at)}`;
}

pricingForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const alert = pricingForm.querySelector('.form-alert');
    if (!pricingForm.checkValidity()) {
        UI.message(alert, 'Preencha os três valores (números positivos).', 'error');
        pricingForm.reportValidity();
        return;
    }
    try {
        fillPricing(await Api.put('pricing', {
            base_fee: Number(pricingForm.elements.base_fee.value),
            rate_km: Number(pricingForm.elements.rate_km.value),
            rate_kg: Number(pricingForm.elements.rate_kg.value)
        }));
        UI.message(alert, 'Preçário atualizado.', 'success');
    } catch (error) {
        UI.message(alert, error.message, 'error');
    }
});

// ------------------------------------------------------------------ CSV import
const csvForm = document.getElementById('csv-import-form');
csvForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const alert = csvForm.querySelector('.form-alert');
    if (!csvForm.checkValidity()) {
        UI.message(alert, 'Escolha o tipo de dados e o ficheiro CSV.', 'error');
        return;
    }
    try {
        const result = await Api.post('csv/import', new FormData(csvForm));
        const text = `${result.imported} registo(s) importado(s).` + (result.errors.length ? ` Erros: ${result.errors.join(' | ')}` : '');
        UI.message(alert, text, result.errors.length ? 'error' : 'success');
        csvForm.reset();
        loadStats();
        loadPendingStaff();
    } catch (error) {
        UI.message(alert, error.message, 'error');
    }
});

Api.get('pricing').then(fillPricing);
UI.tabs('.dashboard-tab');
loadStats();
loadPendingStaff();
