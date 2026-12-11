<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

/**
 * Pending invitation to join a boat (as co-owner) or a trip (as crew).
 *
 * An invitation grants nothing: the invitee only becomes a member when accepting it, which
 * inserts the boat_coowners / trip_crew row exactly as a direct addition used to. Until then
 * the boat or trip stays out of the invitee's lists, stats and access checks, and their name
 * is not shown on the trip.
 */
class Invitation {
    public const RESULT_CREATED = 'created';
    public const RESULT_ALREADY_MEMBER = 'already_member';
    public const RESULT_ALREADY_INVITED = 'already_invited';
    public const RESULT_FORBIDDEN = 'forbidden';

    /** Unanswered invitations stop counting after this many days and are purged on the next invite. */
    public const EXPIRY_DAYS = 30;

    /**
     * SQL condition keeping only unexpired invitations. created_at is CURRENT_TIMESTAMP (UTC),
     * compared with SQLite's own UTC clock. Reads filter instead of deleting, so that showing the
     * menu counter on every page never needs a write.
     */
    private const NOT_EXPIRED_SQL = "created_at > datetime('now', '-" . self::EXPIRY_DAYS . " days')";

    public int $id;
    public ?int $boat_id = null;
    public ?int $trip_id = null;
    public int $invitee_user_id;
    public ?int $inviter_user_id = null;
    public ?string $role = null;
    public string $created_at;

    // Filled by the list queries (joined data for display)
    public ?string $boat_name = null;
    public ?string $trip_title = null;
    public ?string $trip_start_date = null;
    public ?string $trip_end_date = null;
    public ?string $inviter_username = null;
    public ?string $invitee_username = null;

    public function isForBoat(): bool {
        return $this->boat_id !== null;
    }

