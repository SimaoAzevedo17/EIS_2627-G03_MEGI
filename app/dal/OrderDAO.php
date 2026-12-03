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
             WHERE r.courier_id = ? AND o.status IN ('completed', 'returned')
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

    /**
     * WP3: the courier's position is where his last drop-off happened:
     * the destination of a delivery, or the origin of an order returned after an RTO (WP4).
     */
    public function findLastDropOff(int $courierId): ?array
    {
        return $this->fetchOne(
            "SELECT IF(o.status = 'returned', o.origin_lat, o.dest_lat)   AS dest_lat,
                    IF(o.status = 'returned', o.origin_long, o.dest_long) AS dest_long
             FROM orders o JOIN route r ON r.id = o.route_id
             WHERE r.courier_id = ? AND o.status IN ('completed', 'returned')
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

    /** $status: 'completed' (delivered) or 'returned' (WP4: taken back to origin after an RTO). */
    public function complete(int $id, ?string $signature, ?string $photo, string $status = 'completed'): void
    {
        $this->execute(
            "UPDATE orders SET status = ?, completed_at = NOW(), epod_signature = ?, epod_photo = ? WHERE id = ?",
            [$status, $signature, $photo, $id]
        );
    }

    /** WP4: the parcel is heavier than declared -> Return To Origin hold. */
    public function putOnRtoHold(int $id, float $realWeight, float $newPrice, float $amountDue, string $reason, string $previousStatus): void
    {
        $this->execute(
            "UPDATE orders SET real_weight_kg = ?, rto_new_price = ?, rto_amount_due = ?, rto_reason = ?,
                               status_before_rto = ?, status = 'rto_hold'
             WHERE id = ?",
            [$realWeight, $newPrice, $amountDue, $reason, $previousStatus, $id]
        );
    }

    /** WP4: weight checked and it is fine (no hold). */
    public function saveRealWeight(int $id, float $realWeight): void
    {
        $this->execute('UPDATE orders SET real_weight_kg = ? WHERE id = ?', [$realWeight, $id]);
    }

    public function setRtoReason(int $id, string $reason): void
    {
        $this->execute('UPDATE orders SET rto_reason = ? WHERE id = ?', [$reason, $id]);
    }

    /** WP4: client chose what happens after paying: 'deliver' (completed) or 'return' (back to origin). */
    public function setRtoOutcome(int $id, string $outcome): void
    {
        $this->execute('UPDATE orders SET rto_outcome = ? WHERE id = ?', [$outcome, $id]);
    }

    /**
     * WP4: client paid -> order continues where it stopped.
     * The price becomes the recalculated freight price; the distance adjustment (RTO) is a separate
     * charge (it stays in the payment table, which is what revenue is based on), so a later
     * re-weighing compares against the real freight price.
     */
    public function releaseRtoHold(int $id): void
    {
        $this->execute(
            'UPDATE orders SET price = COALESCE(rto_new_price, price), rto_new_price = NULL, rto_amount_due = NULL,
                               status = status_before_rto, status_before_rto = NULL
             WHERE id = ?',
            [$id]
        );
    }

    /** CSV export in the import format: one line per product, lines of the same order share order_ref. */
    public function listForExport(): array
    {
        return $this->fetchAll(
            "SELECT o.id AS order_ref, u.username AS client_username, o.origin_lat, o.origin_long, o.dest_lat, o.dest_long,
                    p.description, p.category, p.weight_kg, p.volume_m3, p.quantity,
                    IF(o.paid_at IS NULL, 'no', 'yes') AS paid
             FROM orders o
             JOIN user u    ON u.id = o.client_id
             JOIN product p ON p.order_id = o.id
             ORDER BY o.id, p.id"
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
