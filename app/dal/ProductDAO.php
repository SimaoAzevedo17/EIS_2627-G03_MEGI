<?php
/** DAL - table "product" (the items inside an order). */
class ProductDAO extends BaseDAO
{
    public function insert(int $orderId, array $p): void
    {
        $this->execute(
            'INSERT INTO product (order_id, description, category, weight_kg, volume_m3, quantity) VALUES (?, ?, ?, ?, ?, ?)',
            [$orderId, $p['description'], $p['category'], $p['weight_kg'], $p['volume_m3'], $p['quantity']]
        );
    }

    public function listByOrder(int $orderId): array
    {
        return $this->fetchAll('SELECT * FROM product WHERE order_id = ? ORDER BY id', [$orderId]);
    }
}
