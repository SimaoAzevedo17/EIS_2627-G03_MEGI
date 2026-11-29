<?php
/** DAL - table "pricing_setting" (one row, id = 1). */
class SettingsDAO extends BaseDAO
{
    public function getPricing(): array
    {
        return $this->fetchOne('SELECT base_fee, rate_km, rate_kg, updated_at FROM pricing_setting WHERE id = 1');
    }

    public function updatePricing(float $baseFee, float $rateKm, float $rateKg, int $adminId): void
    {
        $this->execute(
            'UPDATE pricing_setting SET base_fee = ?, rate_km = ?, rate_kg = ?, updated_by = ? WHERE id = 1',
            [$baseFee, $rateKm, $rateKg, $adminId]
        );
    }
}
