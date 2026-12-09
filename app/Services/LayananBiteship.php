<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LayananBiteship
{
    /**
     * Search areas across Indonesia via Biteship API.
     *
     * @param string $query
     * @return array
     */
    public static function searchAreas(string $query): array
    {
        $query = trim($query);
        if (strlen($query) < 2) {
            return [];
        }

        $apiKey = (string) config('services.biteship.api_key', '');
        if ($apiKey === '') {
            return [];
        }

        $cacheKey = 'biteship_areas_' . md5(strtolower($query));

        return Cache::remember($cacheKey, 3600, function () use ($query, $apiKey) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Accept' => 'application/json',
                ])->timeout(5)->get('https://api.biteship.com/v1/locations/areas', [
                    'countries' => 'ID',
                    'input' => $query,
                    'type' => 'single',
                ]);

                if ($response->successful()) {
                    $areas = $response->json('areas') ?? [];
                    if (!empty($areas)) {
                        return array_map(function ($item) {
                            $division2 = $item['administrative_division_level_2_name'] ?? '';
                            $division1 = $item['administrative_division_level_1_name'] ?? '';
                            $city = trim($division2 . ($division1 ? ', ' . $division1 : ''));

                            return [
                                'id' => $item['id'] ?? '',
                                'name' => $item['name'] ?? '',
                                'city' => $city,
                                'postal' => (string) ($item['postal_code'] ?? ''),
                            ];
                        }, $areas);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Biteship API area search failed: ' . $e->getMessage());
            }

            return [];
        });
    }

    /**
     * Get real-time courier shipping rates from Biteship API or local standard tiers.
     *
     * @param string $destinationAreaId
     * @param array $items
     * @param array|null $couriers
     * @return array
     */
    public static function getRates(
        string $destinationAreaId,
        array $items = [],
        ?array $couriers = null,
        ?float $destinationLat = null,
        ?float $destinationLng = null
    ): array
    {
        $apiKey = config('services.biteship.api_key');
        $originAreaId = config('services.biteship.origin_area_id', 'ID_PLW_01');
        $originLat = config('services.biteship.origin_latitude');
        $originLng = config('services.biteship.origin_longitude');

        if ($apiKey && $destinationAreaId) {
            try {
                $courierList = $couriers ?? ['gosend', 'grab', 'maxim', 'jne', 'sicepat', 'jnt'];
                $payload = [
                    'origin_area_id' => $originAreaId,
                    'destination_area_id' => $destinationAreaId,
                    'couriers' => implode(',', $courierList),
                    'items' => !empty($items) ? $items : [
                        [
                            'name' => 'Pesanan Kue & Roti Zyh Corner',
                            'value' => 50000,
                            'weight' => 1000,
                            'quantity' => 1,
                        ]
                    ],
                ];

                if (is_numeric($originLat) && is_numeric($originLng)) {
                    $payload['origin_latitude'] = (float) $originLat;
                    $payload['origin_longitude'] = (float) $originLng;
                }
                if ($destinationLat !== null && $destinationLng !== null) {
                    $payload['destination_latitude'] = $destinationLat;
                    $payload['destination_longitude'] = $destinationLng;
                }

                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->timeout(5)->post('https://api.biteship.com/v1/rates/couriers', $payload);

                if ($response->successful()) {
                    $pricing = $response->json('pricing') ?? [];
                    if (!empty($pricing)) {
                        return [
                            'success' => true,
                            'source' => 'biteship_api',
                            'rates' => $pricing,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Biteship getRates failed: ' . $e->getMessage());
            }
        }

        // Biteship API failed or unavailable (no local fallback)
        return [
            'success' => false,
            'source' => 'biteship_api',
            'rates' => [],
        ];
    }

    /**
     * Retrieve live tracking milestones for a courier waybill.
     *
     * @param string $waybillId
     * @param string|null $courierCode
     * @return array
     */
    public static function getTracking(string $waybillId, ?string $courierCode = null): array
    {
        $apiKey = config('services.biteship.api_key');

        if ($apiKey && $waybillId) {
            try {
                $url = 'https://api.biteship.com/v1/trackings/' . urlencode($waybillId);
                if ($courierCode) {
                    $url .= '/couriers/' . urlencode(strtolower($courierCode));
                }

                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Accept' => 'application/json',
                ])->timeout(5)->get($url);

                if ($response->successful()) {
                    return [
                        'success' => true,
                        'source' => 'biteship_api',
                        'data' => $response->json(),
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Biteship getTracking failed: ' . $e->getMessage());
            }
        }

        return [
            'success' => false,
            'source' => 'fallback',
            'message' => 'Layanan pelacakan real-time eksternal belum aktif. Menggunakan status internal sistem.',
            'waybill_id' => $waybillId,
        ];
    }

    /**
     * Map live rates from Biteship API into Zyh Corner checkout courier options.
     *
     * @param array $ratesResult
     * @param string|null $destinationAreaId
     * @param string|null $destinationAreaName
     * @return array
     */
    public static function formatCheckoutRates(array $ratesResult, ?string $destinationAreaId = null, ?string $destinationAreaName = null): array
    {
        $courierCosts = [
            'Pick Up' => 0,
        ];

        if (!empty($ratesResult['rates']) && ($ratesResult['source'] ?? '') === 'biteship_api') {
            $liveBest = [];
            foreach ($ratesResult['rates'] as $rate) {
                $comp = strtolower($rate['company'] ?? '');
                $courier = strtolower($rate['courier_name'] ?? '');
                $price = (int) ($rate['price'] ?? 0);

                if ($price <= 0) {
                    continue;
                }

                $key = null;
                if (str_contains($comp, 'jnt') || str_contains($courier, 'j&t') || str_contains($courier, 'jnt')) {
                    $key = 'J&T';
                } elseif (str_contains($comp, 'jne') || str_contains($courier, 'jne')) {
                    $key = 'JNE';
                } elseif (str_contains($comp, 'sicepat') || str_contains($courier, 'sicepat')) {
                    $key = 'SiCepat';
                } elseif (str_contains($comp, 'maxim') || str_contains($courier, 'maxim')) {
                    $key = 'Maxim';
                }

                if ($key !== null && (!isset($liveBest[$key]) || $price < $liveBest[$key])) {
                    $liveBest[$key] = $price;
                }
            }

            foreach ($liveBest as $key => $price) {
                $courierCosts[$key] = $price;
            }
        }

        return $courierCosts;
    }
}
