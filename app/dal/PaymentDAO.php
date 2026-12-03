<?php
/** DAL - table "payment" (WP1 and WP4). */
class PaymentDAO extends BaseDAO
{
    public function insert(int $orderId, string $purpose, float $amount): int
    {
        $this->execute(
            "INSERT INTO payment (order_id, purpose, amount, status) VALUES (?, ?, ?, 'created')",
            [$orderId, $purpose, $amount]
        );
        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM payment WHERE id = ?', [$id]);
    }

    public function setGatewayRef(int $id, string $ref): void
    {
        $this->execute('UPDATE payment SET gateway_ref = ? WHERE id = ?', [$ref, $id]);
    }

    /** Returns true only the first time (so a payment is never applied twice). */
    public function markPaid(int $id): bool
    {
        return $this->execute("UPDATE payment SET status = 'paid', paid_at = NOW() WHERE id = ? AND status = 'created'", [$id]) === 1;
    }

    /** Paid at the gateway but not applied: the order was already paid or was cancelled meanwhile. */
    public function markRejected(int $id): void
    {
        $this->execute("UPDATE payment SET status = 'rejected', paid_at = NOW() WHERE id = ? AND status = 'created'", [$id]);
    }

    public function markFailed(int $id): void
    {
        $this->execute("UPDATE payment SET status = 'failed' WHERE id = ? AND status = 'created'", [$id]);
    }

    public function findByGatewayRef(string $ref): ?array
    {
        return $this->fetchOne('SELECT * FROM payment WHERE gateway_ref = ?', [$ref]);
    }
}
