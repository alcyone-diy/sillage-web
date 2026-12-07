ALTER TABLE boat_provisions ADD COLUMN remaining_pct INTEGER NOT NULL DEFAULT 100;
UPDATE boat_provisions SET remaining_pct = 50 WHERE is_opened = 1 AND remaining_pct = 100;
