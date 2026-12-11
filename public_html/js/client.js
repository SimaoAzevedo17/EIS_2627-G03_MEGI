/**
 * Client page (presentation tier).
 * - order form with products + client-side validation (kept from Sprint 1)
 * - price quote (POST pricing/quote), order creation (POST orders), payment (POST orders/{id}/pay)
 * - list of orders with "Pagar", "Pagar diferença (RTO)" and "Cancelar"
 */
const orderForm = document.getElementById('order-form');
const orderAlert = document.getElementById('order-alert');
const productList = document.getElementById('product-list');
const quoteBox = document.getElementById('quote-box');
const quoteDetails = document.getElementById('quote-details');
const ordersList = document.getElementById('active-orders');
const ordersAlert = document.getElementById('orders-alert');
const historyBody = document.getElementById('history-body');
const numericPattern = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/;
let productCount = 0;
let productCategories = []; // fixed list from GET product-categories
let pendingOrderData = null; // data of the last quote, sent when the client confirms

/** The form changed after the quote: hide it, so the client must recalculate before confirming. */
function invalidateQuote() {
    pendingOrderData = null;
    if (typeof quoteBox !== 'undefined' && quoteBox) {
        quoteBox.hidden = true;
    }
}

// ------------------------------------------------------------------ map
const orderMap = PandaMap.create('order-map');
const routeLayer = L.featureGroup().addTo(orderMap);
PandaMap.legend(orderMap, [
    [PandaMap.COLORS.origin, 'O — Origem (recolha)'],
    [PandaMap.COLORS.destination, 'D — Destino (entrega)']
]);
L.circleMarker(PandaMap.FEUP, { radius: 6, color: PandaMap.COLORS.reference })
    .addTo(routeLayer).bindPopup('FEUP — localização de referência');

/** Click on the map: first click = origin, second click = destination. */
let nextClickIsOrigin = true;
orderMap.on('click', (event) => {
    const prefix = nextClickIsOrigin ? 'origin' : 'dest';
    orderForm.elements[`${prefix}_lat`].value = event.latlng.lat.toFixed(6);
    orderForm.elements[`${prefix}_long`].value = event.latlng.lng.toFixed(6);
    nextClickIsOrigin = !nextClickIsOrigin;
    invalidateQuote(); // new coordinates = new distance = new price
    drawFormRoute();
});

function formPoint(prefix) {
    const lat = orderForm.elements[`${prefix}_lat`].value.trim();
    const long = orderForm.elements[`${prefix}_long`].value.trim();
    return numericPattern.test(lat) && numericPattern.test(long) ? [Number(lat), Number(long)] : null;
}

async function drawRoute(origin, destination) {
    routeLayer.clearLayers();
    PandaMap.labelMarker(origin, 'O', PandaMap.COLORS.origin, 'Origem').addTo(routeLayer);
    if (destination) {
        PandaMap.labelMarker(destination, 'D', PandaMap.COLORS.destination, 'Destino').addTo(routeLayer);
        await PandaMap.drawRoute(orderMap, routeLayer, [origin, destination]);
    } else {
        orderMap.setView(origin, 14);
    }
}

function drawFormRoute() {
    const origin = formPoint('origin');
    if (origin) {
        drawRoute(origin, formPoint('dest'));
    }
}

