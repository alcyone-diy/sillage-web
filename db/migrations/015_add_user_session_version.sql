-- Per-account session version: bumping it invalidates every existing web session of the user
ALTER TABLE users ADD COLUMN session_version INTEGER NOT NULL DEFAULT 1;
