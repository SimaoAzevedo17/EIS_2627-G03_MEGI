<?php
/** DAL - table "dispatch_offer" (WP3: 60 second delivery proposals). */
class DispatchOfferDAO extends BaseDAO
{
    public function insert(int $orderId, int $courierId, int $seconds): int
    {
        $this->execute(
            'INSERT INTO dispatch_offer (order_id, courier_id, offered_at, expires_at)
             VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))',
            [$orderId, $courierId, $seconds]
        );
        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM dispatch_offer WHERE id = ?', [$id]);
    }

    /** The open proposal for a courier, with the seconds left calculated by MySQL. */
    public function findOpenForCourier(int $courierId): ?array
    {
        return $this->fetchOne(
            "SELECT d.*, TIMESTAMPDIFF(SECOND, NOW(), d.expires_at) AS seconds_left,
                    o.origin_lat, o.origin_long, o.dest_lat, o.dest_long, o.distance_km,
                    o.total_weight_kg, o.total_volume_m3, o.price
             FROM dispatch_offer d JOIN orders o ON o.id = d.order_id
             WHERE d.courier_id = ? AND d.status = 'offered' AND d.expires_at > NOW()
             ORDER BY d.offered_at LIMIT 1",
            [$courierId]
        );
    }

    /** Marks old proposals as expired and returns the affected order ids. */
    public function expireOld(): array
    {
        $rows = $this->fetchAll("SELECT id, order_id FROM dispatch_offer WHERE status = 'offered' AND expires_at <= NOW()");
        foreach ($rows as $row) {
            $this->execute("UPDATE dispatch_offer SET status = 'expired' WHERE id = ?", [$row['id']]);
        }
        return array_column($rows, 'order_id');
    }

    public function setStatus(int $id, string $status): void
    {
        $this->execute('UPDATE dispatch_offer SET status = ? WHERE id = ?', [$status, $id]);
    }

    /** Couriers who received (and did not take) this order in the last $seconds seconds. */
    public function courierIdsAskedRecently(int $orderId, int $seconds): array
    {
        $rows = $this->fetchAll(
            'SELECT DISTINCT courier_id FROM dispatch_offer
             WHERE order_id = ? AND offered_at > DATE_SUB(NOW(), INTERVAL ? SECOND)',
            [$orderId, $seconds]
        );
        return array_map('intval', array_column($rows, 'courier_id'));
    }

    /** Couriers that currently have an open proposal (they can't get a second one). */
    public function courierIdsBusy(): array
    {
        $rows = $this->fetchAll("SELECT DISTINCT courier_id FROM dispatch_offer WHERE status = 'offered' AND expires_at > NOW()");
        return array_map('intval', array_column($rows, 'courier_id'));
    }

    /** Close any other open proposals for an order that has just been taken. */
    public function closeOpenForOrder(int $orderId): void
    {
        $this->execute("UPDATE dispatch_offer SET status = 'expired' WHERE order_id = ? AND status = 'offered'", [$orderId]);
    }

    /**
     * Active couriers that own at least one approved, valid vehicle big enough for the order.
     */
    public function listEligibleCouriers(float $weightKg, float $volumeM3): array
    {
        $rows = $this->fetchAll(
            "SELECT DISTINCT u.id FROM user u
             JOIN vehicle v      ON v.courier_id = u.id
             JOIN vehicle_type t ON t.id = v.vehicle_type_id
             WHERE u.role = 'courier' AND u.account_status = 'active'
               AND v.approval_status = 'approved' AND v.removed_at IS NULL
               AND v.insurance_expiry_date >= CURDATE() AND v.inspection_expiry_date >= CURDATE()
               AND t.max_weight_kg >= ? AND t.max_volume_m3 >= ?",
            [$weightKg, $volumeM3]
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    public function hasOpenOfferForOtherCourier(int $orderId, int $courierId): bool
    {
        return $this->fetchOne(
            "SELECT id FROM dispatch_offer
             WHERE order_id = ? AND courier_id <> ? AND status = 'offered' AND expires_at > NOW()",
            [$orderId, $courierId]
        ) !== null;
    }

    /** Still valid = status "offered" and the 60 seconds have not passed. */
    public function findValidOffer(int $offerId, int $courierId): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM dispatch_offer
             WHERE id = ? AND courier_id = ? AND status = 'offered' AND expires_at > NOW()",
            [$offerId, $courierId]
        );
    }
}
