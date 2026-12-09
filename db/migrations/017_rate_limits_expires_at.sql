-- Rate-limit rows now carry their own expiry (hit time + the action's window) so each one is
-- deleted as soon as it stops mattering, instead of after a fixed 24 h retention.
-- The table only holds short-lived throttling data, so it is simply recreated.
DROP TABLE IF EXISTS rate_limits;
CREATE TABLE rate_limits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    bucket CHAR(64) NOT NULL,
    expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rate_limits_bucket_expires_at ON rate_limits(bucket, expires_at);
CREATE INDEX IF NOT EXISTS idx_rate_limits_expires_at ON rate_limits(expires_at);
