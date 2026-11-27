(() => {
    const workflowKey = 'pandaexpress.vehicle-workflow';
    const defaultVehicles = [
        { id: 'van-01', plate: 'AA-00-AA', type: 'Carrinha', model: 'Carrinha 01', maxWeightKg: 1000, maxVolumeM3: 8, inspection: null, assignedOrderId: null },
        { id: 'van-02', plate: 'BB-11-BB', type: 'Carrinha', model: 'Carrinha 02', maxWeightKg: 750, maxVolumeM3: 6, inspection: null, assignedOrderId: null },
        { id: 'bike-01', plate: 'CC-22-CC', type: 'Motociclo', model: 'Motociclo 01', maxWeightKg: 20, maxVolumeM3: 0.1, inspection: null, assignedOrderId: null }
    ];
    const courierVehiclesList = document.getElementById('courier-vehicles-list');
    const courierRequestsList = document.getElementById('courier-vehicle-requests');
    const staffRequestsList = document.getElementById('staff-vehicle-requests');
    const staffAlert = document.getElementById('staff-vehicle-alert');
    const newVehicleForm = document.getElementById('new-vehicle-form');
    const inspectionForm = document.getElementById('inspection-update-form');
    const changeForm = document.getElementById('vehicle-change-form');
    const maxDocumentSize = 1024 * 1024;
    let state = { vehicles: defaultVehicles, requests: [] };
    let storageReady = true;

    function showMessage(element, message, status) {
        element.textContent = message;
        element.dataset.state = status;
    }

    function getAlert(form) {
        return form.querySelector('.form-alert');
    }

    function defaultCapacity(type) {
        const vehicle = defaultVehicles.find((item) => item.type === type);
        return vehicle
            ? { maxWeightKg: vehicle.maxWeightKg, maxVolumeM3: vehicle.maxVolumeM3 }
            : { maxWeightKg: 500, maxVolumeM3: 2 };
    }

    function loadState() {
        const storedValue = localStorage.getItem(workflowKey);
        if (!storedValue) {
            state = { vehicles: defaultVehicles, requests: [] };
            return;
        }

        const storedState = JSON.parse(storedValue);
        if (!storedState || !Array.isArray(storedState.vehicles) || !Array.isArray(storedState.requests)) {
            throw new TypeError('Os dados de veículos guardados têm um formato inválido.');
        }

        const vehiclesById = new Map(defaultVehicles.map((vehicle) => [vehicle.id, vehicle]));
        storedState.vehicles.forEach((vehicle) => {
            if (vehicle && typeof vehicle.id === 'string') {
                const fallback = defaultVehicles.find((item) => item.id === vehicle.id) || defaultCapacity(vehicle.type);
                vehiclesById.set(vehicle.id, {
                    ...fallback,
                    ...vehicle,
                    maxWeightKg: Number.isFinite(Number(vehicle.maxWeightKg))
                        ? Number(vehicle.maxWeightKg)
                        : fallback.maxWeightKg,
                    maxVolumeM3: Number.isFinite(Number(vehicle.maxVolumeM3))
                        ? Number(vehicle.maxVolumeM3)
                        : fallback.maxVolumeM3,
                    assignedOrderId: vehicle.assignedOrderId || null
                });
            }
        });
        state = {
            vehicles: Array.from(vehiclesById.values()),
            requests: storedState.requests
        };
    }

    function saveState() {
        localStorage.setItem(workflowKey, JSON.stringify(state));
    }

    function createElement(tagName, text, className) {
        const element = document.createElement(tagName);
        element.textContent = text;
        if (className) {
            element.className = className;
        }
        return element;
    }

    function addDocumentLink(parent, documentInfo, label) {
        if (!documentInfo || typeof documentInfo.dataUrl !== 'string') {
            return;
        }

        const link = document.createElement('a');
        link.href = documentInfo.dataUrl;
        link.download = documentInfo.name;
        link.textContent = `${label}: ${documentInfo.name}`;
        parent.append(link);
    }

    function vehicleLabel(vehicle) {
        return `${vehicle.model} — ${vehicle.plate}`;
    }

    function populateVehicleSelects() {
        document.querySelectorAll('[data-vehicle-select]').forEach((select) => {
            const previousValue = select.value;
            select.replaceChildren(new Option('Selecione um veículo', ''));
            state.vehicles.forEach((vehicle) => {
                select.add(new Option(vehicleLabel(vehicle), vehicle.id));
            });
            if (state.vehicles.some((vehicle) => vehicle.id === previousValue)) {
                select.value = previousValue;
            }
        });
    }

    function renderVehicles() {
        if (!courierVehiclesList) {
            return;
        }
        courierVehiclesList.replaceChildren();
        state.vehicles.forEach((vehicle) => {
            const row = document.createElement('tr');
            row.append(
                createElement('td', vehicle.plate),
                createElement('td', `${vehicle.type} — ${vehicle.model}`),
                createElement('td', `${vehicle.maxWeightKg} kg / ${vehicle.maxVolumeM3} m³`)
            );
            const inspectionCell = document.createElement('td');
            if (vehicle.inspection) {
                addDocumentLink(inspectionCell, vehicle.inspection, 'Ver inspeção');
            } else {
                inspectionCell.textContent = 'Sem documento aprovado';
            }
            row.append(
                inspectionCell,
                createElement('td', vehicle.assignedOrderId
                    ? `Atribuído à encomenda #${vehicle.assignedOrderId}`
                    : 'Disponível')
            );
            courierVehiclesList.append(row);
        });
    }

    function requestTypeLabel(request) {
        if (request.kind === 'new-vehicle') {
            return 'Novo veículo';
        }
        if (request.kind === 'inspection') {
            return 'Documento de inspeção';
        }
        return 'Alteração de veículo';
    }

    function requestDetails(request) {
        const capacity = Number.isFinite(request.details.maxWeightKg) && Number.isFinite(request.details.maxVolumeM3)
            ? ` — ${request.details.maxWeightKg} kg / ${request.details.maxVolumeM3} m³`
            : '';
        if (request.kind === 'new-vehicle') {
            return `${request.details.plate} — ${request.details.type} ${request.details.model}${capacity}`;
        }
        if (request.kind === 'inspection') {
            return `Inspeção atualizada para ${request.details.vehiclePlate}`;
        }
        return `${request.details.vehiclePlate} → ${request.details.plate} — ${request.details.type} ${request.details.model}${capacity}`;
    }

    function requestStatusLabel(status) {
        if (status === 'approved') {
            return 'Aprovado';
        }
        if (status === 'rejected') {
            return 'Rejeitado';
        }
        return 'Pendente de verificação';
    }

    function buildRequestCard(request, isStaffView) {
        const card = document.createElement('article');
        card.className = 'order-card';
        card.append(createElement('h4', `${requestTypeLabel(request)} — ${requestDetails(request)}`));
        card.append(createElement('p', `Estafeta: ${request.courier || 'Courier de demonstração'}`));
        card.append(createElement('p', `Submetido em ${new Date(request.submittedAt).toLocaleString('pt-PT')}`));

        const documentInfo = request.document;
        if (documentInfo) {
            const documentRow = document.createElement('p');
            addDocumentLink(documentRow, documentInfo, 'Documento');
            card.append(documentRow);
        }

        const status = createElement('p', `Estado: ${requestStatusLabel(request.status)}`);
        card.append(status);

        if (isStaffView && request.status === 'pending') {
            const actions = document.createElement('div');
            actions.className = 'approval-actions';
            const approveButton = createElement('button', 'Aprovar', 'approval-button approval-button-approve');
            approveButton.type = 'button';
            approveButton.addEventListener('click', () => reviewRequest(request.id, 'approved'));
            const rejectButton = createElement('button', 'Rejeitar', 'approval-button');
            rejectButton.type = 'button';
            rejectButton.addEventListener('click', () => reviewRequest(request.id, 'rejected'));
            actions.append(approveButton, rejectButton);
            card.append(actions);
        }
        return card;
    }

    function renderRequests() {
        if (courierRequestsList) {
            courierRequestsList.replaceChildren();
            if (state.requests.length === 0) {
                courierRequestsList.append(createElement('p', 'Ainda não submeteu pedidos de veículos.'));
            } else {
                state.requests.forEach((request) => courierRequestsList.append(buildRequestCard(request, false)));
            }
        }

        if (staffRequestsList) {
            staffRequestsList.replaceChildren();
            if (state.requests.length === 0) {
                staffRequestsList.append(createElement('p', 'Não existem pedidos de veículos para rever.'));
            } else {
                state.requests.forEach((request) => staffRequestsList.append(buildRequestCard(request, true)));
            }
        }
    }

    function render() {
        populateVehicleSelects();
        renderVehicles();
        renderRequests();
        populateChangeFields();
    }

    function populateChangeFields() {
        if (!changeForm) {
            return;
        }
        const selectedId = changeForm.elements.vehicle_id.value;
        const vehicle = state.vehicles.find((item) => item.id === selectedId) || state.vehicles[0];
        if (!vehicle) {
            return;
        }
        changeForm.elements.vehicle_id.value = vehicle.id;
        changeForm.elements.plate.value = vehicle.plate;
        changeForm.elements.type.value = vehicle.type;
        changeForm.elements.model.value = vehicle.model;
        changeForm.elements.max_weight_kg.value = vehicle.maxWeightKg;
        changeForm.elements.max_volume_m3.value = vehicle.maxVolumeM3;
    }

    function createRequest(kind, vehicleId, details, documentInfo) {
        const courierName = document.getElementById('profile-name');
        return {
            id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
            kind,
            vehicleId,
            courier: courierName ? courierName.value.trim() : 'Courier de demonstração',
            details,
            document: documentInfo || null,
            status: 'pending',
            submittedAt: new Date().toISOString()
        };
    }

    function addRequest(request, form, alert) {
        state.requests.unshift(request);
        try {
            saveState();
        } catch (error) {
            state.requests.shift();
            showMessage(alert, 'Não foi possível guardar o pedido neste navegador. O pedido não foi submetido.', 'error');
            return;
        }

        form.reset();
        showMessage(alert, 'Pedido enviado. Só ficará ativo após verificação do staff.', 'success');
        render();
    }

    function plateIsInUse(plate, excludedVehicleId) {
        const normalizedPlate = plate.trim().toUpperCase();
        if (state.vehicles.some((vehicle) => vehicle.id !== excludedVehicleId
                && vehicle.plate.toUpperCase() === normalizedPlate)) {
            return true;
        }
        return state.requests.some((request) => request.status === 'pending'
            && request.details.plate
            && request.details.plate.toUpperCase() === normalizedPlate);
    }

    function readDocument(file) {
        if (!file) {
            return Promise.reject(new Error('Selecione um documento.'));
        }
        if (file.size > maxDocumentSize) {
            return Promise.reject(new Error('O documento deve ter no máximo 1 MB.'));
        }

        const extension = file.name.toLowerCase().split('.').pop();
        const fileType = file.type || (extension === 'pdf' ? 'application/pdf' : '');
        if (fileType !== 'application/pdf' && !fileType.startsWith('image/')) {
            return Promise.reject(new Error('Selecione um ficheiro PDF ou uma imagem.'));
        }

        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.addEventListener('load', () => {
                if (typeof reader.result !== 'string') {
                    reject(new Error('Não foi possível ler o documento selecionado.'));
                    return;
                }
                resolve({ name: file.name, type: fileType, dataUrl: reader.result });
            });
            reader.addEventListener('error', () => reject(new Error('Não foi possível ler o documento selecionado.')));
            reader.readAsDataURL(file);
        });
    }

    function formIsValid(form, alert) {
        if (form.checkValidity()) {
            return true;
        }
        showMessage(alert, 'Preencha todos os campos obrigatórios com valores válidos.', 'error');
        form.reportValidity();
        return false;
    }

    function getAssignableVehicles(weightKg, volumeM3) {
        loadState();
        return state.vehicles.filter((vehicle) => !vehicle.assignedOrderId
                && Number.isFinite(vehicle.maxWeightKg)
                && Number.isFinite(vehicle.maxVolumeM3)
                && vehicle.maxWeightKg >= weightKg
                && vehicle.maxVolumeM3 >= volumeM3)
            .map((vehicle) => ({ ...vehicle }));
    }

    function getVehicle(vehicleId) {
        loadState();
        const vehicle = state.vehicles.find((item) => item.id === vehicleId);
        return vehicle ? { ...vehicle } : null;
    }

    function assignVehicle(vehicleId, orderId, weightKg, volumeM3) {
        loadState();
        const vehicle = state.vehicles.find((item) => item.id === vehicleId);
        if (!vehicle || vehicle.assignedOrderId) {
            throw new Error('O veículo já não está disponível.');
        }
        if (vehicle.maxWeightKg < weightKg || vehicle.maxVolumeM3 < volumeM3) {
            throw new Error('A capacidade do veículo não é suficiente para esta encomenda.');
        }

        const previousState = JSON.stringify(state);
        vehicle.assignedOrderId = orderId;
        try {
            saveState();
        } catch (error) {
            state = JSON.parse(previousState);
            throw new Error('Não foi possível atribuir o veículo neste navegador.');
        }
        render();
        return { ...vehicle };
    }

    function releaseVehicle(vehicleId, orderId) {
        loadState();
        const vehicle = state.vehicles.find((item) => item.id === vehicleId);
        if (!vehicle || vehicle.assignedOrderId !== orderId) {
            return false;
        }

        const previousState = JSON.stringify(state);
        vehicle.assignedOrderId = null;
        try {
            saveState();
        } catch (error) {
            state = JSON.parse(previousState);
            throw new Error('Não foi possível libertar o veículo neste navegador.');
        }
        render();
        return true;
    }

    function reviewRequest(requestId, decision) {
        const request = state.requests.find((item) => item.id === requestId);
        if (!request || request.status !== 'pending') {
            return;
        }

        const previousState = JSON.stringify(state);
        if (decision === 'approved') {
            if (request.kind === 'new-vehicle') {
                const fallback = defaultCapacity(request.details.type);
                state.vehicles.push({
                    id: request.id,
                    plate: request.details.plate,
                    type: request.details.type,
                    model: request.details.model,
                    maxWeightKg: Number.isFinite(request.details.maxWeightKg)
                        ? request.details.maxWeightKg
                        : fallback.maxWeightKg,
                    maxVolumeM3: Number.isFinite(request.details.maxVolumeM3)
                        ? request.details.maxVolumeM3
                        : fallback.maxVolumeM3,
                    assignedOrderId: null,
                    inspection: request.document
                });
            } else {
                const vehicle = state.vehicles.find((item) => item.id === request.vehicleId);
                if (!vehicle) {
                    showMessage(staffAlert, 'O veículo deste pedido já não existe. O pedido não foi aprovado.', 'error');
                    return;
                }
                if (request.kind === 'inspection') {
                    vehicle.inspection = request.document;
                } else {
                    if (vehicle.assignedOrderId) {
                        showMessage(staffAlert, 'Conclua ou cancele a encomenda antes de alterar este veículo.', 'error');
                        return;
                    }
                    Object.assign(vehicle, {
                        plate: request.details.plate,
                        type: request.details.type,
                        model: request.details.model,
                        maxWeightKg: Number.isFinite(request.details.maxWeightKg)
                            ? request.details.maxWeightKg
                            : vehicle.maxWeightKg,
                        maxVolumeM3: Number.isFinite(request.details.maxVolumeM3)
                            ? request.details.maxVolumeM3
                            : vehicle.maxVolumeM3
                    });
                }
            }
        }
        request.status = decision;
        request.reviewedAt = new Date().toISOString();

        try {
            saveState();
        } catch (error) {
            state = JSON.parse(previousState);
            showMessage(staffAlert, 'Não foi possível guardar a decisão neste navegador. Tente novamente.', 'error');
            render();
            return;
        }

        showMessage(staffAlert, decision === 'approved' ? 'Pedido aprovado.' : 'Pedido rejeitado.', 'success');
        render();
    }

    try {
        loadState();
    } catch (error) {
        storageReady = false;
        const message = 'Não foi possível carregar os pedidos de veículos guardados neste navegador.';
        if (newVehicleForm) {
            showMessage(getAlert(newVehicleForm), message, 'error');
        }
        if (staffAlert) {
            showMessage(staffAlert, message, 'error');
        }
    }

    render();

    if (!storageReady) {
        return;
    }

    window.PandaExpressVehicles = {
        getAssignableVehicles,
        getVehicle,
        assignVehicle,
        releaseVehicle
    };

    if (newVehicleForm) {
        newVehicleForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const alert = getAlert(newVehicleForm);
            if (!formIsValid(newVehicleForm, alert)) {
                return;
            }

            const details = {
                plate: newVehicleForm.elements.plate.value.trim().toUpperCase(),
                type: newVehicleForm.elements.type.value,
                model: newVehicleForm.elements.model.value.trim(),
                maxWeightKg: Number(newVehicleForm.elements.max_weight_kg.value),
                maxVolumeM3: Number(newVehicleForm.elements.max_volume_m3.value)
            };
            if (plateIsInUse(details.plate)) {
                showMessage(alert, 'Já existe um veículo ou pedido com esta matrícula.', 'error');
                newVehicleForm.elements.plate.focus();
                return;
            }

            try {
                const documentInfo = await readDocument(newVehicleForm.elements.inspection.files[0]);
                addRequest(createRequest('new-vehicle', null, details, documentInfo), newVehicleForm, alert);
            } catch (error) {
                showMessage(alert, error.message, 'error');
            }
        });
    }

    if (inspectionForm) {
        inspectionForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const alert = getAlert(inspectionForm);
            if (!formIsValid(inspectionForm, alert)) {
                return;
            }

            const vehicle = state.vehicles.find((item) => item.id === inspectionForm.elements.vehicle_id.value);
            if (!vehicle) {
                showMessage(alert, 'Selecione um veículo registado.', 'error');
                return;
            }

            try {
                const documentInfo = await readDocument(inspectionForm.elements.inspection.files[0]);
                const request = createRequest('inspection', vehicle.id, { vehiclePlate: vehicle.plate }, documentInfo);
                addRequest(request, inspectionForm, alert);
            } catch (error) {
                showMessage(alert, error.message, 'error');
            }
        });
    }

    if (changeForm) {
        changeForm.elements.vehicle_id.addEventListener('change', populateChangeFields);
        changeForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const alert = getAlert(changeForm);
            if (!formIsValid(changeForm, alert)) {
                return;
            }

            const vehicle = state.vehicles.find((item) => item.id === changeForm.elements.vehicle_id.value);
            if (!vehicle) {
                showMessage(alert, 'Selecione um veículo registado.', 'error');
                return;
            }

            const details = {
                vehiclePlate: vehicle.plate,
                plate: changeForm.elements.plate.value.trim().toUpperCase(),
                type: changeForm.elements.type.value,
                model: changeForm.elements.model.value.trim(),
                maxWeightKg: Number(changeForm.elements.max_weight_kg.value),
                maxVolumeM3: Number(changeForm.elements.max_volume_m3.value)
            };
            if (plateIsInUse(details.plate, vehicle.id)) {
                showMessage(alert, 'Já existe um veículo ou pedido com esta matrícula.', 'error');
                changeForm.elements.plate.focus();
                return;
            }

            addRequest(createRequest('change', vehicle.id, details), changeForm, alert);
        });
    }

    window.addEventListener('storage', (event) => {
        if (event.key !== workflowKey) {
            return;
        }
        try {
            loadState();
            render();
        } catch (error) {
            if (staffAlert) {
                showMessage(staffAlert, 'Não foi possível atualizar a lista de pedidos.', 'error');
            }
        }
    });
})();
