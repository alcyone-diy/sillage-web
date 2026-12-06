-- Migration 013: Remove global UNIQUE constraints on gpx_tracks.file_hash and track_uuid.
-- Uniqueness is now enforced per trip in GpxTrack::create() so two users (or two trips)
-- can independently import the same GPX file without cross-user DoS or existence oracle.

CREATE TABLE gpx_tracks_new (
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

INSERT INTO gpx_tracks_new (
    id, trip_step_id, file_path, file_hash, track_uuid,
    start_time, end_time, distance_meters, duration_seconds,
    avg_speed_knots, max_speed_knots, created_at
)
SELECT
    id, trip_step_id, file_path, file_hash, track_uuid,
    start_time, end_time, distance_meters, duration_seconds,
    avg_speed_knots, max_speed_knots, created_at
FROM gpx_tracks;

DROP TABLE gpx_tracks;
ALTER TABLE gpx_tracks_new RENAME TO gpx_tracks;

CREATE INDEX IF NOT EXISTS idx_gpx_tracks_step_id ON gpx_tracks(trip_step_id);
CREATE INDEX IF NOT EXISTS idx_gpx_tracks_file_hash ON gpx_tracks(file_hash);
CREATE INDEX IF NOT EXISTS idx_gpx_tracks_track_uuid ON gpx_tracks(track_uuid);
