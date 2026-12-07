<?php
namespace App\Services;

use App\Models\BoatProvision;

class OpenFoodFactsService {

    private const USER_AGENT_PREFIX = 'SillageWeb/1.0';

    public static function getUserAgent(?string $domain = null): string {
        if ($domain === null) {
            if (defined('SITE_DOMAIN') && is_string(SITE_DOMAIN) && SITE_DOMAIN !== '') {
                $domain = SITE_DOMAIN;
            } elseif (defined('WEBAUTHN_RP_ID') && is_string(WEBAUTHN_RP_ID) && WEBAUTHN_RP_ID !== '') {
                $domain = WEBAUTHN_RP_ID;
            } else {
                $domain = '';
            }
        }
        $domain = strtolower(trim($domain));
        if (
            $domain !== ''
            && !in_array($domain, ['localhost', '127.0.0.1', '::1'], true)
            && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $domain)
        ) {
            return self::USER_AGENT_PREFIX . ' (+https://' . $domain . ')';
        }
        return self::USER_AGENT_PREFIX;
    }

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
        if (empty($tags)) {
            return 'other';
        }

        // Open Food Facts includes broad umbrella tags like "en:plant-based-foods-and-beverages"
        // on almost every plant-based food (pasta, sauces, bread...). Skip them.
        $ignoredTags = [
            'en:plant-based-foods-and-beverages',
            'fr:aliments-et-boissons-a-base-de-vegetaux',
            'en:beverages-and-beverages-preparations',
        ];

        $rules = [
            'hygiene' => ['hygiene', 'soap', 'soaps', 'shampoo', 'shampoos', 'toothpaste', 'toothpastes', 'detergent', 'detergents', 'cleaning', 'toilet', 'dentifrice', 'dentifrices', 'savon', 'savons', 'shampoing', 'shampoings', 'lessive', 'vaisselle', 'nettoyant', 'sunscreen', 'solaire'],
            'frozen' => ['frozen', 'surgele', 'surgeles', 'congele', 'congeles', 'glace', 'glaces', 'sorbet', 'sorbets'],
            'alcohol' => ['alcoholic', 'alcohol', 'alcool', 'alcools', 'beer', 'beers', 'biere', 'bieres', 'wine', 'wines', 'vin', 'vins', 'champagne', 'cider', 'cidre', 'spirit', 'spirits', 'spiritueux', 'rum', 'rhum', 'whisky', 'whiskey', 'vodka', 'gin', 'liqueur', 'liqueurs'],
            'condiments' => ['condiment', 'condiments', 'sauce', 'sauces', 'pesto', 'ketchup', 'mayonnaise', 'spice', 'spices', 'vinegar', 'vinegars', 'mustard', 'mustards', 'olive', 'huile', 'huiles', 'epice', 'epices', 'vinaigre', 'moutarde'],
            'canned' => ['canned', 'conserve', 'conserves', 'tinned', 'jarred', 'bocal', 'bocaux'],
            'snacks' => ['snack', 'snacks', 'biscuit', 'biscuits', 'cookie', 'cookies', 'chocolate', 'chocolates', 'chips', 'crackers', 'nuts', 'aperitif', 'chocolat', 'chocolats', 'gateau', 'gateaux'],
            'bakery' => ['bread', 'breads', 'pain', 'pains', 'baguette', 'baguettes', 'bakery', 'boulangerie', 'viennoiserie', 'viennoiseries', 'croissant', 'croissants', 'brioche', 'brioches', 'toast', 'toasts', 'rusk', 'rusks', 'biscotte', 'biscottes'],
            'breakfast' => ['breakfast', 'cereal', 'cereals', 'coffee', 'coffees', 'tea', 'teas', 'jam', 'jams', 'honey', 'honeys', 'cafe', 'the', 'thes', 'confiture', 'confitures', 'miel'],
            'dry' => ['pasta', 'pastas', 'rice', 'rices', 'noodle', 'noodles', 'flour', 'flours', 'lentil', 'lentils', 'couscous', 'semolina', 'pates', 'riz', 'farine', 'farines'],
            'drinks' => ['beverage', 'beverages', 'water', 'waters', 'juice', 'juices', 'soda', 'sodas', 'boisson', 'boissons', 'eau', 'eaux', 'milk', 'milks', 'lait', 'laits'],
            'fresh' => ['fresh', 'dairy', 'dairies', 'cheese', 'cheeses', 'yogurt', 'yogurts', 'meat', 'meats', 'fish', 'fishes', 'fruit', 'fruits', 'vegetable', 'vegetables', 'fromage', 'fromages', 'yaourt', 'yaourts', 'viande', 'viandes', 'frais'],
        ];

        // Evaluate from most specific tag to broadest parent tag
        foreach (array_reverse($tags) as $rawTag) {
            $tag = strtolower(trim((string)$rawTag));
            if ($tag === '' || in_array($tag, $ignoredTags, true)) {
                continue;
            }
            // Strip language prefix (e.g. "en:" / "fr:") and split into whole tokens
            $slug = preg_replace('/^[a-z]{2}:/', '', $tag) ?? $tag;
            $tokens = preg_split('/[\-_\/\s]+/', $slug, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (empty($tokens)) {
                continue;
            }

            foreach ($rules as $cat => $keywords) {
                if (!empty(array_intersect($tokens, $keywords))) {
                    return $cat;
                }
            }
        }

        return 'other';
    }

    private static function httpGet(string $url): ?string {
        $userAgent = self::getUserAgent();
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
                CURLOPT_USERAGENT => $userAgent,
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
                'header' => 'User-Agent: ' . $userAgent . "\r\n",
            ],
        ]);
        $resp = @file_get_contents($url, false, $context);
        return is_string($resp) ? $resp : null;
    }
}