// ------------------------------------------------------------------ products (same as Sprint 1)
function addProduct() {
    const index = productCount++;
    const entry = document.createElement('div');
    entry.className = 'product-entry';
    entry.innerHTML = `
        <div class="field">
            <label for="product-description-${index}">Descrição <span class="required-mark" aria-hidden="true">*</span></label>
            <input id="product-description-${index}" name="description" type="text" required aria-describedby="product-description-error-${index}">
            <p class="field-error" id="product-description-error-${index}"></p>
        </div>
        <div class="field">
            <label for="product-category-${index}">Categoria <span class="required-mark" aria-hidden="true">*</span></label>
            <select id="product-category-${index}" name="category" required aria-describedby="product-category-error-${index}"></select>
            <p class="field-error" id="product-category-error-${index}"></p>
        </div>
        <div class="field">
            <label for="product-weight-${index}">Peso (kg) <span class="required-mark" aria-hidden="true">*</span></label>
            <input id="product-weight-${index}" name="weight_kg" type="number" min="0" step="0.1" required aria-describedby="product-weight-error-${index}">
            <p class="field-error" id="product-weight-error-${index}"></p>
        </div>
        <div class="field">
            <label for="product-volume-${index}">Volume (m³) <span class="required-mark" aria-hidden="true">*</span></label>
            <input id="product-volume-${index}" name="volume_m3" type="number" min="0.001" step="0.001" required aria-describedby="product-volume-error-${index}">
            <p class="field-error" id="product-volume-error-${index}"></p>
        </div>
        <div class="field">
            <label for="product-quantity-${index}">Quantidade <span class="required-mark" aria-hidden="true">*</span></label>
            <input id="product-quantity-${index}" name="quantity" type="number" min="1" step="1" value="1" required aria-describedby="product-quantity-error-${index}">
            <p class="field-error" id="product-quantity-error-${index}"></p>
        </div>
        <button class="secondary-button remove-product" type="button" aria-label="Remover produto ${index + 1}">Remover</button>
    `;
    entry.querySelector('.remove-product').addEventListener('click', () => {
        if (productList.children.length === 1) {
            UI.message(orderAlert, 'Uma encomenda deve incluir pelo menos um produto.', 'error');
            return;
        }
        entry.remove();
        invalidateQuote(); // products changed = new weight/volume = new price
    });
    fillCategorySelect(entry.querySelector('[name="category"]'));
    productList.append(entry);
    invalidateQuote();
    UI.twoDecimals(entry.querySelector('[name="weight_kg"]'));
}

/** Puts the fixed categories in a combo box (keeps the current choice). */
function fillCategorySelect(select) {
    const current = select.value;
    select.replaceChildren(new Option('Selecione a categoria', ''));
    productCategories.forEach((category) => select.add(new Option(category, category)));
    select.value = productCategories.includes(current) ? current : '';
}

async function loadCategories() {
    try {
        productCategories = await Api.get('product-categories');
        productList.querySelectorAll('select[name="category"]').forEach(fillCategorySelect);
    } catch (error) {
        UI.message(orderAlert, 'Não foi possível carregar as categorias de produto.', 'error');
    }
}

function validateField(field) {
    const error = document.getElementById(field.getAttribute('aria-describedby'));
    const value = field.value.trim();
    let message = '';
    if (!value) {
        message = 'Este campo é obrigatório.';
    } else if (['origin_lat', 'dest_lat'].includes(field.name)
            && (!numericPattern.test(value) || Number(value) < -90 || Number(value) > 90)) {
        message = 'Introduza uma latitude numérica entre -90 e 90.';
    } else if (['origin_long', 'dest_long'].includes(field.name)
            && (!numericPattern.test(value) || Number(value) < -180 || Number(value) > 180)) {
        message = 'Introduza uma longitude numérica entre -180 e 180.';
    } else if (field.name === 'weight_kg' && !(Number(value) > 0)) {
        message = 'O peso deve ser maior do que 0.';
    } else if (field.type === 'number' ? !UI.isValidNumber(field) : !field.checkValidity()) {
        message = field.validationMessage || 'Introduza um valor válido.';
    }
    error.textContent = message;
    field.setAttribute('aria-invalid', String(Boolean(message)));
    return !message;
}

/** Reads the form into the JSON format the API expects. */
function readOrderForm() {
    return {
        origin_lat: Number(orderForm.elements.origin_lat.value),
        origin_long: Number(orderForm.elements.origin_long.value),
        dest_lat: Number(orderForm.elements.dest_lat.value),
        dest_long: Number(orderForm.elements.dest_long.value),
        products: Array.from(productList.querySelectorAll('.product-entry'), (entry) => ({
            description: entry.querySelector('[name="description"]').value.trim(),
            category: entry.querySelector('[name="category"]').value,
            weight_kg: Number(entry.querySelector('[name="weight_kg"]').value),
            volume_m3: Number(entry.querySelector('[name="volume_m3"]').value),
            quantity: Number(entry.querySelector('[name="quantity"]').value)
        }))
    };
}

