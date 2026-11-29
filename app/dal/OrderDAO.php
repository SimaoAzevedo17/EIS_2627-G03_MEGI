<?php
/** DAL - table "orders". */
class OrderDAO extends BaseDAO
{
    public function insert(array $o): int
    {
        $this->execute(
            "INSERT INTO orders (client_id, origin_lat, origin_long, dest_lat, dest_long, distance_km,
                                 total_weight_kg, total_volume_m3, price, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'awaiting_payment')",
            [$o['client_id'], $o['origin_lat'], $o['origin_long'], $o['dest_lat'], $o['dest_long'],
             $o['distance_km'], $o['total_weight_kg'], $o['total_volume_m3'], $o['price']]
        );
        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT o.*, r.courier_id, r.vehicle_id, u.name AS client_name
             FROM orders o
             JOIN user u ON u.id = o.client_id
             LEFT JOIN route r ON r.id = o.route_id
             WHERE o.id = ?',
            [$id]
        );
    }

    /** Locks the row until the transaction ends, so two couriers can't take the same order. */
    public function findByIdForUpdate(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
    }

    public function listByClient(int $clientId): array
    {
        return $this->fetchAll(
            'SELECT o.*, v.license_plate, v.model AS vehicle_model, c.name AS courier_name
             FROM orders o
             LEFT JOIN route r   ON r.id = o.route_id
             LEFT JOIN vehicle v ON v.id = r.vehicle_id
             LEFT JOIN user c    ON c.id = r.courier_id
             WHERE o.client_id = ?
             ORDER BY o.created_at DESC',
            [$clientId]
        );
    }

    /**
     * Orders a courier can pick for a route (WP1 + WP2):
     * paid ("pending"), not on a route, and not currently offered to another courier.
     */
    public function listAvailableForCourier(int $courierId): array
    {
        return $this->fetchAll(
            "SELECT o.* FROM orders o
             WHERE o.status = 'pending'
               AND o.paid_at IS NOT NULL
               AND o.route_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM dispatch_offer d
                               WHERE d.order_id = o.id AND d.status = 'offered'
                                 AND d.expires_at > NOW() AND d.courier_id <> ?)
             ORDER BY o.paid_at",
            [$courierId]
        );
    }

    public function listByRoute(int $routeId): array
    {
        return $this->fetchAll('SELECT * FROM orders WHERE route_id = ? ORDER BY initiated_at, id', [$routeId]);
    }

    public function listCompletedByCourier(int $courierId): array
    {
        return $this->fetchAll(
            "SELECT o.* FROM orders o JOIN route r ON r.id = o.route_id
             WHERE r.courier_id = ? AND o.status = 'completed'
             ORDER BY o.completed_at DESC",
            [$courierId]
        );
    }

    /** Pending orders that nobody is currently looking at (used by the dispatcher). */
    public function listPendingWithoutOpenOffer(): array
    {
        return $this->fetchAll(
            "SELECT o.* FROM orders o
             WHERE o.status = 'pending' AND o.route_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM dispatch_offer d
                               WHERE d.order_id = o.id AND d.status = 'offered' AND d.expires_at > NOW())
             ORDER BY o.paid_at"
        );
    }

    /** WP3: the courier's position is the destination of his last delivery. */
    public function findLastDropOff(int $courierId): ?array
    {
        return $this->fetchOne(
            "SELECT o.dest_lat, o.dest_long FROM orders o JOIN route r ON r.id = o.route_id
             WHERE r.courier_id = ? AND o.status = 'completed'
             ORDER BY o.completed_at DESC LIMIT 1",
            [$courierId]
        );
    }

    public function markPaid(int $id): void
    {
        $this->execute("UPDATE orders SET status = 'pending', paid_at = NOW() WHERE id = ? AND status = 'awaiting_payment'", [$id]);
    }

    public function assignToRoute(int $id, int $routeId): void
    {
        $this->execute("UPDATE orders SET route_id = ?, status = 'initiated', initiated_at = NOW() WHERE id = ?", [$routeId, $id]);
    }

    public function setStatus(int $id, string $status): void
    {
        $this->execute('UPDATE orders SET status = ? WHERE id = ?', [$status, $id]);
    }

    /** Courier gives the order up: it goes back to the list of available orders. */
    public function releaseFromRoute(int $id): void
    {
        $this->execute(
            "UPDATE orders SET status = 'pending', route_id = NULL, initiated_at = NULL, attempt = attempt + 1 WHERE id = ?",
            [$id]
        );
    }

    public function complete(int $id, ?string $signature, ?string $photo): void
    {
        $this->execute(
            "UPDATE orders SET status = 'completed', completed_at = NOW(), epod_signature = ?, epod_photo = ? WHERE id = ?",
            [$signature, $photo, $id]
        );
    }

    /** WP4: the parcel is heavier than declared -> Return To Origin hold. */
    public function putOnRtoHold(int $id, float $realWeight, float $amountDue, string $reason, string $previousStatus): void
    {
        $this->execute(
            "UPDATE orders SET real_weight_kg = ?, rto_amount_due = ?, rto_reason = ?,
                               status_before_rto = ?, status = 'rto_hold'
             WHERE id = ?",
            [$realWeight, $amountDue, $reason, $previousStatus, $id]
        );
    }

    /** WP4: weight checked and it is fine (no hold). */
    public function saveRealWeight(int $id, float $realWeight): void
    {
        $this->execute('UPDATE orders SET real_weight_kg = ? WHERE id = ?', [$realWeight, $id]);
    }

    /** WP4: client paid the difference -> order continues where it stopped. */
    public function releaseRtoHold(int $id, float $amountPaid): void
    {
        $this->execute(
            'UPDATE orders SET price = price + ?, rto_amount_due = NULL, status = status_before_rto, status_before_rto = NULL
             WHERE id = ?',
            [$amountPaid, $id]
        );
    }

    /** For CSV export. */
    public function listAll(): array
    {
        return $this->fetchAll(
            'SELECT o.*, (SELECT GROUP_CONCAT(CONCAT(p.quantity, "x ", p.description) SEPARATOR "; ")
                          FROM product p WHERE p.order_id = o.id) AS products
             FROM orders o ORDER BY o.id'
        );
    }
}
