<?php
/** BLL - Creating and reading orders (client side). */
class OrderService
{
    public const STATUS_LABELS = [
        'awaiting_payment' => 'A aguardar pagamento',
        'pending'          => 'À espera de estafeta',
        'initiated'        => 'Aceite',
        'in_progress'      => 'Em curso',
        'rto_hold'         => 'Retida (RTO) — pagamento em falta',
        'completed'        => 'Concluída',
        'returned'         => 'Devolvida à origem (RTO)',
        'cancelled'        => 'Cancelada',
    ];

    /** Fixed list of product categories: the client picks one from a combo box. */
    public const PRODUCT_CATEGORIES = [
        'Documentos', 'Eletrónica', 'Alimentação e bebidas', 'Vestuário e calçado',
        'Livros e papelaria', 'Casa e mobiliário', 'Peças e ferramentas', 'Outros',
    ];

    private OrderDAO $orders;
    private ProductDAO $products;

    public function __construct()
    {
        $this->orders = new OrderDAO();
        $this->products = new ProductDAO();
    }

    /** Validates the payload and returns the clean coordinates and products. */
    private function validateOrderData(array $data): array
    {
        $clean = [
            'origin_lat'  => Validator::latitude($data['origin_lat'] ?? null, 'Latitude de origem'),
            'origin_long' => Validator::longitude($data['origin_long'] ?? null, 'Longitude de origem'),
            'dest_lat'    => Validator::latitude($data['dest_lat'] ?? null, 'Latitude de destino'),
            'dest_long'   => Validator::longitude($data['dest_long'] ?? null, 'Longitude de destino'),
            'products'    => [],
        ];
        $products = $data['products'] ?? [];
        if (!is_array($products) || count($products) === 0) {
            throw new ApiException('A encomenda deve ter pelo menos um produto.', 422);
        }
        foreach ($products as $p) {
            $clean['products'][] = [
                'description' => Validator::text($p['description'] ?? '', 'Descrição'),
                'category'    => Validator::oneOf(trim((string) ($p['category'] ?? '')), self::PRODUCT_CATEGORIES, 'Categoria'),
                'weight_kg'   => Validator::number($p['weight_kg'] ?? null, 'Peso', 0.01, 5000),
                'volume_m3'   => Validator::number($p['volume_m3'] ?? null, 'Volume', 0.001, 30),
                'quantity'    => Validator::integer($p['quantity'] ?? null, 'Quantidade'),
            ];
        }
        return $clean;
    }

    /** Price preview shown before the client confirms the order. */
    public function quote(array $data): array
    {
        $clean = $this->validateOrderData($data);
        return $this->priceFor($clean);
    }

    private function priceFor(array $clean): array
    {
        $weight = 0;
        $volume = 0;
        foreach ($clean['products'] as $p) {
            $weight += $p['weight_kg'] * $p['quantity'];
            $volume += $p['volume_m3'] * $p['quantity'];
        }
        $distance = (new OsrmService())->roadDistanceKm(
            $clean['origin_lat'], $clean['origin_long'], $clean['dest_lat'], $clean['dest_long']
        );
        $quote = (new PricingService())->calculate($distance, $weight, $volume);
        $quote['total_volume_m3'] = round($volume, 3);
        return $quote;
    }

    /** Saves the order and its products in one transaction. Status: awaiting_payment. */
    public function create(int $clientId, array $data): array
    {
        $orderId = Database::transaction(fn () => $this->createInsideTransaction($clientId, $data));
        $order = $this->getDetails($orderId);
        $quote = (new PricingService())->calculate(
            (float) $order['distance_km'], (float) $order['total_weight_kg'], (float) $order['total_volume_m3']
        );
        return ['order' => $order, 'quote' => $quote];
    }

    /** Validates, prices and inserts the order + products. The caller must open the transaction. */
    public function createInsideTransaction(int $clientId, array $data): int
    {
        $clean = $this->validateOrderData($data);
        $quote = $this->priceFor($clean);
        $orderId = $this->orders->insert([
            'client_id'       => $clientId,
            'origin_lat'      => $clean['origin_lat'],
            'origin_long'     => $clean['origin_long'],
            'dest_lat'        => $clean['dest_lat'],
            'dest_long'       => $clean['dest_long'],
            'distance_km'     => $quote['distance_km'],
            'total_weight_kg' => $quote['actual_weight_kg'],
            'total_volume_m3' => $quote['total_volume_m3'],
            'price'           => $quote['total'],
        ]);
        foreach ($clean['products'] as $product) {
            $this->products->insert($orderId, $product);
        }
        return $orderId;
    }

    public function listForClient(int $clientId): array
    {
        return array_map([$this, 'decorate'], $this->orders->listByClient($clientId));
    }

    public function getDetails(int $orderId): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null) {
            throw new ApiException('Encomenda não encontrada.', 404);
        }
        return $this->decorate($order);
    }

    /** Checks the user can see this order: its client, its courier, staff or admin. */
    public function getForUser(int $orderId, array $user): array
    {
        $order = $this->getDetails($orderId);
        $allowed = match ($user['role']) {
            'client'  => (int) $order['client_id'] === $user['id'],
            'courier' => (int) ($order['courier_id'] ?? 0) === $user['id'] || $order['status'] === 'pending',
            default   => true,
        };
        if (!$allowed) {
            throw new ApiException('Não tem acesso a esta encomenda.', 403);
        }
        return $order;
    }

    /** The client can cancel only before paying (after payment the order is in the dispatch queue - WP1/WP3). */
    public function cancelByClient(int $orderId, int $clientId): array
    {
        Database::transaction(function () use ($orderId, $clientId) {
            $order = $this->orders->findByIdForUpdate($orderId);
            if ($order === null || (int) $order['client_id'] !== $clientId) {
                throw new ApiException('Encomenda não encontrada.', 404);
            }
            if ($order['status'] !== 'awaiting_payment') {
                throw new ApiException('Só pode cancelar encomendas que ainda não foram pagas.', 409);
            }
            $this->orders->setStatus($orderId, 'cancelled');
            (new DispatchOfferDAO())->closeOpenForOrder($orderId);
        });
        return $this->getDetails($orderId);
    }

    /** Adds the products list and a readable status label. */
    public function decorate(array $order): array
    {
        $order['products'] = $this->products->listByOrder((int) $order['id']);
        $order['status_label'] = self::STATUS_LABELS[$order['status']] ?? $order['status'];
        return $order;
    }
}