function showQuote(quote) {
    const rows = [
        ['Distância (OSRM)', `${UI.number(quote.distance_km)} km`],
        ['Peso real', `${UI.number(quote.actual_weight_kg)} kg`],
        ['Peso volumétrico', `${UI.number(quote.volumetric_weight_kg)} kg (volume × 200)`],
        ['Peso taxável', `${UI.number(quote.chargeable_weight_kg)} kg (o maior dos dois)`],
        ['Taxa base', UI.euro(quote.base_fee)],
        ['Custo da distância', UI.euro(quote.distance_cost)],
        ['Custo do peso', UI.euro(quote.weight_cost)],
        ['Total', UI.euro(quote.total)]
    ];
    quoteDetails.replaceChildren();
    rows.forEach(([label, value]) => {
        quoteDetails.append(UI.el('dt', label), UI.el('dd', value, label === 'Total' ? 'quote-total' : ''));
    });
    quoteBox.hidden = false;
}

orderForm.addEventListener('input', (event) => {
    if (event.target.matches('[required]')) {
        validateField(event.target);
        UI.message(orderAlert, '');
        quoteBox.hidden = true; // data changed: the old price is no longer valid
    }
});
orderForm.addEventListener('change', (event) => {
    if (event.target.matches('[name$="_lat"], [name$="_long"]')) {
        drawFormRoute();
    }
});

orderForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const fields = Array.from(orderForm.querySelectorAll('[required]'));
    if (!fields.map(validateField).every(Boolean)) {
        UI.message(orderAlert, 'Verifique os campos assinalados antes de submeter a encomenda.', 'error');
        orderForm.querySelector('[aria-invalid="true"]').focus();
        return;
    }
    pendingOrderData = readOrderForm();
    try {
        UI.message(orderAlert, 'A calcular o preço…');
        showQuote(await Api.post('pricing/quote', pendingOrderData));
        UI.message(orderAlert, '');
        drawRoute([pendingOrderData.origin_lat, pendingOrderData.origin_long],
            [pendingOrderData.dest_lat, pendingOrderData.dest_long]);
    } catch (error) {
        UI.message(orderAlert, error.message, 'error');
    }
});

document.getElementById('edit-order').addEventListener('click', () => {
    quoteBox.hidden = true;
});

document.getElementById('confirm-order').addEventListener('click', async () => {
    if (!pendingOrderData) {
        UI.message(orderAlert, 'Os dados mudaram: calcule o preço de novo antes de confirmar.', 'error');
        return;
    }
    try {
        const result = await Api.post('orders', pendingOrderData);
        await startPayment(result.order.id, 'pay');
    } catch (error) {
        UI.message(orderAlert, error.message, 'error');
    }
});

/** Opens the MockGateway checkout (WP1). kind = "pay" or "pay-rto". */
async function startPayment(orderId, kind, body = {}) {
    const payment = await Api.post(`orders/${orderId}/${kind}`, body);
    window.location.href = payment.checkout_url;
}

