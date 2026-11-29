<?php
/**
 * BLL - Talks to the external MockGateway API (WP1) over HTTPS with cURL.
 * Base URL (config): https://mockgateway.com/api/base/{slug}
 *
 *   POST {base}/{slug}/init          body: amount (euros), currency, return_url, order_ref
 *   GET  {base}/{slug}/verify/{id}   -> status of the payment chosen on the checkout page
 *
 * Every failure throws a GatewayException with a readable reason, so the
 * application can show WHY the real gateway was not used.
 */
class MockGatewayClient
{
    /** Returns ['id' => payment id at MockGateway, 'url' => checkout page]. */
    public function createPayment(float $amountEuros, string $returnUrl, string $reference): array
    {
        $data = $this->request('POST', '/init', [
            'amount'     => round($amountEuros, 2), // MockGateway expects euros (5.73), not cents
            'currency'   => 'EUR',
            'return_url' => $returnUrl,
            'order_ref'  => $reference,
        ]);
        // Field names depend on the gateway template, so we accept the usual ones.
        $id = $this->firstField($data, ['id', 'payment_id', 'txn_id', 'transaction_id']);
        $url = $this->firstField($data, ['payment_url', 'checkout_url', 'checkout_link', 'url', 'redirect_url']);
        if ($id === null || $url === null) {
            throw new GatewayException('a resposta não tem o id ou o link de pagamento: ' . $this->excerpt(json_encode($data)));
        }
        return ['id' => (string) $id, 'url' => (string) $url];
    }

    /**
     * Returns the status of the payment in lower case. With the default MockGateway template
     * it is data.status: "success" (paid), "failed" (declined), "pending" or "cancelled".
     */
    public function paymentStatus(string $paymentId): string
    {
        $data = $this->request('GET', '/verify/' . rawurlencode($paymentId));
        if (isset($data['data']) && is_array($data['data'])) {
            $data = $data['data']; // never read the top-level "status" of the API call
        }
        return strtolower((string) ($this->firstField($data, ['status', 'txn_status', 'payment_status']) ?? ''));
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        if (!function_exists('curl_init')) {
            throw new GatewayException('a extensão cURL do PHP não está ativa (no php.ini, retire o ";" de "extension=curl" e reinicie o Apache).');
        }
        if (str_contains(MOCKGATEWAY_SLUG, 'COLOQUE') || str_contains(MOCKGATEWAY_KEY, 'COLOQUE')) {
            throw new GatewayException('falta configurar MOCKGATEWAY_SLUG e MOCKGATEWAY_KEY em app/config.php.');
        }

        $curl = curl_init(MOCKGATEWAY_BASE . '/' . MOCKGATEWAY_SLUG . $path);
        $headers = ['Authorization: Bearer ' . MOCKGATEWAY_KEY, 'Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        if (MOCKGATEWAY_CA_FILE !== '') {
            curl_setopt($curl, CURLOPT_CAINFO, MOCKGATEWAY_CA_FILE);
        }
        $raw = curl_exec($curl);
        $errorNumber = curl_errno($curl);
        $errorText = curl_error($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($raw === false) {
            if (in_array($errorNumber, [35, 51, 58, 60, 77], true)) {
                throw new GatewayException("erro de certificado SSL ($errorText). Indique o ficheiro de certificados em MOCKGATEWAY_CA_FILE (app/config.php) ou em curl.cainfo no php.ini.");
            }
            throw new GatewayException("sem ligação ao MockGateway ($errorText).");
        }
        if ($status < 200 || $status >= 300) {
            throw new GatewayException("o MockGateway respondeu HTTP $status: " . $this->excerpt($raw));
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new GatewayException('a resposta não é JSON: ' . $this->excerpt($raw));
        }
        // Top-level "status" = result of the API call itself (not of the payment).
        if (isset($data['status']) && in_array(strtolower((string) $data['status']), ['error', 'failed', 'fail'], true) && isset($data['message'])) {
            throw new GatewayException('o MockGateway devolveu erro: ' . $this->excerpt((string) $data['message']));
        }
        return $data;
    }

    /**
     * Looks for the first existing key. The payment details are inside "data"
     * (the top-level "status" only says the API call worked), so "data" is checked first.
     */
    private function firstField(array $data, array $keys): mixed
    {
        foreach ([$data['data'] ?? [], $data] as $source) {
            foreach ($keys as $key) {
                if (is_array($source) && isset($source[$key]) && $source[$key] !== '') {
                    return $source[$key];
                }
            }
        }
        return null;
    }

    private function excerpt(string $text): string
    {
        return mb_substr(trim(strip_tags($text)), 0, 200);
    }
}
