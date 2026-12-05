-- Migration 005: Remove unused location column from boat_equipment

ALTER TABLE boat_equipment DROP COLUMN location;