// ------------------------------------------------------------------ my orders
function buildOrderCard(order) {
    const card = UI.el('article', null, 'order-card');
    const title = UI.el('h4', `#${order.id} `);
    const badge = UI.el('span', order.status_label, 'status-badge');
    badge.dataset.status = order.status;
    title.append(badge);
    card.append(title);
    card.append(UI.el('p', `Produtos: ${order.products.map((p) => `${p.description} × ${p.quantity}`).join(', ')}`));
    card.append(UI.el('p', `Carga: ${UI.number(order.total_weight_kg)} kg · ${UI.number(order.total_volume_m3, 3)} m³ · ${UI.number(order.distance_km)} km`));
    card.append(UI.el('p', `Preço: ${UI.euro(order.price)} · Criada em ${UI.dateTime(order.created_at)}`));
    if (order.courier_name) {
        card.append(UI.el('p', `Estafeta: ${order.courier_name} · Veículo: ${order.vehicle_model} — ${order.license_plate}`));
    }

    const actions = UI.el('div', null, 'approval-actions');
    if (order.status === 'awaiting_payment') {
        actions.append(UI.button('Pagar (MockGateway)', 'approval-button approval-button-approve',
            () => startPayment(order.id, 'pay').catch((e) => UI.message(ordersAlert, e.message, 'error'))));
    }
    if (order.status === 'rto_hold') {
        // WP4: explanation of the hold + payment of the difference; the client chooses delivery or return to origin
        card.append(UI.el('p', `Encomenda retida: ${order.rto_reason}`, 'rto-notice'));
        actions.append(UI.button(`Pagar ${UI.euro(order.rto_amount_due)} e entregar`, 'approval-button approval-button-approve',
            () => startPayment(order.id, 'pay-rto', { outcome: 'deliver' }).catch((e) => UI.message(ordersAlert, e.message, 'error'))));
        actions.append(UI.button(`Pagar ${UI.euro(order.rto_amount_due)} e devolver à origem`, 'approval-button',
            () => startPayment(order.id, 'pay-rto', { outcome: 'return' }).catch((e) => UI.message(ordersAlert, e.message, 'error'))));
    }
    if (order.status === 'awaiting_payment') { // after payment the order can no longer be cancelled
        actions.append(UI.button('Cancelar', 'approval-button', async () => {
            try {
                await Api.post(`orders/${order.id}/cancel`);
                UI.message(ordersAlert, `Encomenda #${order.id} cancelada.`, 'success');
                loadOrders();
            } catch (error) {
                UI.message(ordersAlert, error.message, 'error');
            }
        }));
    }
    actions.append(UI.button('Ver no mapa', 'approval-button', () => {
        activateTab(document.getElementById('client-order-tab'));
        drawRoute([Number(order.origin_lat), Number(order.origin_long)], [Number(order.dest_lat), Number(order.dest_long)]);
    }));
    card.append(actions);
    return card;
}

const outcomeLabels = { deliver: 'Entregar ao destino', return: 'Devolver à origem' };

/** All the details of a finished order: products, places, dates, courier, RTO and e-POD. */
function buildOrderDetails(order) {
    const box = UI.el('div', null, 'order-details');

    const productsTable = UI.el('table', null, 'order-details-products');
    const head = UI.el('tr');
    ['Descrição', 'Categoria', 'Quantidade', 'Peso unit.', 'Volume unit.'].forEach((text) => {
        const th = UI.el('th', text);
        th.scope = 'col';
        head.append(th);
    });
    const thead = UI.el('thead');
    thead.append(head);
    const tbody = UI.el('tbody');
    order.products.forEach((p) => {
        const tr = UI.el('tr');
        tr.append(
            UI.el('td', p.description),
            UI.el('td', p.category),
            UI.el('td', String(p.quantity)),
            UI.el('td', `${UI.number(p.weight_kg)} kg`),
            UI.el('td', `${UI.number(p.volume_m3, 3)} m³`)
        );
        tbody.append(tr);
    });
    productsTable.append(thead, tbody);
    box.append(UI.el('h5', 'Produtos'), productsTable);

    const info = [
        ['Origem', `${UI.number(order.origin_lat, 5)}, ${UI.number(order.origin_long, 5)}`],
        ['Destino', `${UI.number(order.dest_lat, 5)}, ${UI.number(order.dest_long, 5)}`],
        ['Distância', `${UI.number(order.distance_km)} km`],
        ['Peso declarado', `${UI.number(order.total_weight_kg)} kg`],
        ['Volume total', `${UI.number(order.total_volume_m3, 3)} m³`]
    ];
    if (order.real_weight_kg !== null) {
        info.push(['Peso real (repesagem)', `${UI.number(order.real_weight_kg)} kg`]);
    }
    info.push(['Preço pago', UI.euro(order.price)]);
    if (order.rto_amount_due !== null) {
        info.push(['Diferença RTO', UI.euro(order.rto_amount_due)]);
        info.push(['Motivo da retenção', order.rto_reason || '—']);
        if (order.rto_outcome) {
            info.push(['Decisão', outcomeLabels[order.rto_outcome] || order.rto_outcome]);
        }
    }
    if (order.courier_name) {
        info.push(['Estafeta', order.courier_name]);
        info.push(['Veículo', `${order.vehicle_model} — ${order.license_plate}`]);
    }
    info.push(['Criada em', UI.dateTime(order.created_at)]);
    info.push(['Paga em', UI.dateTime(order.paid_at)]);
    if (order.initiated_at) {
        info.push(['Aceite em', UI.dateTime(order.initiated_at)]);
    }
    if (order.completed_at) {
        info.push(['Concluída em', UI.dateTime(order.completed_at)]);
    }
    const list = UI.el('dl');
    info.forEach(([label, value]) => list.append(UI.el('dt', label), UI.el('dd', value)));
    box.append(UI.el('h5', 'Dados da encomenda'), list);

    const actions = UI.el('div', null, 'approval-actions');
    if (order.epod_signature) {
        actions.append(UI.docLink(order.epod_signature, 'Ver assinatura (e-POD)'));
    }
    if (order.epod_photo) {
        actions.append(UI.docLink(order.epod_photo, 'Ver fotografia (e-POD)'));
    }
    actions.append(UI.button('Ver no mapa', 'approval-button', () => {
        activateTab(document.getElementById('client-order-tab'));
        drawRoute([Number(order.origin_lat), Number(order.origin_long)], [Number(order.dest_lat), Number(order.dest_long)]);
    }));
    box.append(actions);
    return box;
}

