-- Pending invitations to join a boat (as co-owner) or a trip (as crew). Accepting one inserts the
-- membership row exactly as before; until then the invitee gets no access at all. Kept apart from
-- boat_coowners / trip_crew on purpose: the many queries on those tables then never need to
-- filter out pending rows.
CREATE TABLE IF NOT EXISTS invitations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    boat_id INTEGER DEFAULT NULL,
    trip_id INTEGER DEFAULT NULL,
    invitee_user_id INTEGER NOT NULL,
    inviter_user_id INTEGER DEFAULT NULL,
    role VARCHAR(20) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    -- Exactly one target: a boat or a trip
    CHECK ((boat_id IS NULL) <> (trip_id IS NULL)),
    -- One pending invitation per person and target (NULLs never collide in SQLite UNIQUE).
    -- Their indexes also serve lookups by boat_id or trip_id, which need no separate index.
    UNIQUE (boat_id, invitee_user_id),
    UNIQUE (trip_id, invitee_user_id),
    -- Deleting the boat, the trip or the invitee drops the invitation; a deleted inviter does not
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE CASCADE,
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
    FOREIGN KEY (invitee_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (inviter_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_invitations_invitee ON invitations(invitee_user_id);
