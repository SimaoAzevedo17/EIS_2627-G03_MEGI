<?php
/** DAL - table "route" (WP2: one route holds 1..N orders). */
class RouteDAO extends BaseDAO
{
    public function findActiveByCourier(int $courierId): ?array
    {
        return $this->fetchOne(
            "SELECT r.*, v.license_plate, v.model, t.type_name, t.max_weight_kg, t.max_volume_m3
             FROM route r
             JOIN vehicle v ON v.id = r.vehicle_id
             JOIN vehicle_type t ON t.id = v.vehicle_type_id
             WHERE r.courier_id = ? AND r.status = 'active'
             FOR UPDATE",
            [$courierId]
        );
    }

    /** Route with its vehicle capacity (no lock). */
    public function findById(int $routeId): ?array
    {
        return $this->fetchOne(
            "SELECT r.*, v.license_plate, t.max_weight_kg, t.max_volume_m3
             FROM route r
             JOIN vehicle v ON v.id = r.vehicle_id
             JOIN vehicle_type t ON t.id = v.vehicle_type_id
             WHERE r.id = ?",
            [$routeId]
        );
    }

    /** Active route of a courier with its vehicle capacity (no lock, used by WP3 dispatch). */
    public function findActiveWithCapacity(int $courierId): ?array
    {
        return $this->fetchOne(
            "SELECT r.id, t.max_weight_kg, t.max_volume_m3
             FROM route r
             JOIN vehicle v ON v.id = r.vehicle_id
             JOIN vehicle_type t ON t.id = v.vehicle_type_id
             WHERE r.courier_id = ? AND r.status = 'active'",
            [$courierId]
        );
    }

    public function insert(int $courierId, int $vehicleId): int
    {
        $this->execute("INSERT INTO route (courier_id, vehicle_id, status) VALUES (?, ?, 'active')", [$courierId, $vehicleId]);
        return (int) $this->db->lastInsertId();
    }

    /** Total weight/volume already loaded on a route (orders still to deliver). */
    public function currentLoad(int $routeId): array
    {
        return $this->fetchOne(
            "SELECT COALESCE(SUM(COALESCE(real_weight_kg, total_weight_kg)), 0) AS weight_kg,
                    COALESCE(SUM(total_volume_m3), 0) AS volume_m3
             FROM orders WHERE route_id = ? AND status IN ('initiated', 'in_progress', 'rto_hold')",
            [$routeId]
        );
    }

    public function countOpenOrders(int $routeId): int
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS n FROM orders WHERE route_id = ? AND status IN ('initiated', 'in_progress', 'rto_hold')",
            [$routeId]
        );
        return (int) $row['n'];
    }

    public function close(int $routeId, string $status): void
    {
        $this->execute('UPDATE route SET status = ?, completed_at = NOW() WHERE id = ?', [$status, $routeId]);
    }
}