async function loadOrders() {
    try {
        const orders = await Api.get('orders');
        const active = orders.filter((o) => !['completed', 'returned', 'cancelled'].includes(o.status));
        ordersList.replaceChildren();
        if (active.length === 0) {
            ordersList.append(UI.el('p', 'Não tem encomendas ativas.'));
        }
        active.forEach((order) => ordersList.append(buildOrderCard(order)));

        historyBody.replaceChildren();
        const finished = orders.filter((o) => ['completed', 'returned', 'cancelled'].includes(o.status));
        if (finished.length === 0) {
            const row = UI.el('tr');
            const cell = UI.el('td', 'Ainda não tem encomendas no histórico.');
            cell.colSpan = 6;
            row.append(cell);
            historyBody.append(row);
        }
        finished.forEach((order) => {
            const row = document.createElement('tr');
            // Hidden row under the order with all its details (opened with "Ver detalhes").
            const detailsRow = UI.el('tr', null, 'order-details-row');
            const detailsCell = UI.el('td');
            detailsCell.colSpan = 6;
            detailsCell.append(buildOrderDetails(order));
            detailsRow.append(detailsCell);
            detailsRow.hidden = true;
            detailsRow.id = `order-details-${order.id}`;

            const toggle = UI.button('Ver detalhes', 'approval-button', () => {
                detailsRow.hidden = !detailsRow.hidden;
                toggle.textContent = detailsRow.hidden ? 'Ver detalhes' : 'Esconder detalhes';
                toggle.setAttribute('aria-expanded', String(!detailsRow.hidden));
            });
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-controls', detailsRow.id);
            const toggleCell = UI.el('td');
            toggleCell.append(toggle);

            row.append(
                UI.el('td', `#${order.id}`),
                UI.el('td', order.products.map((p) => p.description).join(', ')),
                UI.el('td', UI.date(order.completed_at || order.created_at)),
                UI.el('td', UI.euro(order.price)),
                UI.el('td', order.status_label, order.status === 'completed' ? 'order-status-completed' : ''),
                toggleCell
            );
            historyBody.append(row, detailsRow);
        });
    } catch (error) {
        UI.message(ordersAlert, error.message, 'error');
    }
}

// ------------------------------------------------------------------ tabs + start
const activateTab = UI.tabs('.dashboard-tab', (tab) => {
    if (tab.id === 'client-order-tab') {
        orderMap.invalidateSize();
    }
});

document.getElementById('add-product').addEventListener('click', addProduct);
addProduct();
loadCategories();
loadOrders();

// Coming back from the payment gateway: client.php?payment=ok&order=12
const params = new URLSearchParams(window.location.search);
if (params.has('payment')) {
    activateTab(document.getElementById('client-orders-tab'));
    if (params.get('payment') === 'ok') {
        UI.message(ordersAlert, `Pagamento da encomenda #${params.get('order')} confirmado.`, 'success');
    } else if (params.get('payment') === 'rejected') {
        UI.message(ordersAlert, `O pagamento não foi aplicado: a encomenda #${params.get('order')} já estava paga ou foi cancelada.`, 'error');
    } else {
        UI.message(ordersAlert, `O pagamento da encomenda #${params.get('order')} não foi concluído. Pode tentar de novo.`, 'error');
    }
    history.replaceState(null, '', 'client.php');
}
