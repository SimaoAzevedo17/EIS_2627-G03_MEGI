<?php
/**
 * BLL - WP1 Virtual payments through the MockGateway API (https://mockgateway.com).
 *
 * Flow:
 *  1. start()     creates a "payment" row and a payment at MockGateway (MockGatewayClient),
 *                 and returns the checkout URL the browser must open.
 *  2. The client chooses success / decline on the MockGateway page.
 *  3. MockGateway redirects to  api/index.php/payments/{id}/return
 *     (or to api/index.php/payments/return?id=<gateway id> if the redirect URL is set in its dashboard)
 *  4. confirm()   asks MockGateway for the real result and, if paid,
 *                 - purpose "order": order becomes "pending" (now visible to couriers) + dispatch (WP3)
 *                 - purpose "rto":   order leaves the RTO hold (WP4); the client's choice (rto_outcome)
 *                                    says if it is then delivered or returned to origin
 */
class PaymentService
{
    private PaymentDAO $payments;
    private OrderDAO $orders;

    public function __construct()
    {
        $this->payments = new PaymentDAO();
        $this->orders = new OrderDAO();
    }

    /** Returns ['checkout_url' => ..., 'mode' => 'mockgateway'|'simulated']. */
    public function start(int $orderId, int $clientId, string $purpose, ?string $rtoOutcome = null): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null || (int) $order['client_id'] !== $clientId) {
            throw new ApiException('Encomenda não encontrada.', 404);
        }
        if ($purpose === 'order' && $order['status'] !== 'awaiting_payment') {
            throw new ApiException('Esta encomenda já foi paga.', 409);
        }
        if ($purpose === 'rto' && $order['status'] !== 'rto_hold') {
            throw new ApiException('Esta encomenda não tem valores em falta.', 409);
        }
        if ($purpose === 'rto') {
            // WP4: "released from RTO hold and completed or returned" - the client chooses.
            $this->orders->setRtoOutcome($orderId, Validator::oneOf($rtoOutcome ?? 'deliver', ['deliver', 'return'], 'Opção'));
        }
        $amount = $purpose === 'order' ? (float) $order['price'] : (float) $order['rto_amount_due'];
        $paymentId = $this->payments->insert($orderId, $purpose, $amount);
        $returnUrl = Request::baseUrl() . "/api/index.php/payments/$paymentId/return";
        unset($_SESSION['gateway_error']);

        if (!MOCKGATEWAY_OFFLINE) {
            try {
                $payment = (new MockGatewayClient())->createPayment($amount, $returnUrl, "PANDA-$orderId-$paymentId");
                $this->payments->setGatewayRef($paymentId, $payment['id']);
                return ['checkout_url' => $payment['url'], 'mode' => 'mockgateway', 'payment_id' => $paymentId];
            } catch (GatewayException $e) {
                // Keep the reason: it is written to the PHP error log and shown on the simulated page.
                error_log('MockGateway: ' . $e->getMessage());
                $_SESSION['gateway_error'] = $e->getMessage();
            }
        }
        $this->payments->setGatewayRef($paymentId, 'sim_' . $paymentId);
        return [
            'checkout_url' => Request::baseUrl() . "/api/index.php/payments/$paymentId/simulate",
            'mode'         => 'simulated',
            'payment_id'   => $paymentId,
        ];
    }

    /**
     * Called when the browser comes back from the gateway.
     * Returns 'ok' (paid and applied), 'failed' (not paid) or 'rejected' (paid at the gateway, but the
     * order no longer needs it: already paid by another payment, or cancelled). A rejected payment is
     * never applied to the order and does not count as revenue (WP1: one payment per order).
     */
    public function confirm(int $paymentId, int $clientId, array $query): string
    {
        $payment = $this->payments->findById($paymentId);
        if ($payment === null) {
            throw new ApiException('Pagamento não encontrado.', 404);
        }
        $order = $this->orders->findById((int) $payment['order_id']);
        if ((int) $order['client_id'] !== $clientId) {
            throw new ApiException('Este pagamento não lhe pertence.', 403);
        }
        if ($payment['status'] === 'paid') {
            return 'ok'; // page refreshed: already applied
        }
        if ($payment['status'] === 'rejected') {
            return 'rejected';
        }

        $paid = $this->gatewaySaysPaid((string) $payment['gateway_ref'], $query);
        if (!$paid) {
            $this->payments->markFailed($paymentId);
            return 'failed';
        }

        $result = Database::transaction(function () use ($payment, $paymentId) {
            $orderId = (int) $payment['order_id'];
            $order = $this->orders->findByIdForUpdate($orderId); // locked: two payments can't both apply
            $expected = $payment['purpose'] === 'order' ? 'awaiting_payment' : 'rto_hold';
            if ($order === null || $order['status'] !== $expected) {
                $this->payments->markRejected($paymentId);
                return 'rejected';
            }
            if (!$this->payments->markPaid($paymentId)) {
                return 'ok'; // another request already applied it
            }
            if ($payment['purpose'] === 'order') {
                $this->orders->markPaid($orderId);
            } else {
                $this->orders->releaseRtoHold($orderId);
            }
            return 'ok';
        });

        if ($result === 'ok' && $payment['purpose'] === 'order') {
            (new DispatchService())->dispatchOrder((int) $payment['order_id']); // WP3
        }
        if ($result === 'ok' && $payment['purpose'] === 'rto') {
            // WP2/WP4: a parcel that no longer fits the vehicle leaves the route and is dispatched again
            (new RouteService())->removeIfOverCapacity((int) $payment['order_id']);
        }
        return $result;
    }

    private function gatewaySaysPaid(string $gatewayRef, array $query): bool
    {
        // MockGateway payment statuses: success (paid), failed (declined), pending, cancelled.
        $okValues = ['success', 'succeeded', 'paid', 'completed', 'approved'];
        if (str_starts_with($gatewayRef, 'sim_')) {
            return ($query['result'] ?? '') === 'success'; // our simulated checkout
        }
        // Ask the gateway (never trust only the URL the browser came back with).
        try {
            return in_array((new MockGatewayClient())->paymentStatus($gatewayRef), $okValues, true);
        } catch (GatewayException $e) {
            error_log('MockGateway verify: ' . $e->getMessage());
        }
        // Fallback: status sent in the redirect (e.g. "?status=success&id=...").
        $status = strtolower($query['status'] ?? $query['redirect_status'] ?? '');
        return in_array($status, $okValues, true);
    }

    /** The gateway redirect may only carry its own payment id (?id=...): find our payment by it. */
    public function findIdByGatewayRef(array $query): int
    {
        $ref = (string) ($query['id'] ?? $query['payment_id'] ?? $query['txn_id'] ?? '');
        $payment = $ref === '' ? null : $this->payments->findByGatewayRef($ref);
        if ($payment === null) {
            throw new ApiException('Pagamento não encontrado.', 404);
        }
        return (int) $payment['id'];
    }

    public function getPaymentWithOrder(int $paymentId, int $clientId): array
    {
        $payment = $this->payments->findById($paymentId);
        $order = $payment ? $this->orders->findById((int) $payment['order_id']) : null;
        if ($order === null || (int) $order['client_id'] !== $clientId) {
            throw new ApiException('Pagamento não encontrado.', 404);
        }
        return $payment;
    }
}
