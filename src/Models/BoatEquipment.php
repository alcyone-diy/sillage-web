<?php
namespace App\Models;

use App\Core\Auth;
use App\Utils\Database;
use PDO;

class BoatEquipment {
    public const CATEGORIES = [
        'safety',
        'sails_rigging',
        'electronics',
        'engine',
        'electrical',
        'anchoring',
        'comfort',
        'other',
    ];

    public const STATUSES = [
        'good',
        'watch',
        'replace',
    ];

    public const SOON_DAYS_THRESHOLD = 60;

    public int $id;
    public int $boat_id;
    public string $name;
    public string $category = 'other';
    public int $quantity = 1;
    public string $status = 'good';
    public ?string $brand = null;
    public ?string $model = null;
    public ?string $serial_number = null;
    public ?string $purchase_date = null;
    public ?float $purchase_price = null;
    public ?string $warranty_end_date = null;
    public ?string $expiry_date = null;
    public ?string $next_service_date = null;
    public ?string $manual_url = null;
    public ?string $notes = null;
    public string $created_at;
    public string $updated_at;

    public function getCategoryIcon(): string {
        return match ($this->category) {
            'safety' => '🦺',
            'sails_rigging' => '⛵',
            'electronics' => '🧭',
            'engine' => '⚙️',
            'electrical' => '🔋',
            'anchoring' => '⚓',
            'comfort' => '🛋️',
            default => '📦',
        };
    }

    /**
     * Returns 'expired', 'soon' (within SOON_DAYS_THRESHOLD days), or null.
     */
    public function getExpiryAlert(?string $today = null): ?string {
        return self::evaluateDateAlert($this->expiry_date, 'expired', $today);
    }

    /**
     * Returns 'overdue', 'soon' (within SOON_DAYS_THRESHOLD days), or null.
     */
    public function getServiceAlert(?string $today = null): ?string {
        return self::evaluateDateAlert($this->next_service_date, 'overdue', $today);
    }

    public function isUnderWarranty(?string $today = null): bool {
        if (empty($this->warranty_end_date)) {
            return false;
        }
        $refDate = $today ?? date('Y-m-d');
        return $this->warranty_end_date >= $refDate;
    }

    public function hasAlert(?string $today = null): bool {
        return $this->status === 'replace'
            || $this->getExpiryAlert($today) !== null
            || $this->getServiceAlert($today) !== null;
    }

    private static function evaluateDateAlert(?string $date, string $pastLabel, ?string $today = null): ?string {
        if (empty($date)) {
            return null;
        }
        try {
            $ref = new \DateTimeImmutable($today ?? date('Y-m-d'));
            $target = new \DateTimeImmutable($date);
        } catch (\Throwable) {
            return null;
        }

        $diffDays = (int)$ref->diff($target)->format('%r%a');
        if ($diffDays < 0) {
            return $pastLabel;
        }
        if ($diffDays <= self::SOON_DAYS_THRESHOLD) {
            return 'soon';
        }
        return null;
    }

    public static function sanitizeDate(mixed $value): ?string {
        return Boat::sanitizeDate($value);
    }

    private static function normalizeData(array $data): ?array {
        $name = Boat::sanitizeString($data['name'] ?? null);
        if ($name === null) {
            return null;
        }

        $category = Boat::sanitizeString($data['category'] ?? null);
        if ($category === null || !in_array($category, self::CATEGORIES, true)) {
            $category = 'other';
        }

        $status = Boat::sanitizeString($data['status'] ?? null);
        if ($status === null || !in_array($status, self::STATUSES, true)) {
            $status = 'good';
        }

        $quantity = Boat::sanitizeInt($data['quantity'] ?? 1, 1, 9999) ?? 1;

        return [
            'name' => $name,
            'category' => $category,
            'quantity' => $quantity,
            'status' => $status,
            'brand' => Boat::sanitizeString($data['brand'] ?? null),
            'model' => Boat::sanitizeString($data['model'] ?? null),
            'serial_number' => Boat::sanitizeString($data['serial_number'] ?? null),
            'purchase_date' => self::sanitizeDate($data['purchase_date'] ?? null),
            'purchase_price' => Boat::sanitizeFloat($data['purchase_price'] ?? null),
            'warranty_end_date' => self::sanitizeDate($data['warranty_end_date'] ?? null),
            'expiry_date' => self::sanitizeDate($data['expiry_date'] ?? null),
            'next_service_date' => self::sanitizeDate($data['next_service_date'] ?? null),
            'manual_url' => Auth::sanitizeExternalUrl(is_string($data['manual_url'] ?? null) ? $data['manual_url'] : null),
            'notes' => Boat::sanitizeString($data['notes'] ?? null),
        ];
    }