    public static function findById(int $id): ?Invitation {
        $stmt = Database::getConnection()->prepare('SELECT * FROM invitations WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $invitation = $stmt->fetch();
        return $invitation ?: null;
    }

    /**
     * Invites a user to become co-owner of a boat. Only a current member may invite.
     *
     * @return string one of the RESULT_* constants
     */
    public static function inviteToBoat(Boat $boat, int $inviteeUserId, int $inviterUserId): string {
        if (!$boat->hasAccess($inviterUserId)) {
            return self::RESULT_FORBIDDEN;
        }
        if ($boat->hasAccess($inviteeUserId)) {
            return self::RESULT_ALREADY_MEMBER;
        }
        return self::insert(['boat_id' => $boat->id, 'trip_id' => null], $inviteeUserId, $inviterUserId, null);
    }

    /**
     * Invites a user to join a trip's crew with the given role. Only a current member may invite.
     *
     * @return string one of the RESULT_* constants
     */
    public static function inviteToTrip(Trip $trip, int $inviteeUserId, int $inviterUserId, string $role = 'crew'): string {
        if (!$trip->hasAccess($inviterUserId)) {
            return self::RESULT_FORBIDDEN;
        }
        if ($trip->hasAccess($inviteeUserId)) {
            return self::RESULT_ALREADY_MEMBER;
        }
        return self::insert(['boat_id' => null, 'trip_id' => $trip->id], $inviteeUserId, $inviterUserId, TripCrew::sanitizeRole($role));
    }

    /**
     * @param array{boat_id: ?int, trip_id: ?int} $target
     */
    private static function insert(array $target, int $inviteeUserId, int $inviterUserId, ?string $role): string {
        // Expired rows would otherwise keep tripping the UNIQUE (target, invitee) constraint
        // and block a fresh invitation for the same person
        self::purgeExpired();
        $stmt = Database::getConnection()->prepare('
            INSERT INTO invitations (boat_id, trip_id, invitee_user_id, inviter_user_id, role)
            VALUES (:boat_id, :trip_id, :invitee, :inviter, :role)
        ');
        try {
            $stmt->execute($target + ['invitee' => $inviteeUserId, 'inviter' => $inviterUserId, 'role' => $role]);
        } catch (\PDOException $e) {
            // The UNIQUE (target, invitee) constraint is the source of truth for duplicates,
            // so two concurrent invitations cannot both be created
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                return self::RESULT_ALREADY_INVITED;
            }
            throw $e;
        }
        return self::RESULT_CREATED;
    }

    /**
     * Pending invitations received by a user, newest first, with what they are for and who sent them.
     *
     * @return Invitation[]
     */
    public static function findPendingForUser(int $userId): array {
        $stmt = Database::getConnection()->prepare('
            SELECT i.*,
                   b.name AS boat_name,
                   t.title AS trip_title, t.start_date AS trip_start_date, t.end_date AS trip_end_date,
                   inviter.username AS inviter_username
            FROM invitations i
            LEFT JOIN boats b ON b.id = i.boat_id
            LEFT JOIN trips t ON t.id = i.trip_id
            LEFT JOIN users inviter ON inviter.id = i.inviter_user_id
            WHERE i.invitee_user_id = :user_id
              AND i.' . self::NOT_EXPIRED_SQL . '
            ORDER BY i.created_at DESC, i.id DESC
        ');
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    /**
     * Pending invitations sent for a boat (shown to its members as "pending").
     *
     * @return Invitation[]
     */
    public static function findPendingForBoat(int $boatId): array {
        return self::findPendingForTarget('boat_id', $boatId);
    }

    /**
     * Pending invitations sent for a trip (shown to its crew as "pending").
     *
     * @return Invitation[]
     */
    public static function findPendingForTrip(int $tripId): array {
        return self::findPendingForTarget('trip_id', $tripId);
    }

    /**
     * @param 'boat_id'|'trip_id' $column whitelisted by the two public callers above
     * @return Invitation[]
     */
    private static function findPendingForTarget(string $column, int $targetId): array {
        $stmt = Database::getConnection()->prepare("
            SELECT i.*, invitee.username AS invitee_username, inviter.username AS inviter_username
            FROM invitations i
            JOIN users invitee ON invitee.id = i.invitee_user_id
            LEFT JOIN users inviter ON inviter.id = i.inviter_user_id
            WHERE i.{$column} = :target_id
              AND i." . self::NOT_EXPIRED_SQL . "
            ORDER BY invitee.username ASC
        ");
        $stmt->execute(['target_id' => $targetId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function countPendingForUser(int $userId): int {
        $stmt = Database::getConnection()->prepare(
            'SELECT COUNT(*) FROM invitations WHERE invitee_user_id = :user_id AND ' . self::NOT_EXPIRED_SQL
        );
        $stmt->execute(['user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Unexpired invitations received by a user, split by kind, for the menu counters
     * (boat invitations are answered on "My boats", trip invitations on the dashboard).
     * One indexed read, run on every page of a signed-in user.
     *
     * @return array{boat: int, trip: int}
     */
    public static function countPendingByKindForUser(int $userId): array {
        $stmt = Database::getConnection()->prepare(
            'SELECT COUNT(boat_id) AS boat, COUNT(trip_id) AS trip FROM invitations
             WHERE invitee_user_id = :user_id AND ' . self::NOT_EXPIRED_SQL
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['boat' => (int)($row['boat'] ?? 0), 'trip' => (int)($row['trip'] ?? 0)];
    }

    /**
     * Deletes invitations older than EXPIRY_DAYS. Called before creating one (rare writes only).
     */
    public static function purgeExpired(): void {
        Database::getConnection()->exec('DELETE FROM invitations WHERE NOT (' . self::NOT_EXPIRED_SQL . ')');
    }

    /**
     * Accepts an invitation: only its invitee can. Inserts the membership and deletes the
     * invitation in one transaction, so it can never be accepted twice or half-applied.
     */
    public static function accept(int $invitationId, int $userId): bool {
        // Read before the transaction: invitation rows are never updated, only deleted, so this
        // cannot go stale. The transaction must start with a write: in WAL mode, a transaction
        // that reads first and then writes fails at once with "database is locked" when another
        // request committed in between (busy_timeout does not apply to that case).
        $invitation = self::findById($invitationId);
        if ($invitation === null || $invitation->invitee_user_id !== $userId) {
            return false;
        }

        $pdo = Database::getConnection();
        // Join a caller's transaction if there is one (PDO cannot nest them)
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }
        try {
            // Claim the invitation by deleting it first: with two concurrent accepts, SQLite
            // serializes the writes and only one DELETE removes the row. The other gets 0 and
            // stops here, so the membership is never inserted twice (trip_crew has no UNIQUE
            // constraint on (trip_id, user_id) to catch a duplicate).
            $claim = $pdo->prepare('DELETE FROM invitations WHERE id = :id AND invitee_user_id = :user_id AND ' . self::NOT_EXPIRED_SQL);
            $claim->execute(['id' => $invitationId, 'user_id' => $userId]);
            if ($claim->rowCount() !== 1) {
                if ($started) {
                    $pdo->rollBack();
                }
                return false;
            }

            if ($invitation->isForBoat()) {
                $boat = Boat::findById($invitation->boat_id);
                // addCoowner() is a no-op for an existing member, which is fine here
                if ($boat !== null && !$boat->hasAccess($userId)) {
                    $boat->addCoowner($userId);
                }
            } elseif (!TripCrew::isMember($invitation->trip_id, $userId)) {
                // Existing members keep their role: upsertMember() would overwrite it
                TripCrew::upsertMember($invitation->trip_id, $userId, $invitation->role ?? 'crew');
            }

            if ($started) {
                $pdo->commit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Declines an invitation: only its invitee can. Nothing else changes.
     */
    public static function decline(int $invitationId, int $userId): bool {
        $stmt = Database::getConnection()->prepare('DELETE FROM invitations WHERE id = :id AND invitee_user_id = :user_id');
        $stmt->execute(['id' => $invitationId, 'user_id' => $userId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Cancels an invitation: any current member of the boat or trip can (members are equal,
     * as for adding co-owners), not only the original inviter.
     */
    public static function cancel(int $invitationId, int $actingUserId): bool {
        $invitation = self::findById($invitationId);
        if ($invitation === null) {
            return false;
        }
        if ($invitation->isForBoat()) {
            $boat = Boat::findById($invitation->boat_id);
            $allowed = $boat !== null && $boat->hasAccess($actingUserId);
        } else {
            $allowed = TripCrew::isMember($invitation->trip_id, $actingUserId);
        }
        if (!$allowed) {
            return false;
        }
        $stmt = Database::getConnection()->prepare('DELETE FROM invitations WHERE id = :id');
        $stmt->execute(['id' => $invitationId]);
        return $stmt->rowCount() === 1;
    }
}
