-- Migration 002: Add boat_coowners table for sharing boats between users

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
