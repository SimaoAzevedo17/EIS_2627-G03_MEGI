<?php
/**
 * BLL - WP2 Route pooling & merging (1 route : N orders) and the delivery steps.
 *
 * A courier has at most ONE active route, done with ONE vehicle.
 * Before adding orders, the total weight and volume of everything on the route
 * must fit the capacity of the vehicle type (vehicle_type.max_weight_kg / max_volume_m3).
 */
class RouteService
{
    private RouteDAO $routes;
    private OrderDAO $orders;
    private VehicleDAO $vehicles;
    private DispatchOfferDAO $offers;

    public function __construct()
    {
        $this->routes = new RouteDAO();
        $this->orders = new OrderDAO();
        $this->vehicles = new VehicleDAO();
        $this->offers = new DispatchOfferDAO();
    }

    /** Adds one or more available orders to the courier's active route (creates it if needed). */
    public function addOrders(int $courierId, int $vehicleId, array $orderIds): array
    {
        $orderIds = array_unique(array_map('intval', $orderIds));
        if (count($orderIds) === 0) {
            throw new ApiException('Selecione pelo menos uma encomenda.', 422);
        }

        Database::transaction(function () use ($courierId, $vehicleId, $orderIds) {
            $route = $this->routes->findActiveByCourier($courierId); // locked (FOR UPDATE)
            if ($route !== null) {
                $vehicleId = (int) $route['vehicle_id']; // the route keeps its vehicle
            }
            $vehicle = $this->findUsableVehicle($courierId, $vehicleId);

            // Load already on the route + the new orders
            $load = $route ? $this->routes->currentLoad((int) $route['id']) : ['weight_kg' => 0, 'volume_m3' => 0];
            $totalWeight = (float) $load['weight_kg'];
            $totalVolume = (float) $load['volume_m3'];

            foreach ($orderIds as $orderId) {
                $order = $this->orders->findByIdForUpdate($orderId); // locked: no other courier can take it now
                if ($order === null || $order['status'] !== 'pending' || $order['route_id'] !== null || $order['paid_at'] === null) {
                    throw new ApiException("A encomenda #$orderId já não está disponível.", 409);
                }
                if ($this->offers->hasOpenOfferForOtherCourier($orderId, $courierId)) {
                    throw new ApiException("A encomenda #$orderId está a ser proposta a outro estafeta.", 409);
                }
                $totalWeight += (float) $order['total_weight_kg'];
                $totalVolume += (float) $order['total_volume_m3'];
            }

            // ---- WP2 capacity validation ----
            if ($totalWeight > (float) $vehicle['max_weight_kg'] || $totalVolume > (float) $vehicle['max_volume_m3']) {
                throw new ApiException(sprintf(
                    'Capacidade excedida: a rota ficaria com %.2f kg / %.3f m³, mas o veículo %s (%s) suporta %.2f kg / %.3f m³.',
                    $totalWeight, $totalVolume, $vehicle['license_plate'], $vehicle['type_name'],
                    $vehicle['max_weight_kg'], $vehicle['max_volume_m3']
                ), 422);
            }

            $routeId = $route ? (int) $route['id'] : $this->routes->insert($courierId, $vehicleId);
            foreach ($orderIds as $orderId) {
                $this->orders->assignToRoute($orderId, $routeId);
                $this->offers->closeOpenForOrder($orderId);
            }
        });

        return $this->getActiveRoute($courierId);
    }

    private function findUsableVehicle(int $courierId, int $vehicleId): array
    {
        foreach ($this->vehicles->listUsableByCourier($courierId) as $vehicle) {
            if ((int) $vehicle['id'] === $vehicleId) {
                return $vehicle;
            }
        }
        throw new ApiException('Escolha um dos seus veículos aprovados e com documentos válidos.', 422);
    }

    /** The active route with its orders, current load and the ordered list of stops for the map. */
    public function getActiveRoute(int $courierId): ?array
    {
        $route = $this->routes->findActiveByCourier($courierId);
        if ($route === null) {
            return null;
        }
        $orderService = new OrderService();
        $route['orders'] = array_map([$orderService, 'decorate'], $this->orders->listByRoute((int) $route['id']));
        $route['load'] = $this->routes->currentLoad((int) $route['id']);
        $route['start'] = (new DispatchService())->courierPosition($courierId);
        $route['stops'] = $this->planStops($route['start'], $route['orders']);
        return $route;
    }

