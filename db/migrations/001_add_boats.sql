-- Migration 001: Add boats table and link trips to boats

CREATE TABLE IF NOT EXISTS boats (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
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
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_boats_user_id ON boats(user_id);

ALTER TABLE trips ADD COLUMN boat_id INTEGER DEFAULT NULL REFERENCES boats(id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_trips_boat_id ON trips(boat_id);
