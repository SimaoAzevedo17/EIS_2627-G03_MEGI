(() => {
    const ordersKey = 'pandaexpress.orders';
    const clientOrderList = document.getElementById('active-orders');
    const availableOrderList = document.getElementById('courier-available-orders');
    const assignedOrderList = document.getElementById('courier-assigned-orders');
    const courierOrderAlert = document.getElementById('courier-order-alert');
    const returnedOrdersSection = document.getElementById('returned-orders');
    const returnedOrdersBody = document.getElementById('returned-orders-body');
    const completedOrdersBody = document.getElementById('completed-orders-body');
    let orders = [];
    let storageReady = true;

    function createDemoOrders() {
        const createdAt = new Date().toISOString();
        return [
            {
                id: 'CMS-1043',
                products: [{
                    description: 'Envelope pequeno',
                    category: 'Documentos',
                    weightKg: 8,
                    volumeM3: 0.06,
                    quantity: 1
                }],
                totalWeightKg: 8,
                totalVolumeM3: 0.06,
                origin: [41.1778, -8.598],
                destination: [41.1496, -8.6109],
                status: 'available',
                createdAt,
                assignedVehicle: null,
                vehicleId: null,
                cancellationCount: 0
            },
            {
                id: 'CMS-1044',
                products: [{
                    description: 'Caixa de produtos',
                    category: 'Mercadorias',
                    weightKg: 60,
                    volumeM3: 0.6,
                    quantity: 2
                }],
                totalWeightKg: 120,
                totalVolumeM3: 1.2,
                origin: [41.1778, -8.598],
                destination: [41.1824, -8.6891],
                status: 'available',
                createdAt,
                assignedVehicle: null,
                vehicleId: null,
                cancellationCount: 0
            }
        ];
    }

    function showMessage(element, message, status) {
        if (!element) {
            return;
        }
        element.textContent = message;
        element.dataset.state = status;
    }

    function loadOrders() {
        const storedValue = localStorage.getItem(ordersKey);
        if (!storedValue) {
            orders = createDemoOrders();
            saveOrders();
            return;
        }

        const storedOrders = JSON.parse(storedValue);
        if (!Array.isArray(storedOrders)) {
            throw new TypeError('Os dados das encomendas têm um formato inválido.');
        }
        orders = storedOrders.length > 0 ? storedOrders : createDemoOrders();
        if (storedOrders.length === 0) {
            saveOrders();
        }
    }

    function saveOrders() {
        localStorage.setItem(ordersKey, JSON.stringify(orders));
    }

    function formatNumber(value) {
        return Number(value).toLocaleString('pt-PT', { maximumFractionDigits: 2 });
    }

    function orderCargoText(order) {
        return `${formatNumber(order.totalWeightKg)} kg · ${formatNumber(order.totalVolumeM3)} m³`;
    }

    function productText(order) {
        return order.products.map((product) => `${product.description} × ${product.quantity}`).join(', ');
    }

    function statusText(status) {
        const labels = {
            available: 'À espera de courier',
            accepted: 'Aceite',
            'in-progress': 'Em curso',
            completed: 'Concluída'
        };
        return labels[status] || status;
    }

    function createElement(tagName, text, className) {
        const element = document.createElement(tagName);
        element.textContent = text;
        if (className) {
            element.className = className;
        }
        return element;
    }

    function addOrderDetails(card, order) {
        card.append(createElement('p', `Produtos: ${productText(order)}`));
        card.append(createElement('p', `Carga total: ${orderCargoText(order)}`));
        card.append(createElement('p', `Origem: ${order.origin.join(', ')} · Destino: ${order.destination.join(', ')}`));
    }

    function renderClientOrders() {
        if (!clientOrderList) {
            return;
        }
        clientOrderList.replaceChildren();
        if (orders.length === 0) {
            clientOrderList.append(createElement('p', 'Ainda não existem encomendas criadas nesta página.'));
            return;
        }

        orders.forEach((order) => {
            const card = document.createElement('article');
            card.className = 'order-card';
            card.append(createElement('h4', `#${order.id} — ${statusText(order.status)}`));
            addOrderDetails(card, order);
            if (order.assignedVehicle) {
                card.append(createElement('p', `Veículo atribuído: ${order.assignedVehicle.model} — ${order.assignedVehicle.plate}`));
            }
            clientOrderList.append(card);
        });
    }

    function buildAvailableOrderCard(order) {
        const card = document.createElement('article');
        card.className = 'order-card';
        card.append(createElement('h4', `#${order.id} — Encomenda disponível`));
        addOrderDetails(card, order);

        const vehiclePicker = document.createElement('div');
        vehiclePicker.className = 'field';
        const label = createElement('label', 'Veículo a atribuir');
        const select = document.createElement('select');
        select.setAttribute('aria-label', `Veículo para a encomenda ${order.id}`);
        const chooseVehicle = new Option('Selecione um veículo compatível', '');
        select.add(chooseVehicle);
        const feedback = createElement('p', '', 'field-error');
        feedback.setAttribute('role', 'status');
        const actions = document.createElement('div');
        actions.className = 'approval-actions';
        const acceptButton = createElement('button', 'Aceitar encomenda', 'approval-button approval-button-approve');
        acceptButton.type = 'button';

        try {
            const compatibleVehicles = window.PandaExpressVehicles.getAssignableVehicles(
                order.totalWeightKg,
                order.totalVolumeM3
            );
            compatibleVehicles.forEach((vehicle) => {
                select.add(new Option(
                    `${vehicle.model} — ${vehicle.plate} (${vehicle.maxWeightKg} kg / ${vehicle.maxVolumeM3} m³)`,
                    vehicle.id
                ));
            });

            if (compatibleVehicles.length === 0) {
                feedback.textContent = 'Não há veículo disponível com capacidade suficiente para esta encomenda.';
                acceptButton.disabled = true;
            } else {
                label.htmlFor = `vehicle-${order.id}`;
                select.id = `vehicle-${order.id}`;
                acceptButton.addEventListener('click', () => {
                    if (!select.value) {
                        showMessage(courierOrderAlert, 'Selecione um veículo compatível para aceitar a encomenda.', 'error');
                        return;
                    }
                    try {
                        acceptOrder(order.id, select.value);
                        showMessage(courierOrderAlert, `Encomenda #${order.id} aceite e veículo atribuído.`, 'success');
                    } catch (error) {
                        showMessage(courierOrderAlert, error.message, 'error');
                    }
                });
            }
        } catch (error) {
            feedback.textContent = error.message || 'Não foi possível verificar os veículos disponíveis.';
            acceptButton.disabled = true;
        }

        vehiclePicker.append(label, select, feedback);
        actions.append(acceptButton);
        card.append(vehiclePicker, actions);
        return card;
    }

    function buildAssignedOrderCard(order) {
        const card = document.createElement('article');
        card.className = 'order-card';
        card.append(createElement('h4', `#${order.id} — ${statusText(order.status)}`));
        addOrderDetails(card, order);
        card.append(createElement('p', `Veículo atribuído: ${order.assignedVehicle.model} — ${order.assignedVehicle.plate}`));

        const actions = document.createElement('div');
        actions.className = 'approval-actions';
        if (order.status === 'accepted') {
            const startButton = createElement('button', 'Iniciar entrega', 'approval-button approval-button-approve');
            startButton.type = 'button';
            startButton.addEventListener('click', () => {
                try {
                    updateOrderStatus(order.id, 'in-progress');
                } catch (error) {
                    showMessage(courierOrderAlert, error.message, 'error');
                }
            });
            actions.append(startButton);
        } else {
            const proofButton = createElement('button', 'Submeter comprovativo', 'approval-button approval-button-approve');
            proofButton.type = 'button';
            proofButton.addEventListener('click', () => {
                window.dispatchEvent(new CustomEvent('pandaexpress:proof-request', { detail: order.id }));
            });
            actions.append(proofButton);
        }

        const cancelButton = createElement('button', 'Cancelar encomenda', 'approval-button');
        cancelButton.type = 'button';
        cancelButton.addEventListener('click', () => {
            try {
                cancelOrder(order.id);
            } catch (error) {
                showMessage(courierOrderAlert, error.message, 'error');
            }
        });
        actions.append(cancelButton);
        card.append(actions);
        return card;
    }

    function renderCourierOrders() {
        if (availableOrderList) {
            availableOrderList.replaceChildren();
            const availableOrders = orders.filter((order) => order.status === 'available');
            if (availableOrders.length === 0) {
                availableOrderList.append(createElement('p', 'Não existem encomendas disponíveis neste momento.'));
            } else {
                availableOrders.forEach((order) => availableOrderList.append(buildAvailableOrderCard(order)));
            }
        }

        if (assignedOrderList) {
            assignedOrderList.replaceChildren();
            const assignedOrders = orders.filter((order) => ['accepted', 'in-progress'].includes(order.status));
            if (assignedOrders.length === 0) {
                assignedOrderList.append(createElement('p', 'Ainda não aceitou encomendas.'));
            } else {
                assignedOrders.forEach((order) => assignedOrderList.append(buildAssignedOrderCard(order)));
            }
        }
    }

    function renderCompletedOrders() {
        if (!completedOrdersBody) {
            return;
        }
        completedOrdersBody.querySelectorAll('[data-order-id]').forEach((row) => row.remove());
        orders.filter((order) => order.status === 'completed').forEach((order) => {
            const row = document.createElement('tr');
            row.dataset.orderId = order.id;
            row.append(
                createElement('td', `#${order.id}`),
                createElement('td', order.destination.join(', ')),
                createElement('td', new Date(order.completedAt).toLocaleDateString('pt-PT')),
                createElement('td', 'Concluída', 'order-status-completed')
            );
            completedOrdersBody.prepend(row);
        });
    }

    function renderReturnedOrders() {
        if (!returnedOrdersSection || !returnedOrdersBody) {
            return;
        }
        returnedOrdersBody.replaceChildren();
        const returnedOrders = orders.filter((order) => order.cancellationCount > 0);
        returnedOrders.forEach((order) => {
            const row = document.createElement('tr');
            row.append(
                createElement('td', `#${order.id}`),
                createElement('td', 'Disponível'),
                createElement('td', 'Veículo libertado após cancelamento; aguarda novo courier.')
            );
            returnedOrdersBody.append(row);
        });
        returnedOrdersSection.hidden = returnedOrders.length === 0;
    }

    function render() {
        renderClientOrders();
        renderCourierOrders();
        renderCompletedOrders();
        renderReturnedOrders();
    }

    function createOrder(orderData) {
        loadOrders();
        const highestNumber = orders.reduce((highest, order) => {
            const match = /^CMS-(\d+)$/.exec(order.id);
            return match ? Math.max(highest, Number(match[1])) : highest;
        }, 1042);
        const products = orderData.products.map((product) => ({ ...product }));
        const totalWeightKg = products.reduce((total, product) => total + product.weightKg * product.quantity, 0);
        const totalVolumeM3 = products.reduce((total, product) => total + product.volumeM3 * product.quantity, 0);
        if (!Number.isFinite(totalWeightKg) || !Number.isFinite(totalVolumeM3)) {
            throw new Error('O peso ou volume total da encomenda não é válido.');
        }

        const order = {
            id: `CMS-${highestNumber + 1}`,
            products,
            totalWeightKg,
            totalVolumeM3,
            origin: [...orderData.origin],
            destination: [...orderData.destination],
            status: 'available',
            createdAt: new Date().toISOString(),
            assignedVehicle: null,
            vehicleId: null,
            cancellationCount: 0
        };
        orders.unshift(order);
        try {
            saveOrders();
        } catch (error) {
            orders.shift();
            throw new Error('Não foi possível guardar a encomenda neste navegador.');
        }
        render();
        return { ...order };
    }

    function acceptOrder(orderId, vehicleId) {
        loadOrders();
        const order = orders.find((item) => item.id === orderId);
        if (!order || order.status !== 'available') {
            throw new Error('Esta encomenda já não está disponível.');
        }

        const vehicle = window.PandaExpressVehicles.assignVehicle(
            vehicleId,
            order.id,
            order.totalWeightKg,
            order.totalVolumeM3
        );
        const previousOrders = JSON.stringify(orders);
        order.status = 'accepted';
        order.vehicleId = vehicle.id;
        order.assignedVehicle = {
            id: vehicle.id,
            plate: vehicle.plate,
            type: vehicle.type,
            model: vehicle.model
        };

        try {
            saveOrders();
        } catch (error) {
            orders = JSON.parse(previousOrders);
            window.PandaExpressVehicles.releaseVehicle(vehicle.id, order.id);
            render();
            throw new Error('Não foi possível guardar a aceitação da encomenda.');
        }
        render();
    }

    function updateOrderStatus(orderId, status) {
        loadOrders();
        const order = orders.find((item) => item.id === orderId);
        if (!order || order.status !== 'accepted' || status !== 'in-progress') {
            throw new Error('A encomenda já não pode ser iniciada.');
        }

        const previousOrders = JSON.stringify(orders);
        order.status = status;
        try {
            saveOrders();
        } catch (error) {
            orders = JSON.parse(previousOrders);
            throw new Error('Não foi possível atualizar o estado da encomenda.');
        }
        render();
    }

    function cancelOrder(orderId) {
        loadOrders();
        const order = orders.find((item) => item.id === orderId);
        if (!order || !['accepted', 'in-progress'].includes(order.status)) {
            throw new Error('A encomenda já não pode ser cancelada.');
        }

        const previousOrders = JSON.stringify(orders);
        const assignedVehicle = order.assignedVehicle;
        if (!order.vehicleId || !assignedVehicle) {
            throw new Error('A encomenda não tem um veículo atribuído.');
        }
        if (!window.PandaExpressVehicles.releaseVehicle(order.vehicleId, order.id)) {
            throw new Error('O veículo associado já não está atribuído a esta encomenda.');
        }
        order.status = 'available';
        order.vehicleId = null;
        order.assignedVehicle = null;
        order.cancellationCount = (order.cancellationCount || 0) + 1;
        try {
            saveOrders();
        } catch (error) {
            orders = JSON.parse(previousOrders);
            window.PandaExpressVehicles.assignVehicle(
                assignedVehicle.id,
                order.id,
                order.totalWeightKg,
                order.totalVolumeM3
            );
            render();
            throw new Error('Não foi possível guardar o cancelamento da encomenda.');
        }
        render();
    }

    function completeOrder(orderId) {
        loadOrders();
        const order = orders.find((item) => item.id === orderId);
        if (!order || order.status !== 'in-progress') {
            throw new Error('Inicie a entrega antes de a concluir.');
        }

        const previousOrders = JSON.stringify(orders);
        const assignedVehicle = order.assignedVehicle;
        if (!order.vehicleId || !assignedVehicle) {
            throw new Error('A encomenda não tem um veículo atribuído.');
        }
        if (!window.PandaExpressVehicles.releaseVehicle(order.vehicleId, order.id)) {
            throw new Error('O veículo associado já não está atribuído a esta encomenda.');
        }
        order.status = 'completed';
        order.completedAt = new Date().toISOString();
        try {
            saveOrders();
        } catch (error) {
            orders = JSON.parse(previousOrders);
            window.PandaExpressVehicles.assignVehicle(
                assignedVehicle.id,
                order.id,
                order.totalWeightKg,
                order.totalVolumeM3
            );
            render();
            throw new Error('Não foi possível guardar a conclusão da encomenda.');
        }
        render();
    }

    try {
        loadOrders();
    } catch (error) {
        storageReady = false;
        showMessage(document.getElementById('order-alert'), 'Não foi possível carregar as encomendas guardadas.', 'error');
        showMessage(courierOrderAlert, 'Não foi possível carregar as encomendas guardadas.', 'error');
    }

    render();
    if (!storageReady) {
        return;
    }

    window.PandaExpressOrders = { createOrder, acceptOrder, updateOrderStatus, cancelOrder, completeOrder };

    window.addEventListener('storage', (event) => {
        if (event.key !== ordersKey) {
            return;
        }
        try {
            loadOrders();
            render();
        } catch (error) {
            showMessage(courierOrderAlert, 'Não foi possível atualizar a lista de encomendas.', 'error');
        }
    });
})();