    /**
     * Orders the stops with the "nearest neighbour" rule:
     * from where we are, always go to the closest stop we are allowed to visit.
     * A drop-off is only allowed after its pick-up.
     */
    private function planStops(array $start, array $orders): array
    {
        $available = [];
        $waitingDropOff = [];
        foreach ($orders as $o) {
            $drop = ['type' => 'dropoff', 'order_id' => (int) $o['id'], 'lat' => (float) $o['dest_lat'], 'long' => (float) $o['dest_long']];
            if ($o['status'] === 'initiated') {
                $available[] = ['type' => 'pickup', 'order_id' => (int) $o['id'], 'lat' => (float) $o['origin_lat'], 'long' => (float) $o['origin_long']];
                $waitingDropOff[$o['id']] = $drop;
            } elseif ($o['status'] === 'in_progress') {
                $available[] = $drop; // already picked up
            }
        }

        $stops = [];
        [$lat, $long] = $start;
        while ($available) {
            $bestIndex = 0;
            foreach ($available as $i => $stop) {
                if (OsrmService::haversineKm($lat, $long, $stop['lat'], $stop['long'])
                    < OsrmService::haversineKm($lat, $long, $available[$bestIndex]['lat'], $available[$bestIndex]['long'])) {
                    $bestIndex = $i;
                }
            }
            $next = $available[$bestIndex];
            array_splice($available, $bestIndex, 1);
            $stops[] = $next;
            [$lat, $long] = [$next['lat'], $next['long']];
            if ($next['type'] === 'pickup') {
                $available[] = $waitingDropOff[$next['order_id']]; // now the drop-off can be visited
            }
        }
        return $stops;
    }

    /** Returns the order if it is on this courier's active route. */
    public function getCourierOrder(int $orderId, int $courierId): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null || (int) ($order['courier_id'] ?? 0) !== $courierId) {
            throw new ApiException('Esta encomenda não está na sua rota.', 404);
        }
        return $order;
    }

    /** Initiated -> In Progress (parcel picked up). */
    public function startDelivery(int $orderId, int $courierId): void
    {
        $order = $this->getCourierOrder($orderId, $courierId);
        if ($order['status'] !== 'initiated') {
            throw new ApiException('Só pode iniciar encomendas no estado "Initiated".', 409);
        }
        $this->orders->setStatus($orderId, 'in_progress');
    }

    /** Courier cancels: the order returns to the list of available orders (attempt + 1). */
    public function release(int $orderId, int $courierId): void
    {
        $order = $this->getCourierOrder($orderId, $courierId);
        if (!in_array($order['status'], ['initiated', 'in_progress'], true)) {
            throw new ApiException('Esta encomenda não pode ser cancelada agora.', 409);
        }
        $this->orders->releaseFromRoute($orderId);
        $this->closeRouteIfFinished((int) $order['route_id']);
        (new DispatchService())->dispatchOrder($orderId);
    }

    /** In Progress -> Completed with the electronic proof of delivery (signature or photo). */
    public function complete(int $orderId, int $courierId, ?string $signatureDataUrl, ?array $photo): void
    {
        $order = $this->getCourierOrder($orderId, $courierId);
        if ($order['status'] === 'rto_hold') {
            throw new ApiException('Encomenda retida (RTO): aguarde o pagamento do cliente.', 409);
        }
        if ($order['status'] !== 'in_progress') {
            throw new ApiException('Inicie a entrega antes de a concluir.', 409);
        }
        if (empty($signatureDataUrl) && $photo === null) {
            throw new ApiException('O e-POD é obrigatório: assinatura ou fotografia.', 422);
        }
        $signaturePath = empty($signatureDataUrl) ? null : FileStorage::saveSignature($signatureDataUrl);
        $photoPath = $photo === null ? null : FileStorage::saveUpload($photo, 'epod');
        $this->orders->complete($orderId, $signaturePath, $photoPath);
        $this->closeRouteIfFinished((int) $order['route_id']);
    }

    /** When no order is left to deliver, the route is closed. */
    private function closeRouteIfFinished(int $routeId): void
    {
        if ($this->routes->countOpenOrders($routeId) > 0) {
            return;
        }
        $delivered = count(array_filter($this->orders->listByRoute($routeId), fn ($o) => $o['status'] === 'completed'));
        $this->routes->close($routeId, $delivered > 0 ? 'completed' : 'cancelled');
    }

    public function history(int $courierId): array
    {
        return $this->orders->listCompletedByCourier($courierId);
    }

    public function availableOrders(int $courierId): array
    {
        $orderService = new OrderService();
        return array_map([$orderService, 'decorate'], $this->orders->listAvailableForCourier($courierId));
    }
}
