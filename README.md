# Sillage

Sillage is a modern, elegant, and fast web application designed for sailors to record, manage, and visualize their sailing logbooks. It parses GPX tracks, generates interactive maps and speed charts, and provides fine-grained privacy controls for sharing your journeys.

## Features

- **Interactive Maps & Charts**: Visualize your sailing tracks using Leaflet.js. The backend automatically downsamples GPX data (1 point/min for maps, 1 point/10min for speed charts) to ensure smooth rendering even for long ocean crossings.
- **Boat Profiles & Co-ownership**: Create detailed boat sheets (identity, dimensions & technical specs, registration & radio, notes) for owned boats, invite co-owners (they get access only once they accept), filter your logbook by boat, and still freely enter any borrowed/chartered boat name without creating a profile.
- **Trip Organization**: Group multiple GPX tracks into a single "Trip" with separate "Steps" (e.g., "Outward Crossing", "Return"), and download original GPX files (single file or ZIP archive).
- **Invitations & Consent**: Adding a Sillage member to a boat or a trip crew sends an invitation instead. Nothing is shared, and the member's name is not shown on a public trip, until they accept it from "My boats" or the dashboard (pending invitations expire after 30 days).
- **Privacy Controls**: Finely manage the visibility of your trips:
  - **Public**: Visible on your public profile.
  - **Private**: Visible only to you when logged in.
  - **Unlisted**: Accessible only via a unique secret link (token can be regenerated at any time to revoke access).
- **Passwordless Authentication & Security**: Login via password or WebAuthn (Passkeys — TouchID, FaceID, hardware keys), global CSRF protection on web POST endpoints, hardened session cookies (`HttpOnly`, `SameSite=Lax`, `Secure`), and SHA-256 hashed Bearer API tokens.
- **Modern UI**: A clean, bilingual (English & French) glassmorphism interface built with Vanilla CSS.
- **Zero-Config Database & Migrations**: Powered by SQLite with automatic idempotent SQL migrations (`db/migrations/` and `php migrate.php`).

## Technology Stack

- **Backend**: PHP 8+ (Declarative `Core\Router`, centralized `Core\Auth` & `Core\Csrf`, `Services\GpxTrackService`)
- **Database**: SQLite 3 (with versioned SQL migrations in `db/migrations/`)
- **Frontend**: HTML5, Vanilla JavaScript, Vanilla CSS
- **Mapping & Charts**: Leaflet.js & Chart.js
- **Dependencies**: Composer (for `lbuchs/webauthn`)

## Installation

The project includes an automated installation script for Unix-based systems.

1. **Clone the repository**:
   ```bash
   git clone https://github.com/alcyone-diy/sillage-web.git
   cd sillage-web
   ```

2. **Run the installation script**:
   ```bash
   ./install.sh
   ```
   This script will:
   - Create the necessary `data/` and `db/` directories.
   - Configure restrictive permissions: `chmod 750` on `data/` and `db/`, `chmod 640` on the SQLite database and `src/config.local.php` (use `chgrp` + `770`/`660` if PHP runs under another group).
   - Install PHP dependencies using Composer.
   - Initialize the SQLite database from `db/schema.sql`.
   - Create a template `src/config.local.php` file if it doesn't exist.

3. **Configure the application**:
   Open `src/config.local.php` and configure your local settings (e.g., Cloudflare Turnstile keys and admin email):
   ```php
   <?php
   // Local configuration - DO NOT COMMIT TO GIT
   define('TURNSTILE_SITE_KEY', 'your-site-key');
   define('TURNSTILE_SECRET_KEY', 'your-secret-key');
   define('ADMIN_EMAIL', 'admin@example.com');
   // Hosting provider details displayed on /legal (LCEN & GDPR)
   define('HOST_NAME', 'Your Hosting Provider');
   define('HOST_DETAILS', 'Legal form / Registration ID (optional)');
   define('HOST_ADDRESS', 'Hosting provider address');
   define('HOST_PHONE', '+33 ... (optional)');
   define('HOST_WEBSITE', 'https://example.com');
   // Optional: HMAC key for rate limiting. Leave it out and the app generates one automatically
   // in data/rate_limit_secret on first use; define it only to choose your own (min. 32 characters).
   // define('RATE_LIMIT_SECRET', '<64 random hex characters>');
   ```

4. **Web Server Configuration**:
   Point your web server's (Apache/Nginx) document root to the `public/` directory of the project. The `.htaccess` file handles URL rewriting for the front controller.

5. **PHP settings** (recommended): the app accepts GPX files up to 20 MB, 20 files and 100 MB per upload, and lowers these limits by itself if PHP allows less. Suggested values:
   ```ini
   upload_max_filesize = 32M
   post_max_size = 128M
   max_file_uploads = 20
   memory_limit = 256M
   max_execution_time = 120
   display_errors = Off
   ```

## Data Processing Details

When you upload a GPX file, the backend extracts the following data:
- Start and end times.
- Cumulative distance calculated via the Haversine formula.
- Instantaneous speeds, average speed, and maximum speed.

The raw GPX file is safely archived, while the optimized downsampled JSON data is served to the frontend for maximum performance.

## Testing & Migrations

- **Run database migrations** (also runs automatically on boot; also hashes any legacy plaintext API tokens):
  ```bash
  php migrate.php
  ```
- **Run the zero-dependency CLI test suite** (uses an isolated temporary SQLite DB and GPX directory):
  ```bash
  php tests/run.php
  ```

## License

This project is licensed under the MIT License.
