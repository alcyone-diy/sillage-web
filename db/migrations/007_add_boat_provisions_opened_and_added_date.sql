ALTER TABLE boat_provisions ADD COLUMN is_opened BOOLEAN NOT NULL DEFAULT 0;
ALTER TABLE boat_provisions ADD COLUMN added_date DATE DEFAULT NULL;
UPDATE boat_provisions SET added_date = substr(created_at, 1, 10) WHERE added_date IS NULL;
