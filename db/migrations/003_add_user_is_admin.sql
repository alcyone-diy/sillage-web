-- Migration 003: Add is_admin flag to users and promote user id 1

ALTER TABLE users ADD COLUMN is_admin BOOLEAN NOT NULL DEFAULT 0;

UPDATE users SET is_admin = 1 WHERE id = 1;
