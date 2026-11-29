<?php
/**
 * BLL - Pricing model (section 5 of the specification):
 *   Price = base_fee + distance_km * rate_km + MAX(actual_weight, volume_m3 * 200) * rate_kg
 */
class PricingService
{
    public const VOLUMETRIC_FACTOR = 200; // 1 m³ counts as 200 kg

    private SettingsDAO $settings;

    public function __construct()
    {
        $this->settings = new SettingsDAO();
    }

    public function getRates(): array
    {
        $rates = $this->settings->getPricing();
        return [
            'base_fee'   => (float) $rates['base_fee'],
            'rate_km'    => (float) $rates['rate_km'],
            'rate_kg'    => (float) $rates['rate_kg'],
            'updated_at' => $rates['updated_at'],
        ];
    }

    public function updateRates(array $data, int $adminId): array
    {
        $this->settings->updatePricing(
            Validator::number($data['base_fee'] ?? null, 'Taxa base', 0, 1000),
            Validator::number($data['rate_km'] ?? null, 'Preço por km', 0, 100),
            Validator::number($data['rate_kg'] ?? null, 'Preço por kg', 0, 100),
            $adminId
        );
        return $this->getRates();
    }

    public function chargeableWeight(float $weightKg, float $volumeM3): float
    {
        return max($weightKg, $volumeM3 * self::VOLUMETRIC_FACTOR);
    }

    /** Returns every step of the calculation, so the client can see how the price was made. */
    public function calculate(float $distanceKm, float $weightKg, float $volumeM3): array
    {
        $rates = $this->getRates();
        $volumetric = $volumeM3 * self::VOLUMETRIC_FACTOR;
        $chargeable = $this->chargeableWeight($weightKg, $volumeM3);
        $distanceCost = $distanceKm * $rates['rate_km'];
        $weightCost = $chargeable * $rates['rate_kg'];

        return [
            'distance_km'          => $distanceKm,
            'actual_weight_kg'     => $weightKg,
            'volumetric_weight_kg' => round($volumetric, 2),
            'chargeable_weight_kg' => round($chargeable, 2),
            'base_fee'             => $rates['base_fee'],
            'distance_cost'        => round($distanceCost, 2),
            'weight_cost'          => round($weightCost, 2),
            'total'                => round($rates['base_fee'] + $distanceCost + $weightCost, 2),
        ];
    }
}
