-- Migration 004: Add boat_equipment table for vessel inventory, safety expiry, and warranty tracking

CREATE TABLE IF NOT EXISTS boat_equipment (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    boat_id INTEGER NOT NULL,
    name VARCHAR(255) NOT NULL,
    category VARCHAR(50) NOT NULL DEFAULT 'other',
    quantity INTEGER NOT NULL DEFAULT 1,
    status VARCHAR(30) NOT NULL DEFAULT 'good',
    location VARCHAR(255),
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
