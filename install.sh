#!/bin/bash

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR" || exit 1

echo "🚀 Starting Sillage installation..."

# 1. Check for required directories
echo "📂 Creating necessary directories..."
mkdir -p data
mkdir -p db

# 2. Manage permissions
echo "🔒 Configuring permissions..."
# Restrict access to owner/group (adjust group with chgrp www-data + 770/660 if PHP runs under another group)
chmod 750 data
chmod 750 db
if [ ! -f "data/.htaccess" ]; then
    cat > data/.htaccess << 'EOF'
# Deny all direct HTTP access to uploaded GPX/JSON data files
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>
EOF
fi

# 3. Install PHP dependencies via Composer
echo "📦 Installing PHP dependencies..."
if command -v composer &> /dev/null; then
    composer install --no-dev --optimize-autoloader
    echo "✅ Dependencies installed."
else
    echo "⚠️ WARNING: 'composer' is not installed on this system."
    echo "Please install Composer, then manually run: composer install"
fi

# 4. Initialize or migrate the database
echo "🗄️ Checking database..."
if command -v php &> /dev/null; then
    if [ ! -s "db/journal.sqlite" ]; then
        echo "Initializing SQLite database..."
    else
        echo "ℹ️ Database already exists. Running pending migrations..."
    fi
    if php migrate.php; then
        if [ -f "db/journal.sqlite" ]; then
            chmod 640 db/journal.sqlite
        fi
        echo "✅ Database ready."
    else
        echo "❌ ERROR: Database initialization/migration failed." >&2
        exit 1
    fi
else
    echo "⚠️ WARNING: 'php' is not installed on this system."
    echo "Please install PHP (with pdo_sqlite), then run: php migrate.php"
fi

# 5. Local configuration
echo "⚙️ Checking local configuration..."
if [ ! -f "src/config.local.php" ]; then
    echo "⚠️ The src/config.local.php file is missing."
    echo "Creating an empty config.local.php file..."
    cat > src/config.local.php << 'EOF'
<?php
// Local configuration - DO NOT COMMIT TO GIT
define('TURNSTILE_SITE_KEY', '');
define('TURNSTILE_SECRET_KEY', '');
define('ADMIN_EMAIL', 'admin@example.com');
// Bare site domain (no scheme, no port), e.g. 'example.com' (used for Passkeys/WebAuthn & User-Agent)
define('SITE_DOMAIN', 'localhost');
// Hosting provider details displayed on /legal (LCEN & GDPR)
define('HOST_NAME', '');
define('HOST_DETAILS', '');
define('HOST_ADDRESS', '');
define('HOST_PHONE', '');
define('HOST_WEBSITE', '');
EOF
    chmod 640 src/config.local.php
    echo "Please edit src/config.local.php to add your Turnstile keys and email."
else
    echo "✅ Local configuration found."
fi

# 6. Rate-limit secret: nothing to do. The app generates its HMAC key on first use in
# data/rate_limit_secret (PHP must be able to write to data/, as for GPX uploads).
# An optional RATE_LIMIT_SECRET in src/config.local.php overrides it.

echo "🎉 Installation complete!"
echo "Do not forget to configure your web server (Apache/Nginx) to point to the 'public' directory."
