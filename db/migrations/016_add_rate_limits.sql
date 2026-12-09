-- Generic rate limiting: one row per counted hit. bucket is a SHA-256 hash of "<action>|<key>"
-- so neither IP addresses nor emails are stored in clear. Replaces the IP-only login_attempts table.
CREATE TABLE IF NOT EXISTS rate_limits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    bucket CHAR(64) NOT NULL,
    hit_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rate_limits_bucket_hit_at ON rate_limits(bucket, hit_at);
CREATE INDEX IF NOT EXISTS idx_rate_limits_hit_at ON rate_limits(hit_at);

DROP TABLE IF EXISTS login_attempts;
