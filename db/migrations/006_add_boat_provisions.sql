CREATE TABLE IF NOT EXISTS boat_provisions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    boat_id INTEGER NOT NULL,
    name VARCHAR(255) NOT NULL,
    brand VARCHAR(255),
    barcode VARCHAR(64),
    category VARCHAR(50) NOT NULL DEFAULT 'other',
    quantity INTEGER NOT NULL DEFAULT 1,
    unit VARCHAR(64),
    expiry_date DATE,
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_boat_provisions_boat_id ON boat_provisions(boat_id);
CREATE INDEX IF NOT EXISTS idx_boat_provisions_barcode ON boat_provisions(boat_id, barcode);
