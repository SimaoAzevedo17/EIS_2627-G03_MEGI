<?php
/** BLL - Public statistics (home page) and the admin analytics dashboard. */
class StatsService
{
    private StatsDAO $stats;

    public function __construct()
    {
        $this->stats = new StatsDAO();
    }

    /** Visible without login (section 3 of the spec). */
    public function publicStats(): array
    {
        return [
            'routes_today'     => $this->stats->countRoutesToday(),
            'active_couriers'  => $this->stats->countActiveCouriers(),
            'vehicles_by_type' => $this->stats->vehiclesByType(),
        ];
    }

    public function adminStats(): array
    {
        $byStatus = [];
        foreach ($this->stats->ordersByStatus() as $row) {
            $byStatus[$row['status']] = (int) $row['total'];
        }
        $paidOrders = $this->stats->countOrdersPastPayment();
        $rtoIncidents = $this->stats->rtoIncidents();
        $revenue = $this->stats->revenueByMonth();

        return [
            'orders_by_status'       => $byStatus,
            'orders_total'           => array_sum($byStatus),
            'orders_completed'       => $byStatus['completed'] ?? 0,
            'orders_in_transit'      => ($byStatus['initiated'] ?? 0) + ($byStatus['in_progress'] ?? 0),
            'active_couriers'        => $this->stats->countActiveCouriers(),
            'users_by_role'          => $this->stats->countUsersByRole(),
            'vehicles_by_type'       => $this->stats->vehiclesByType(),
            'revenue_by_month'       => $revenue,
            'revenue_total'          => round(array_sum(array_column($revenue, 'revenue')), 2),
            'orders_by_month'        => $this->stats->ordersByMonth(),
            'avg_delivery_minutes'   => $this->stats->averageDeliveryMinutes(),
            'rto_incidents'          => $rtoIncidents,
            'rto_rate_percent'       => $paidOrders > 0 ? round($rtoIncidents * 100 / $paidOrders, 1) : 0,
        ];
    }
}
