-- Database schema for Sillage (Compatible SQLite / MySQL)

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username VARCHAR(255) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_admin BOOLEAN NOT NULL DEFAULT 0,
    session_version INTEGER NOT NULL DEFAULT 1,
    last_login_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS boats (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL,
    name VARCHAR(255) NOT NULL,
    boat_type VARCHAR(50),
    builder VARCHAR(255),
    model VARCHAR(255),
    year INTEGER,
    home_port VARCHAR(255),
    length_m REAL,
    beam_m REAL,
    draft_m REAL,
    air_draft_m REAL,
    displacement_kg INTEGER,
    sail_area_m2 REAL,
    engine VARCHAR(255),
    fuel_capacity_l INTEGER,
    water_capacity_l INTEGER,
    registration_number VARCHAR(100),
    hin VARCHAR(100),
    flag VARCHAR(100),
    mmsi VARCHAR(20),
    call_sign VARCHAR(50),
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_boats_user_id ON boats(user_id);

CREATE TABLE IF NOT EXISTS boat_coowners (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    boat_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(boat_id, user_id),
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_boat_coowners_boat_id ON boat_coowners(boat_id);
CREATE INDEX IF NOT EXISTS idx_boat_coowners_user_id ON boat_coowners(user_id);

CREATE TABLE IF NOT EXISTS boat_equipment (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    boat_id INTEGER NOT NULL,
    name VARCHAR(255) NOT NULL,
    category VARCHAR(50) NOT NULL DEFAULT 'other',
    quantity INTEGER NOT NULL DEFAULT 1,
    status VARCHAR(30) NOT NULL DEFAULT 'good',
    brand VARCHAR(255),
    model VARCHAR(255),
    serial_number VARCHAR(100),
    purchase_date DATE,
    purchase_price REAL,
    warranty_end_date DATE,
    expiry_date DATE,
    next_service_date DATE,
    manual_url VARCHAR(512),
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_boat_equipment_boat_id ON boat_equipment(boat_id);
CREATE INDEX IF NOT EXISTS idx_boat_equipment_category ON boat_equipment(category);

CREATE TABLE IF NOT EXISTS boat_provisions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    boat_id INTEGER NOT NULL,
    name VARCHAR(255) NOT NULL,
    brand VARCHAR(255),
    barcode VARCHAR(64),
    category VARCHAR(50) NOT NULL DEFAULT 'other',
    quantity INTEGER NOT NULL DEFAULT 1,
    unit VARCHAR(64),
    is_opened BOOLEAN NOT NULL DEFAULT 0,
    remaining_pct INTEGER NOT NULL DEFAULT 100,
    added_date DATE DEFAULT NULL,
    expiry_date DATE,
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_boat_provisions_boat_id ON boat_provisions(boat_id);
CREATE INDEX IF NOT EXISTS idx_boat_provisions_barcode ON boat_provisions(boat_id, barcode);

CREATE TABLE IF NOT EXISTS trips (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL,
    boat_id INTEGER DEFAULT NULL,
    title VARCHAR(255) NOT NULL,
    start_date DATE,
    end_date DATE,
    boat_name VARCHAR(255),
    comment TEXT,
    visibility VARCHAR(20) DEFAULT 'private', -- 'public', 'unlisted', 'private'
    unlisted_token VARCHAR(255) UNIQUE,
    views_count INTEGER DEFAULT 0,
    is_skipper BOOLEAN DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_trips_is_skipper ON trips(is_skipper);
CREATE INDEX IF NOT EXISTS idx_trips_user_id ON trips(user_id);
CREATE INDEX IF NOT EXISTS idx_trips_boat_id ON trips(boat_id);

CREATE TABLE IF NOT EXISTS trip_steps (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trip_id INTEGER NOT NULL,
    title VARCHAR(255) NOT NULL,
    order_index INTEGER DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_trip_steps_trip_id ON trip_steps(trip_id);

CREATE TABLE IF NOT EXISTS trip_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trip_id INTEGER NOT NULL,
    url VARCHAR(512) NOT NULL,
    label VARCHAR(255),
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS trip_crew (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trip_id INTEGER NOT NULL,
    user_id INTEGER DEFAULT NULL,
    name VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'crew',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_trip_crew_trip_id ON trip_crew(trip_id);
CREATE INDEX IF NOT EXISTS idx_trip_crew_user_id ON trip_crew(user_id);

CREATE TABLE IF NOT EXISTS gpx_tracks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trip_step_id INTEGER NOT NULL,
    file_path VARCHAR(512) NOT NULL,
    file_hash VARCHAR(64),
    track_uuid VARCHAR(36),
    start_time DATETIME,
    end_time DATETIME,
    distance_meters REAL,
    duration_seconds INTEGER,
    avg_speed_knots REAL,
    max_speed_knots REAL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trip_step_id) REFERENCES trip_steps(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_gpx_tracks_step_id ON gpx_tracks(trip_step_id);
CREATE INDEX IF NOT EXISTS idx_gpx_tracks_file_hash ON gpx_tracks(file_hash);
CREATE INDEX IF NOT EXISTS idx_gpx_tracks_track_uuid ON gpx_tracks(track_uuid);

-- Generic rate limiting (see App\Utils\RateLimiter): bucket = HMAC-SHA256 of "<action>|<key>" keyed with
-- the generated data/rate_limit_secret (or RATE_LIMIT_SECRET), expires_at = Unix timestamp after which the row is purged (hit time + action window)
CREATE TABLE IF NOT EXISTS rate_limits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    bucket CHAR(64) NOT NULL,
    expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rate_limits_bucket_expires_at ON rate_limits(bucket, expires_at);
CREATE INDEX IF NOT EXISTS idx_rate_limits_expires_at ON rate_limits(expires_at);

CREATE TABLE IF NOT EXISTS user_passkeys (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    credential_id TEXT NOT NULL UNIQUE,
    public_key TEXT NOT NULL,
    user_handle TEXT NOT NULL,
    sign_count INTEGER DEFAULT 0,
    name VARCHAR(255) NOT NULL CHECK(name <> ''),
    last_used_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS api_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    token VARCHAR(128) NOT NULL UNIQUE,
    device_name VARCHAR(255),
    last_used_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS oauth_auth_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code_hash VARCHAR(128) NOT NULL UNIQUE,
    user_id INTEGER NOT NULL,
    device_name VARCHAR(255) NOT NULL,
    redirect_uri TEXT NOT NULL,
    code_challenge VARCHAR(128) NOT NULL,
    code_challenge_method VARCHAR(10) NOT NULL DEFAULT 'S256',
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_oauth_auth_codes_expires_at ON oauth_auth_codes(expires_at);

CREATE TABLE IF NOT EXISTS migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    migration VARCHAR(255) NOT NULL UNIQUE,
    applied_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Pending boat / trip invitations (see db/migrations/018_add_invitations.sql and App\Models\Invitation)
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
