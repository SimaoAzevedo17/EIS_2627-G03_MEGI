<?php
/**
 * BLL - WP4 Re-weighing and Return To Origin (RTO) hold.
 *
 * While an order is "initiated" or "in_progress" the courier submits the real weight.
 * If it is higher than the declared weight:
 *   new price   = pricing formula with the real weight
 *   amount due  = (new price - price already paid) + distance_km * rate_km
 *   status      = rto_hold  (courier must stop; client sees the reason and pays online)
 * When the client pays (PaymentService, purpose "rto") the order returns to its previous status.
 */
class RtoService
{
    public function weigh(int $orderId, int $courierId, mixed $realWeightInput): array
    {
        $realWeight = Validator::number($realWeightInput, 'Peso real', 0.01, 5000);
        $routeService = new RouteService();
        $order = $routeService->getCourierOrder($orderId, $courierId);
        if (!in_array($order['status'], ['initiated', 'in_progress'], true)) {
            throw new ApiException('Só pode pesar encomendas nos estados "Initiated" ou "In Progress".', 409);
        }

        $orders = new OrderDAO();
        $declared = (float) $order['total_weight_kg'];
        if ($realWeight <= $declared) {
            $orders->saveRealWeight($orderId, $realWeight);
            return ['rto' => false, 'message' => 'Peso confirmado. A entrega pode continuar.'];
        }

        $pricing = new PricingService();
        $distance = (float) $order['distance_km'];
        $newPrice = $pricing->calculate($distance, $realWeight, (float) $order['total_volume_m3'])['total'];
        $difference = max(0, $newPrice - (float) $order['price']);
        $distanceAdjustment = $distance * $pricing->getRates()['rate_km'];
        $amountDue = round($difference + $distanceAdjustment, 2);

        $reason = sprintf(
            'Peso real (%.2f kg) superior ao declarado (%.2f kg). Diferença de tarifa %.2f € + ajuste de distância %.2f €.',
            $realWeight, $declared, $difference, $distanceAdjustment
        );
        $orders->putOnRtoHold($orderId, $realWeight, $amountDue, $reason, $order['status']);

        return ['rto' => true, 'amount_due' => $amountDue, 'message' => 'Encomenda retida (RTO). Pare a entrega até o cliente pagar ' . number_format($amountDue, 2) . ' €.'];
    }
}
