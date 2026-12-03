<?php
/**
 * BLL - WP3 Dynamic dispatch queue & proximity allocation.
 *
 * When an order is paid (status "pending") it is offered to the NEAREST eligible courier.
 * The courier's position is the destination of his last completed delivery (FEUP if none).
 * The courier has OFFER_SECONDS (60 s) to accept or decline; after that the offer expires
 * and the next nearest courier receives it.
 *
 * A courier who already has an active route only receives orders that still fit that route's vehicle
 * (WP2 capacity). If every eligible courier was already asked, the order is offered again to them
 * after REOFFER_SECONDS, so it does not stay forever without a proposal.
 *
 * There is no cron job: expired offers are processed every time a courier page polls
 * GET offers/current (every few seconds), which is enough for a small system.
 */
class DispatchService
{
    private DispatchOfferDAO $offers;
    private OrderDAO $orders;

    public function __construct()
    {
        $this->offers = new DispatchOfferDAO();
        $this->orders = new OrderDAO();
    }

    /** Expires old offers and dispatches every pending order that nobody is looking at. */
    public function processQueue(): void
    {
        $this->offers->expireOld();
        foreach ($this->orders->listPendingWithoutOpenOffer() as $order) {
            $this->dispatchOrder((int) $order['id']);
        }
    }

    /** Finds the nearest available courier and creates a 60 s offer. Returns the offer id or null. */
    public function dispatchOrder(int $orderId): ?int
    {
        $order = $this->orders->findById($orderId);
        if ($order === null || $order['status'] !== 'pending' || $order['route_id'] !== null) {
            return null;
        }

        $weight = (float) ($order['real_weight_kg'] ?? $order['total_weight_kg']); // WP4: real weight if weighed
        $volume = (float) $order['total_volume_m3'];
        $candidates = $this->offers->listEligibleCouriers($weight, $volume);
        $excluded = array_merge($this->offers->courierIdsAskedRecently($orderId, defined('REOFFER_SECONDS') ? REOFFER_SECONDS : 300), $this->offers->courierIdsBusy());
        $candidates = array_filter(array_diff($candidates, $excluded), fn ($id) => $this->fitsActiveRoute($id, $weight, $volume));

        $nearestId = null;
        $nearestKm = PHP_FLOAT_MAX;
        foreach ($candidates as $courierId) {
            [$lat, $long] = $this->courierPosition($courierId);
            $km = OsrmService::haversineKm($lat, $long, (float) $order['origin_lat'], (float) $order['origin_long']);
            if ($km < $nearestKm) {
                $nearestKm = $km;
                $nearestId = $courierId;
            }
        }
        if ($nearestId === null) {
            return null; // nobody left: the order stays in the "available orders" list
        }
        return $this->offers->insert($orderId, $nearestId, OFFER_SECONDS);
    }

    /** WP2 + WP3: a courier with an active route can only take the order if the route's vehicle still has room. */
    private function fitsActiveRoute(int $courierId, float $weight, float $volume): bool
    {
        $routes = new RouteDAO();
        $route = $routes->findActiveWithCapacity($courierId);
        if ($route === null) {
            return true; // no route yet: listEligibleCouriers already checked his vehicles
        }
        $load = $routes->currentLoad((int) $route['id']);
        return (float) $load['weight_kg'] + $weight <= (float) $route['max_weight_kg']
            && (float) $load['volume_m3'] + $volume <= (float) $route['max_volume_m3'];
    }

    /** [lat, long] of the last drop-off, or the default position. */
    public function courierPosition(int $courierId): array
    {
        $last = $this->orders->findLastDropOff($courierId);
        return $last ? [(float) $last['dest_lat'], (float) $last['dest_long']] : [DEFAULT_LAT, DEFAULT_LONG];
    }

    public function currentOffer(int $courierId): ?array
    {
        $this->processQueue();
        $offer = $this->offers->findOpenForCourier($courierId);
        if ($offer !== null) {
            [$lat, $long] = $this->courierPosition($courierId);
            $offer['distance_to_pickup_km'] = round(
                OsrmService::haversineKm($lat, $long, (float) $offer['origin_lat'], (float) $offer['origin_long']), 2
            );
        }
        return $offer;
    }

    /** Accepting = adding the order to the courier's route (capacity checked by RouteService). */
    public function accept(int $offerId, int $courierId, int $vehicleId): array
    {
        $offer = $this->offers->findValidOffer($offerId, $courierId);
        if ($offer === null) {
            throw new ApiException('Esta proposta já expirou ou não existe.', 410);
        }
        $route = (new RouteService())->addOrders($courierId, $vehicleId, [(int) $offer['order_id']]);
        $this->offers->setStatus($offerId, 'accepted');
        return $route;
    }

    public function decline(int $offerId, int $courierId): void
    {
        $offer = $this->offers->findValidOffer($offerId, $courierId);
        if ($offer === null) {
            throw new ApiException('Esta proposta já expirou ou não existe.', 410);
        }
        $this->offers->setStatus($offerId, 'declined');
        $this->dispatchOrder((int) $offer['order_id']); // offer it to the next nearest courier
    }
}
