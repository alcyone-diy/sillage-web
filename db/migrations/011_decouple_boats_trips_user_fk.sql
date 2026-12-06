-- Decouple boats.user_id and trips.user_id from hard user ownership:
-- make both nullable with ON DELETE SET NULL so deleting a user account
-- never cascades into shared boats or blocks on shared trips.

CREATE TABLE boats_new (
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

INSERT INTO boats_new (
    id, user_id, name, boat_type, builder, model, year, home_port,
    length_m, beam_m, draft_m, air_draft_m, displacement_kg, sail_area_m2,
    engine, fuel_capacity_l, water_capacity_l, registration_number, hin,
    flag, mmsi, call_sign, notes, created_at, updated_at
)
SELECT
    id,
    CASE WHEN EXISTS (SELECT 1 FROM users u WHERE u.id = boats.user_id) THEN user_id ELSE NULL END,
    name, boat_type, builder, model, year, home_port,
    length_m, beam_m, draft_m, air_draft_m, displacement_kg, sail_area_m2,
    engine, fuel_capacity_l, water_capacity_l, registration_number, hin,
    flag, mmsi, call_sign, notes, created_at, updated_at
FROM boats;

DROP TABLE boats;
ALTER TABLE boats_new RENAME TO boats;
CREATE INDEX IF NOT EXISTS idx_boats_user_id ON boats(user_id);

CREATE TABLE trips_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER DEFAULT NULL,
    boat_id INTEGER DEFAULT NULL,
    title VARCHAR(255) NOT NULL,
    start_date DATE,
    end_date DATE,
    boat_name VARCHAR(255),
    comment TEXT,
    visibility VARCHAR(20) DEFAULT 'private',
    unlisted_token VARCHAR(255) UNIQUE,
    views_count INTEGER DEFAULT 0,
    is_skipper BOOLEAN DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE SET NULL
);

INSERT INTO trips_new (
    id, user_id, boat_id, title, start_date, end_date, boat_name, comment,
    visibility, unlisted_token, views_count, is_skipper, created_at, updated_at
)
SELECT
    id,
    CASE WHEN EXISTS (SELECT 1 FROM users u WHERE u.id = trips.user_id) THEN user_id ELSE NULL END,
    CASE WHEN EXISTS (SELECT 1 FROM boats b WHERE b.id = trips.boat_id) THEN boat_id ELSE NULL END,
    title, start_date, end_date, boat_name, comment,
    visibility, unlisted_token, views_count, is_skipper, created_at, updated_at
FROM trips;

DROP TABLE trips;
ALTER TABLE trips_new RENAME TO trips;
CREATE INDEX IF NOT EXISTS idx_trips_is_skipper ON trips(is_skipper);
CREATE INDEX IF NOT EXISTS idx_trips_user_id ON trips(user_id);
CREATE INDEX IF NOT EXISTS idx_trips_boat_id ON trips(boat_id);