    /**
     * @return BoatEquipment[]
     */
    public static function findAllByBoat(int $boatId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT *
            FROM boat_equipment
            WHERE boat_id = :boat_id
            ORDER BY category ASC, name ASC
        ');
        $stmt->execute(['boat_id' => $boatId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function findById(int $id): ?BoatEquipment {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM boat_equipment WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $item = $stmt->fetch();
        return $item ?: null;
    }

    public static function create(int $boatId, array $data): ?BoatEquipment {
        $normalized = self::normalizeData($data);
        if ($normalized === null) {
            return null;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            INSERT INTO boat_equipment (
                boat_id, name, category, quantity, status,
                brand, model, serial_number,
                purchase_date, purchase_price, warranty_end_date,
                expiry_date, next_service_date, manual_url, notes
            ) VALUES (
                :boat_id, :name, :category, :quantity, :status,
                :brand, :model, :serial_number,
                :purchase_date, :purchase_price, :warranty_end_date,
                :expiry_date, :next_service_date, :manual_url, :notes
            )
        ');
        $stmt->execute(array_merge(['boat_id' => $boatId], $normalized));

        return self::findById((int)$pdo->lastInsertId());
    }

    public function updateFromArray(array $data): bool {
        $normalized = self::normalizeData($data);
        if ($normalized === null) {
            return false;
        }

        foreach ($normalized as $field => $value) {
            $this->$field = $value;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            UPDATE boat_equipment SET
                name = :name,
                category = :category,
                quantity = :quantity,
                status = :status,
                brand = :brand,
                model = :model,
                serial_number = :serial_number,
                purchase_date = :purchase_date,
                purchase_price = :purchase_price,
                warranty_end_date = :warranty_end_date,
                expiry_date = :expiry_date,
                next_service_date = :next_service_date,
                manual_url = :manual_url,
                notes = :notes,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $stmt->execute(array_merge($normalized, ['id' => $this->id]));
        return true;
    }

    public function delete(): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM boat_equipment WHERE id = :id');
        $stmt->execute(['id' => $this->id]);
    }

    /**
     * Computes summary stats for a pre-fetched list of equipment items.
     *
     * @param BoatEquipment[] $items
     * @return array{total_items: int, alerts_count: int, total_value: float}
     */
    public static function summarize(array $items, ?string $today = null): array {
        $alerts = 0;
        $totalValue = 0.0;

        foreach ($items as $item) {
            if ($item->hasAlert($today)) {
                $alerts++;
            }
            if ($item->purchase_price !== null) {
                $totalValue += $item->purchase_price * max(1, $item->quantity);
            }
        }

        return [
            'total_items' => count($items),
            'alerts_count' => $alerts,
            'total_value' => round($totalValue, 2),
        ];
    }

    /**
     * Lightweight SQL summary for tab badges and overview alerts without loading all rows.
     *
     * @return array{total_items: int, alerts_count: int, total_value: float}
     */
    public static function getSummaryForBoat(int $boatId, ?string $today = null): array {
        $ref = new \DateTimeImmutable($today ?? date('Y-m-d'));
        $soonCutoff = $ref->modify('+' . self::SOON_DAYS_THRESHOLD . ' days')->format('Y-m-d');

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT
                COUNT(*) AS total_items,
                COALESCE(SUM(CASE
                    WHEN status = \'replace\'
                      OR (expiry_date IS NOT NULL AND expiry_date != \'\' AND expiry_date <= :cutoff1)
                      OR (next_service_date IS NOT NULL AND next_service_date != \'\' AND next_service_date <= :cutoff2)
                    THEN 1 ELSE 0 END), 0) AS alerts_count,
                COALESCE(SUM(CASE
                    WHEN purchase_price IS NOT NULL
                    THEN purchase_price * CASE WHEN quantity > 0 THEN quantity ELSE 1 END
                    ELSE 0 END), 0) AS total_value
            FROM boat_equipment
            WHERE boat_id = :boat_id
        ');
        $stmt->execute([
            'boat_id' => $boatId,
            'cutoff1' => $soonCutoff,
            'cutoff2' => $soonCutoff,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_items' => (int)($row['total_items'] ?? 0),
            'alerts_count' => (int)($row['alerts_count'] ?? 0),
            'total_value' => round((float)($row['total_value'] ?? 0), 2),
        ];
    }
}
