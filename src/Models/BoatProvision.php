<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class BoatProvision {
    public const CATEGORIES = [
        'canned',
        'dry',
        'fresh',
        'frozen',
        'bakery',
        'breakfast',
        'snacks',
        'condiments',
        'drinks',
        'alcohol',
        'hygiene',
        'other',
    ];

    public const SOON_DAYS_THRESHOLD = 30;

    public int $id;
    public int $boat_id;
    public string $name;
    public ?string $brand = null;
    public ?string $barcode = null;
    public string $category = 'other';
    public int $quantity = 1;
    public ?string $unit = null;
    public int|bool $is_opened = 0;
    public ?string $added_date = null;
    public ?string $expiry_date = null;
    public ?string $notes = null;
    public string $created_at;
    public string $updated_at;

    public function isOpened(): bool {
        return (bool)$this->is_opened;
    }

    public function getAddedDate(): string {
        if (!empty($this->added_date)) {
            return $this->added_date;
        }
        if (!empty($this->created_at)) {
            return substr($this->created_at, 0, 10);
        }
        return date('Y-m-d');
    }

    public static function categoryIcon(string $category): string {
        return match ($category) {
            'canned' => '🥫',
            'dry' => '🍝',
            'fresh' => '🥗',
            'frozen' => '❄️',
            'bakery' => '🥖',
            'breakfast' => '☕',
            'snacks' => '🥨',
            'condiments' => '🧂',
            'drinks' => '💧',
            'alcohol' => '🍷',
            'hygiene' => '🧴',
            default => '📦',
        };
    }

    public function getCategoryIcon(): string {
        return self::categoryIcon($this->category);
    }

    /**
     * Returns 'expired', 'soon' (within SOON_DAYS_THRESHOLD days), or null.
     */
    public function getExpiryAlert(?string $today = null): ?string {
        if (empty($this->expiry_date)) {
            return null;
        }
        try {
            $ref = new \DateTimeImmutable($today ?? date('Y-m-d'));
            $target = new \DateTimeImmutable($this->expiry_date);
        } catch (\Throwable) {
            return null;
        }

        $diffDays = (int)$ref->diff($target)->format('%r%a');
        if ($diffDays < 0) {
            return 'expired';
        }
        if ($diffDays <= self::SOON_DAYS_THRESHOLD) {
            return 'soon';
        }
        return null;
    }

    public function hasAlert(?string $today = null): bool {
        return $this->getExpiryAlert($today) !== null;
    }

    public static function sanitizeBarcode(mixed $value): ?string {
        if ($value === null) {
            return null;
        }
        $str = preg_replace('/\s+/', '', trim((string)$value));
        if ($str === '' || $str === null) {
            return null;
        }
        $clean = preg_replace('/[^0-9A-Za-z\-]/', '', $str);
        if ($clean === '' || $clean === null) {
            return null;
        }
        return substr($clean, 0, 64);
    }

    private static function normalizeData(array $data, ?string $defaultAddedDate = null): ?array {
        $name = Boat::sanitizeString($data['name'] ?? null);
        if ($name === null) {
            return null;
        }

        $category = Boat::sanitizeString($data['category'] ?? null);
        if ($category === null || !in_array($category, self::CATEGORIES, true)) {
            $category = 'other';
        }

        $quantity = Boat::sanitizeInt($data['quantity'] ?? 1, 1, 9999) ?? 1;
        $isOpened = !empty($data['is_opened']) ? 1 : 0;
        $addedDate = Boat::sanitizeDate($data['added_date'] ?? null) ?? ($defaultAddedDate ?? date('Y-m-d'));

        return [
            'name' => $name,
            'brand' => Boat::sanitizeString($data['brand'] ?? null),
            'barcode' => self::sanitizeBarcode($data['barcode'] ?? null),
            'category' => $category,
            'quantity' => $quantity,
            'unit' => Boat::sanitizeString($data['unit'] ?? null),
            'is_opened' => $isOpened,
            'added_date' => $addedDate,
            'expiry_date' => Boat::sanitizeDate($data['expiry_date'] ?? null),
            'notes' => Boat::sanitizeString($data['notes'] ?? null),
        ];
    }

    /**
     * @return BoatProvision[]
     */
    public static function findAllByBoat(int $boatId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT *
            FROM boat_provisions
            WHERE boat_id = :boat_id
            ORDER BY
                is_opened DESC,
                CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC,
                expiry_date ASC,
                COALESCE(added_date, substr(created_at, 1, 10)) ASC,
                category ASC,
                name ASC,
                id ASC
        ');
        $stmt->execute(['boat_id' => $boatId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function findById(int $id): ?BoatProvision {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM boat_provisions WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $item = $stmt->fetch();
        return $item ?: null;
    }

    /**
     * Returns matching lots ordered for FIFO consumption:
     * opened first, then earliest expiry date, then oldest added date.
     *
     * @return BoatProvision[]
     */
    public static function findByBoatAndBarcode(int $boatId, string $barcode): array {
        $clean = self::sanitizeBarcode($barcode);
        if ($clean === null) {
            return [];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT *
            FROM boat_provisions
            WHERE boat_id = :boat_id AND barcode = :barcode
            ORDER BY
                is_opened DESC,
                CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC,
                expiry_date ASC,
                COALESCE(added_date, substr(created_at, 1, 10)) ASC,
                id ASC
        ');
        $stmt->execute([
            'boat_id' => $boatId,
            'barcode' => $clean,
        ]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function create(int $boatId, array $data): ?BoatProvision {
        $normalized = self::normalizeData($data);
        if ($normalized === null) {
            return null;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            INSERT INTO boat_provisions (
                boat_id, name, brand, barcode, category,
                quantity, unit, is_opened, added_date, expiry_date, notes
            ) VALUES (
                :boat_id, :name, :brand, :barcode, :category,
                :quantity, :unit, :is_opened, :added_date, :expiry_date, :notes
            )
        ');
        $stmt->execute(array_merge(['boat_id' => $boatId], $normalized));

        return self::findById((int)$pdo->lastInsertId());
    }

    /**
     * Creates N individual unit rows (each with quantity = 1) so every unit can have
     * its own added_date, optional expiry_date, and opened status.
     *
     * @return BoatProvision[]
     */
    public static function createUnits(int $boatId, array $data): array {
        $rawQty = is_numeric($data['quantity'] ?? null) ? (int)$data['quantity'] : 1;
        $count = max(1, min(200, $rawQty));
        $unitData = array_merge($data, ['quantity' => 1]);
        $pdo = Database::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }
        $created = [];
        try {
            for ($i = 0; $i < $count; $i++) {
                $item = self::create($boatId, $unitData);
                if ($item === null) {
                    if ($started && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [];
                }
                $created[] = $item;
            }
            if ($started) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return $created;
    }

    public function setExpiryDate(?string $date): void {
        $clean = Boat::sanitizeDate($date);
        $this->expiry_date = $clean;

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            UPDATE boat_provisions
            SET expiry_date = :expiry_date, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $stmt->execute([
            'expiry_date' => $clean,
            'id' => $this->id,
        ]);
    }

    public function updateFromArray(array $data): bool {
        $normalized = self::normalizeData($data, $this->getAddedDate());
        if ($normalized === null) {
            return false;
        }

        foreach ($normalized as $field => $value) {
            $this->$field = $value;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            UPDATE boat_provisions SET
                name = :name,
                brand = :brand,
                barcode = :barcode,
                category = :category,
                quantity = :quantity,
                unit = :unit,
                is_opened = :is_opened,
                added_date = :added_date,
                expiry_date = :expiry_date,
                notes = :notes,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $stmt->execute(array_merge($normalized, ['id' => $this->id]));
        return true;
    }

    /**
     * Adjusts quantity by $delta. Deletes the item automatically if quantity reaches <= 0.
     *
     * @return array{deleted: bool, provision: ?BoatProvision, snapshot: array}
     */
    public function adjustQuantity(int $delta): array {
        $snapshot = $this->toArray();
        $pdo = Database::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }

        try {
            $upd = $pdo->prepare('
                UPDATE boat_provisions
                SET quantity = MIN(9999, quantity + :delta), updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND (quantity + :delta_chk) > 0
            ');
            $upd->execute([
                'delta' => $delta,
                'delta_chk' => $delta,
                'id' => $this->id,
            ]);

            if ($upd->rowCount() === 0) {
                $del = $pdo->prepare('DELETE FROM boat_provisions WHERE id = :id');
                $del->execute(['id' => $this->id]);
                if ($started) {
                    $pdo->commit();
                }
                return [
                    'deleted' => true,
                    'provision' => null,
                    'snapshot' => $snapshot,
                ];
            }

            $qStmt = $pdo->prepare('SELECT quantity FROM boat_provisions WHERE id = :id');
            $qStmt->execute(['id' => $this->id]);
            $this->quantity = (int)$qStmt->fetchColumn();

            if ($started) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'deleted' => false,
            'provision' => $this,
            'snapshot' => $snapshot,
        ];
    }

    /**
     * Toggles opened state. If this lot is unopened and has quantity > 1,
     * splits 1 opened unit out into its own lot while keeping the rest unopened.
     *
     * @return array{split: bool, opened: BoatProvision, remaining: ?BoatProvision}
     */
    public function toggleOpened(): array {
        $pdo = Database::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }

        try {
            $curStmt = $pdo->prepare('SELECT quantity, is_opened FROM boat_provisions WHERE id = :id');
            $curStmt->execute(['id' => $this->id]);
            $row = $curStmt->fetch();
            if ($row) {
                $this->quantity = (int)$row['quantity'];
                $this->is_opened = (int)$row['is_opened'];
            }

            if ($this->isOpened()) {
                $this->is_opened = 0;
                $stmt = $pdo->prepare('UPDATE boat_provisions SET is_opened = 0, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
                $stmt->execute(['id' => $this->id]);
                if ($started) {
                    $pdo->commit();
                }
                return ['split' => false, 'opened' => $this, 'remaining' => null];
            }

            // Atomically decrement if quantity > 1 and unopened
            $dec = $pdo->prepare('
                UPDATE boat_provisions
                SET quantity = quantity - 1, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND is_opened = 0 AND quantity > 1
            ');
            $dec->execute(['id' => $this->id]);

            if ($dec->rowCount() === 0) {
                $this->is_opened = 1;
                $stmt = $pdo->prepare('UPDATE boat_provisions SET is_opened = 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
                $stmt->execute(['id' => $this->id]);
                if ($started) {
                    $pdo->commit();
                }
                return ['split' => false, 'opened' => $this, 'remaining' => null];
            }

            $this->quantity = max(1, $this->quantity - 1);
            $openedLot = self::create($this->boat_id, [
                'name' => $this->name,
                'brand' => $this->brand,
                'barcode' => $this->barcode,
                'category' => $this->category,
                'quantity' => 1,
                'unit' => $this->unit,
                'is_opened' => 1,
                'added_date' => $this->getAddedDate(),
                'expiry_date' => $this->expiry_date,
                'notes' => $this->notes,
            ]);

            if ($started) {
                $pdo->commit();
            }
            return ['split' => true, 'opened' => $openedLot, 'remaining' => $this];
        } catch (\Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function delete(): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM boat_provisions WHERE id = :id');
        $stmt->execute(['id' => $this->id]);
    }

    private static function utf8Lower(string $value): string {
        $trimmed = trim($value);
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($trimmed, 'UTF-8');
        }
        $lower = strtolower($trimmed);
        return strtr($lower, [
            'À' => 'à', 'Á' => 'á', 'Â' => 'â', 'Ã' => 'ã', 'Ä' => 'ä', 'Å' => 'å',
            'Æ' => 'æ', 'Ç' => 'ç', 'È' => 'è', 'É' => 'é', 'Ê' => 'ê', 'Ë' => 'ë',
            'Ì' => 'ì', 'Í' => 'í', 'Î' => 'î', 'Ï' => 'ï', 'Ñ' => 'ñ',
            'Ò' => 'ò', 'Ó' => 'ó', 'Ô' => 'ô', 'Õ' => 'õ', 'Ö' => 'ö', 'Œ' => 'œ',
            'Ù' => 'ù', 'Ú' => 'ú', 'Û' => 'û', 'Ü' => 'ü', 'Ý' => 'ý', 'Ÿ' => 'ÿ',
        ]);
    }

    public function getGroupKey(): string {
        if (!empty($this->barcode)) {
            return 'bc:' . $this->barcode;
        }
        return 'nm:' . self::utf8Lower($this->name)
            . '|' . self::utf8Lower((string)($this->brand ?? ''))
            . '|' . self::utf8Lower((string)($this->unit ?? ''));
    }

    /**
     * Groups individual lots by product (barcode or normalized name/brand/unit).
     *
     * @param BoatProvision[] $items
     * @return array<int, array{key: string, primary: BoatProvision, lots: BoatProvision[], total_quantity: int, has_opened: bool}>
     */
    public static function groupByProduct(array $items): array {
        $groups = [];
        foreach ($items as $item) {
            $key = $item->getGroupKey();
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'primary' => $item,
                    'lots' => [],
                    'total_quantity' => 0,
                    'opened_count' => 0,
                    'has_opened' => false,
                    'earliest_expiry' => null,
                    'worst_expiry_alert' => null,
                ];
            }
            $groups[$key]['lots'][] = $item;
            $qty = max(1, $item->quantity);
            $groups[$key]['total_quantity'] += $qty;
            if ($item->isOpened()) {
                $groups[$key]['has_opened'] = true;
                $groups[$key]['opened_count'] += $qty;
            }
            if (!empty($item->expiry_date)) {
                if ($groups[$key]['earliest_expiry'] === null || $item->expiry_date < $groups[$key]['earliest_expiry']) {
                    $groups[$key]['earliest_expiry'] = $item->expiry_date;
                }
            }
            $alert = $item->getExpiryAlert();
            if ($alert === 'expired' || ($alert === 'soon' && $groups[$key]['worst_expiry_alert'] !== 'expired')) {
                $groups[$key]['worst_expiry_alert'] = $alert;
            }
        }
        return array_values($groups);
    }

    public function toArray(?string $today = null): array {
        return [
            'id' => $this->id,
            'boat_id' => $this->boat_id,
            'group_key' => $this->getGroupKey(),
            'name' => $this->name,
            'brand' => $this->brand,
            'barcode' => $this->barcode,
            'category' => $this->category,
            'category_icon' => $this->getCategoryIcon(),
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'is_opened' => $this->isOpened(),
            'added_date' => $this->getAddedDate(),
            'expiry_date' => $this->expiry_date,
            'expiry_alert' => $this->getExpiryAlert($today),
            'notes' => $this->notes,
        ];
    }

    /**
     * @param BoatProvision[] $items
     * @return array{total_items: int, total_units: int, alerts_count: int}
     */
    public static function summarize(array $items, ?string $today = null): array {
        $totalUnits = 0;
        $alerts = 0;

        foreach ($items as $item) {
            $totalUnits += max(1, $item->quantity);
            if ($item->hasAlert($today)) {
                $alerts++;
            }
        }

        return [
            'total_items' => count($items),
            'total_units' => $totalUnits,
            'alerts_count' => $alerts,
        ];
    }

    /**
     * Lightweight SQL summary for tab badges and overview alerts without loading all rows.
     *
     * @return array{total_items: int, total_units: int, alerts_count: int}
     */
    public static function getSummaryForBoat(int $boatId, ?string $today = null): array {
        $ref = new \DateTimeImmutable($today ?? date('Y-m-d'));
        $soonCutoff = $ref->modify('+' . self::SOON_DAYS_THRESHOLD . ' days')->format('Y-m-d');

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT
                COUNT(*) AS total_items,
                COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity ELSE 1 END), 0) AS total_units,
                COALESCE(SUM(CASE
                    WHEN expiry_date IS NOT NULL AND expiry_date != \'\' AND expiry_date <= :cutoff
                    THEN 1 ELSE 0 END), 0) AS alerts_count
            FROM boat_provisions
            WHERE boat_id = :boat_id
        ');
        $stmt->execute([
            'boat_id' => $boatId,
            'cutoff' => $soonCutoff,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_items' => (int)($row['total_items'] ?? 0),
            'total_units' => (int)($row['total_units'] ?? 0),
            'alerts_count' => (int)($row['alerts_count'] ?? 0),
        ];
    }
}
