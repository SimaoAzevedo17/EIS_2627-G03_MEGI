<?php
/** DAL - aggregated queries for the home page and the admin dashboard. */
class StatsDAO extends BaseDAO
{
    public function countRoutesToday(): int
    {
        return (int) $this->fetchOne('SELECT COUNT(*) AS n FROM route WHERE DATE(created_at) = CURDATE()')['n'];
    }

    public function countActiveCouriers(): int
    {
        return (int) $this->fetchOne("SELECT COUNT(*) AS n FROM user WHERE role = 'courier' AND account_status = 'active'")['n'];
    }

    public function countUsersByRole(): array
    {
        return $this->fetchAll("SELECT role, COUNT(*) AS total FROM user WHERE account_status = 'active' GROUP BY role");
    }

    public function vehiclesByType(): array
    {
        return $this->fetchAll(
            "SELECT t.type_name, COUNT(v.id) AS total
             FROM vehicle_type t
             LEFT JOIN vehicle v ON v.vehicle_type_id = t.id AND v.approval_status = 'approved' AND v.removed_at IS NULL
             GROUP BY t.id, t.type_name
             ORDER BY t.max_weight_kg"
        );
    }

    public function ordersByStatus(): array
    {
        return $this->fetchAll('SELECT status, COUNT(*) AS total FROM orders GROUP BY status');
    }

    /** Revenue (sum of paid payments) for the last 12 months. */
    public function revenueByMonth(): array
    {
        return $this->fetchAll(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS month, SUM(amount) AS revenue, COUNT(*) AS payments
             FROM payment
             WHERE status = 'paid' AND paid_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY month ORDER BY month"
        );
    }

    /** Orders created per month (for the volume chart). */
    public function ordersByMonth(): array
    {
        return $this->fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS total
             FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY month ORDER BY month"
        );
    }

    /** Average minutes between payment and delivery. */
    public function averageDeliveryMinutes(): ?float
    {
        $row = $this->fetchOne(
            "SELECT AVG(TIMESTAMPDIFF(MINUTE, paid_at, completed_at)) AS minutes FROM orders WHERE status = 'completed'"
        );
        return $row['minutes'] === null ? null : round((float) $row['minutes'], 1);
    }

    /** Orders that ever needed re-weighing (real weight above the declared one). */
    public function rtoIncidents(): int
    {
        return (int) $this->fetchOne('SELECT COUNT(*) AS n FROM orders WHERE real_weight_kg > total_weight_kg')['n'];
    }

    public function countOrdersPastPayment(): int
    {
        return (int) $this->fetchOne("SELECT COUNT(*) AS n FROM orders WHERE paid_at IS NOT NULL")['n'];
    }
}
