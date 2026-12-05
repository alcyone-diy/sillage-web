<?php
namespace App\Services;

use App\Models\BoatProvision;

class OpenFoodFactsService {

    private const USER_AGENT = 'SillageWeb/1.0 (+https://alcyone-sillage.com)';

    private const ENDPOINTS = [
        [
            'source' => 'openfoodfacts',
            'base' => 'https://world.openfoodfacts.org/api/v2/product/',
            'default_category' => null,
        ],
        [
            'source' => 'openbeautyfacts',
            'base' => 'https://world.openbeautyfacts.org/api/v2/product/',
            'default_category' => 'hygiene',
        ],
        [
            'source' => 'openproductsfacts',
            'base' => 'https://world.openproductsfacts.org/api/v2/product/',
            'default_category' => null,
        ],
    ];

    /**
     * Queries Open Food Facts, then falls back to Open Beauty Facts and Open Products Facts.
     * Never throws; returns found=false on failure.
     *
     * @return array{found: bool, name: ?string, brand: ?string, unit: ?string, category: string, source: ?string}
     */
    public static function lookup(string $barcode, ?string $lang = null): array {
        $empty = [
            'found' => false,
            'name' => null,
            'brand' => null,
            'unit' => null,
            'category' => 'other',
            'source' => null,
        ];

        $clean = BoatProvision::sanitizeBarcode($barcode);
        if ($clean === null) {
            return $empty;
        }

        $lang = $lang ?? ($_SESSION['lang'] ?? 'fr');
        $fields = 'product_name,product_name_fr,product_name_en,brands,quantity,categories_tags';

        foreach (self::ENDPOINTS as $endpoint) {
            $url = $endpoint['base'] . rawurlencode($clean) . '.json?fields=' . $fields;
            $body = self::httpGet($url);
            if ($body === null) {
                continue;
            }

            $decoded = json_decode($body, true);
            if (!is_array($decoded) || (int)($decoded['status'] ?? 0) !== 1 || empty($decoded['product']) || !is_array($decoded['product'])) {
                continue;
            }

            $p = $decoded['product'];
            $name = null;
            if ($lang === 'fr' && !empty($p['product_name_fr'])) {
                $name = trim((string)$p['product_name_fr']);
            } elseif ($lang === 'en' && !empty($p['product_name_en'])) {
                $name = trim((string)$p['product_name_en']);
            }
            if ($name === null || $name === '') {
                $name = trim((string)($p['product_name'] ?? $p['product_name_fr'] ?? $p['product_name_en'] ?? ''));
            }
            if ($name === '') {
                continue;
            }

            $brand = isset($p['brands']) ? trim((string)$p['brands']) : null;
            if ($brand === '') {
                $brand = null;
            }

            $unit = isset($p['quantity']) ? trim((string)$p['quantity']) : null;
            if ($unit === '') {
                $unit = null;
            }

            $tags = is_array($p['categories_tags'] ?? null) ? $p['categories_tags'] : [];
            $category = $endpoint['default_category'] ?? self::guessCategoryFromTags($tags);

            return [
                'found' => true,
                'name' => $name,
                'brand' => $brand,
                'unit' => $unit,
                'category' => $category,
                'source' => $endpoint['source'],
            ];
        }

        return $empty;
    }

    public static function guessCategoryFromTags(array $tags): string {
        $joined = strtolower(implode(' ', array_map('strval', $tags)));
        if ($joined === '') {
            return 'other';
        }

        $rules = [
            'hygiene' => ['hygiene', 'soap', 'shampoo', 'toothpaste', 'detergent', 'cleaning', 'toilet', 'dentifrice', 'savon', 'shampoing', 'lessive', 'vaisselle', 'nettoyant', 'sunscreen', 'solaire'],
            'drinks' => ['beverage', 'water', 'juice', 'soda', 'beer', 'wine', 'boisson', 'eau', 'milk', 'lait'],
            'canned' => ['canned', 'conserve', 'tinned', 'jarred', 'bocal'],
            'breakfast' => ['breakfast', 'cereal', 'coffee', 'tea', 'jam', 'honey', 'café', 'thé', 'confiture', 'miel', 'petit-dejeuner'],
            'snacks' => ['snack', 'biscuit', 'cookie', 'chocolate', 'chips', 'crackers', 'nuts', 'aperitif', 'chocolat'],
            'condiments' => ['condiment', 'sauce', 'spice', 'oil', 'vinegar', 'salt', 'mustard', 'huile', 'épice', 'epice', 'vinaigre', 'moutarde'],
            'dry' => ['pasta', 'rice', 'noodle', 'flour', 'lentil', 'couscous', 'pates', 'riz', 'farine', 'legume-sec', 'bread', 'pain'],
            'fresh' => ['fresh', 'dairy', 'cheese', 'yogurt', 'meat', 'fish', 'fruit', 'vegetable', 'fromage', 'yaourt', 'viande', 'frais'],
        ];

        foreach ($rules as $cat => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($joined, $kw)) {
                    return $cat;
                }
            }
        }

        return 'other';
    }

    private static function httpGet(string $url): ?string {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => self::USER_AGENT,
            ]);
            $resp = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return (is_string($resp) && $httpCode === 200) ? $resp : null;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 3,
                'header' => 'User-Agent: ' . self::USER_AGENT . "\r\n",
            ],
        ]);
        $resp = @file_get_contents($url, false, $context);
        return is_string($resp) ? $resp : null;
    }
}
