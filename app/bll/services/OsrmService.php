<?php
/**
 * BLL - Road distance between two GPS points using the public OSRM API.
 * If OSRM can't be reached (no internet) we use the straight-line distance x 1.3,
 * so creating orders never breaks during a demo.
 */
class OsrmService
{
    public function roadDistanceKm(float $fromLat, float $fromLong, float $toLat, float $toLong): float
    {
        // OSRM expects "longitude,latitude".
        $url = sprintf('%s/route/v1/driving/%F,%F;%F,%F?overview=false', OSRM_URL, $fromLong, $fromLat, $toLong, $toLat);
        $json = $this->httpGet($url);
        if ($json !== null) {
            $data = json_decode($json, true);
            if (($data['code'] ?? '') === 'Ok') {
                return round($data['routes'][0]['distance'] / 1000, 2); // metres -> km
            }
        }
        return round(self::haversineKm($fromLat, $fromLong, $toLat, $toLong) * 1.3, 2);
    }

    /** Straight-line distance on the Earth's surface (Haversine formula). */
    public static function haversineKm(float $lat1, float $long1, float $lat2, float $long2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLong = deg2rad($long2 - $long1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLong / 2) ** 2;
        return 2 * $earthRadius * asin(sqrt($a));
    }

    private function httpGet(string $url): ?string
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_USERAGENT      => 'PandaExpress-EIS-student-project',
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        return ($body !== false && $status === 200) ? $body : null;
    }
}
