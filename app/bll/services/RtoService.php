<?php
/**
 * BLL - WP4 Re-weighing and Return To Origin (RTO) hold.
 *
 * While an order is "initiated" or "in_progress" the courier submits the real weight.
 * If it is higher than the declared weight:
 *   new price   = pricing formula with the real weight
 *   amount due  = (new price - price already paid) + distance_km * rate_km
 *   status      = rto_hold  (courier must stop; client sees the reason and pays online)
 * When the client pays (PaymentService, purpose "rto") the order returns to its previous status and the
 * client's choice (rto_outcome) says whether it ends "completed" (delivered) or "returned" (back to origin).
 *
 * The reference weight is the last weight measured (real_weight_kg) or, if none, the declared one,
 * so weighing the same parcel again does not open a second hold. The distance adjustment is charged
 * only on the first RTO of an order.
 */
class RtoService
{
    public function weigh(int $orderId, int $courierId, mixed $realWeightInput): array
    {
        $realWeight = Validator::number($realWeightInput, 'Peso real', 0.01, 5000);
        $routeService = new RouteService();
        $order = $routeService->getCourierOrder($orderId, $courierId);
        if (!in_array($order['status'], ['initiated', 'in_progress'], true)) {
            throw new ApiException('Só pode pesar encomendas nos estados "Aceite" ou "Em curso".', 409);
        }

        $orders = new OrderDAO();
        $declared = (float) $order['total_weight_kg'];
        $lastWeighed = $order['real_weight_kg'] === null ? null : (float) $order['real_weight_kg'];
        // Already had an RTO (an earlier weight above the declared one): distance was charged then.
        $alreadyRto = $lastWeighed !== null && $lastWeighed > $declared;
        $reference = $alreadyRto ? $lastWeighed : $declared;
        if ($realWeight <= $reference) {
            if (!$alreadyRto) {
                $orders->saveRealWeight($orderId, $realWeight);
            }
            return ['rto' => false, 'message' => 'Peso confirmado. A entrega pode continuar.'];
        }

        $pricing = new PricingService();
        $distance = (float) $order['distance_km'];
        $newPrice = $pricing->calculate($distance, $realWeight, (float) $order['total_volume_m3'])['total'];
        $difference = max(0, $newPrice - (float) $order['price']);
        $distanceAdjustment = $alreadyRto ? 0.0 : round($distance * $pricing->getRates()['rate_km'], 2);
        $amountDue = round($difference + $distanceAdjustment, 2);

        $reason = sprintf(
            'Peso real (%.2f kg) superior ao %s (%.2f kg). Diferença de tarifa %.2f € + ajuste de distância (RTO) %.2f €.',
            $realWeight, $alreadyRto ? 'pesado anteriormente' : 'declarado', $reference, $difference, $distanceAdjustment
        );
        $orders->putOnRtoHold($orderId, $realWeight, max($newPrice, (float) $order['price']), $amountDue, $reason, $order['status']);

        // WP2: with the real weight the route may no longer fit the vehicle (checked with the new weight saved).
        $capacityProblem = $routeService->capacityProblem((int) $order['route_id']);
        if ($capacityProblem !== null) {
            $reason .= ' ' . $capacityProblem . ($order['status'] === 'initiated'
                ? ' Se escolher a entrega, a encomenda passa para um estafeta com um veículo adequado.'
                : ' O estafeta deve confirmar com a empresa antes de continuar.');
            $orders->setRtoReason($orderId, $reason);
        }

        return ['rto' => true, 'amount_due' => $amountDue, 'message' => 'Encomenda retida (RTO). Pare a entrega até o cliente pagar ' . number_format($amountDue, 2) . ' €.'];
    }
}
