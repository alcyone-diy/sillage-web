-- Migration 012: Add short-lived single-use OAuth 2.0 + PKCE authorization codes
-- Replaces passing permanent API Bearer tokens directly in redirect query strings.

CREATE TABLE IF NOT EXISTS oauth_auth_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code_hash VARCHAR(128) NOT NULL UNIQUE,
    user_id INTEGER NOT NULL,
    device_name VARCHAR(255) NOT NULL,
    redirect_uri TEXT NOT NULL,
    code_challenge VARCHAR(128) NOT NULL,
    code_challenge_method VARCHAR(10) NOT NULL DEFAULT 'S256',
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_oauth_auth_codes_expires_at ON oauth_auth_codes(expires_at);
