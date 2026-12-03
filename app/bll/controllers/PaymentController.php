<?php
/** BLL controller - WP1 payments (MockGateway) and WP4 RTO payments. */
class PaymentController
{
    public function payOrder(Request $request): void
    {
        $client = Auth::requireRole('client');
        Response::json((new PaymentService())->start($request->param('id'), $client['id'], 'order'));
    }

    public function payRto(Request $request): void
    {
        $client = Auth::requireRole('client');
        Response::json((new PaymentService())->start($request->param('id'), $client['id'], 'rto', $request->input('outcome')));
    }

    /** MockGateway sends the browser back here; we confirm and redirect to the client page. */
    public function gatewayReturn(Request $request): void
    {
        $client = Auth::requireRole('client');
        $paymentId = $request->param('id');
        $service = new PaymentService();
        $result = $service->confirm($paymentId, $client['id'], $_GET); // ok | failed | rejected
        $payment = $service->getPaymentWithOrder($paymentId, $client['id']);
        Response::redirect(Request::baseUrl() . '/client.php?payment=' . $result . '&order=' . $payment['order_id']);
    }

    /** Same, when MockGateway only sends its own id: payments/return?status=success&id=... */
    public function gatewayReturnByRef(Request $request): void
    {
        $request->params['id'] = (string) (new PaymentService())->findIdByGatewayRef($_GET);
        $this->gatewayReturn($request);
    }

    /**
     * Offline replacement for the MockGateway checkout page (MOCKGATEWAY_OFFLINE = true,
     * or when mockgateway.com can't be reached). It plays the role of the external gateway.
     */
    public function simulatedCheckout(Request $request): void
    {
        $client = Auth::requireRole('client');
        $payment = (new PaymentService())->getPaymentWithOrder($request->param('id'), $client['id']);
        $returnUrl = Request::baseUrl() . '/api/index.php/payments/' . (int) $payment['id'] . '/return';
        $amount = number_format((float) $payment['amount'], 2, ',', ' ');
        $reason = isset($_SESSION['gateway_error'])
            ? '<p class="form-alert" data-state="error">O MockGateway real não foi usado: '
              . htmlspecialchars($_SESSION['gateway_error']) . '</p>'
            : '<p class="form-alert" data-state="success">Modo offline (MOCKGATEWAY_OFFLINE = true).</p>';
        header('Content-Type: text/html; charset=utf-8');
        echo <<<HTML
        <!DOCTYPE html>
        <html lang="pt-PT"><head><meta charset="UTF-8"><title>MockGateway (simulado)</title>
        <link rel="stylesheet" href="../../../../style.css"></head>
        <body><main class="page-main"><section class="dashboard-panel">
        <h2>MockGateway — checkout simulado</h2>
        {$reason}
        <p>Encomenda #{$payment['order_id']} · Montante: <strong>{$amount} €</strong></p>
        <p>Escolha o resultado do pagamento:</p>
        <div class="approval-actions">
          <a class="primary-button" href="{$returnUrl}?result=success">Pagamento aprovado</a>
          <a class="secondary-button" href="{$returnUrl}?result=declined">Pagamento recusado</a>
        </div></section></main></body></html>
        HTML;
    }
}
