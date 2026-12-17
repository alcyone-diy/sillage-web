# Design Document : Sillage

## 1. Introduction and Objectives
The objective is to create a web application in PHP to record and visualize a sailing logbook (Sillage).
The system is centered around the concept of a **Trip**. A trip is a container that regroups several pieces of information (title, dates, comments, links) as well as **GPX Tracks**.
From the design phase, the application is intended to be multi-user and finely manages the privacy of trips (public, unlisted, private) with the ability to revoke/modify shared links.

## 2. Technological Choices
*   **Backend**: PHP 8+ (Object-Oriented, declarative `Core\Router` with `src/routes.php`, centralized `Core\Auth` and `Core\Csrf` middleware, `Services\GpxTrackService`).
*   **Database**: **SQLite**. Extremely portable, fast, and sufficient to store metadata with zero-configuration deployment. The database is stored locally in the `db/` folder with versioned SQL migrations in `db/migrations/`.
*   **Frontend**: HTML5, Vanilla JavaScript, and Vanilla CSS for a custom, elegant, and performant design (without overloading with Tailwind).
*   **Mapping & Charts**: **Leaflet.js** and **Chart.js** with backend-downsampled JSON datasets for interactive rendering of tracks on OpenStreetMap / OpenSeaMap.
*   **Testing**: Zero-dependency PHP CLI test suite (`tests/run.php`) using an isolated temporary SQLite database.

## 3. Data Model (Relational Schema)

### `users` Table
*   `id` (PK, INT, Auto-increment)
*   `username` (VARCHAR, Unique)
*   `email` (VARCHAR, Unique)
*   `password_hash` (VARCHAR)
*   `is_admin` (BOOLEAN, NOT NULL, Default: 0) - Administrative role flag (user #1 promoted via migration `003_add_user_is_admin.sql`).
*   `last_login_at` (DATETIME, Nullable) - Date and time of last login / activity.
*   `created_at` (DATETIME)

### `boats` Table (Owned boats)
*   `id` (PK, INT, Auto-increment)
*   `user_id` (FK, INT) -> `users.id` (ON DELETE CASCADE) - Primary owner.
*   `name` (VARCHAR, NOT NULL)
*   `boat_type`, `builder`, `model`, `year`, `home_port` (Identity)
*   `length_m`, `beam_m`, `draft_m`, `air_draft_m`, `displacement_kg`, `sail_area_m2`, `engine`, `fuel_capacity_l`, `water_capacity_l` (Dimensions & Technical specs)
*   `registration_number`, `hin`, `flag`, `mmsi`, `call_sign` (Registration & Radio)
*   `notes` (TEXT)
*   `created_at`, `updated_at` (DATETIME)

### `boat_coowners` Table (Boat sharing)
*   `id` (PK, INT, Auto-increment)
*   `boat_id` (FK, INT) -> `boats.id` (ON DELETE CASCADE)
*   `user_id` (FK, INT) -> `users.id` (ON DELETE CASCADE)
*   `created_at` (DATETIME)
*   Unique constraint on `(boat_id, user_id)`. Co-owners are equal members: they can view/edit the boat sheet, link their own trips, invite other co-owners (see `invitations`) and leave co-ownership; the boat can only be deleted when a single member remains. A row is only inserted once an invitation is accepted.

### `invitations` Table (Consent before sharing)
Pending invitations to become co-owner of a boat or crew member of a trip. Accepting one inserts the `boat_coowners` / `trip_crew` row exactly as a direct addition used to; until then the invitee has **no access**, the boat or trip is absent from their lists and stats, and their name is not shown on the trip. Kept apart from the membership tables on purpose: the ~80 queries on those never need to filter out pending rows.
*   `id` (PK, INT, Auto-increment)
*   `boat_id` (FK, INT, Nullable) -> `boats.id` (ON DELETE CASCADE) and `trip_id` (FK, INT, Nullable) -> `trips.id` (ON DELETE CASCADE) - exactly one of the two is set (CHECK constraint).
*   `invitee_user_id` (FK, INT) -> `users.id` (ON DELETE CASCADE)
*   `inviter_user_id` (FK, INT, Nullable) -> `users.id` (ON DELETE SET NULL) - a deleted inviter does not cancel the invitation.
*   `role` (VARCHAR, Nullable) - proposed trip role (`crew` / `skipper`); `NULL` for boats.
*   `created_at` (DATETIME) - invitations expire `Invitation::EXPIRY_DAYS` (30) days after it.
*   Unique constraints on `(boat_id, invitee_user_id)` and `(trip_id, invitee_user_id)`: one pending invitation per person and target, enforced by the database even under concurrent requests.

### `trips` Table
*   `id` (PK, INT, Auto-increment)
*   `user_id` (FK, INT, Nullable) -> `users.id` (ON DELETE SET NULL) - Creator. Only the creator may widen visibility while still on the crew. Set to `NULL` when the creator deletes their account or leaves the trip (`Trip::leaveTrip`, GDPR data minimisation). This is one-way: a former creator invited back joins as an ordinary member, and with no creator on record any member may widen visibility.
*   `boat_id` (FK, INT, Nullable) -> `boats.id` (ON DELETE SET NULL) - Linked owned/co-owned boat (`NULL` for borrowed/chartered boats).
*   `title` (VARCHAR)
*   `start_date` (DATE, Nullable)
*   `end_date` (DATE, Nullable)
*   `boat_name` (VARCHAR, Nullable) - Free-text name for borrowed boats, or synced snapshot of the linked boat's name (preserved if the boat is deleted or a co-owner leaves; queries always resolve `COALESCE(b.name, t.boat_name)` via `LEFT JOIN boats`).
*   `comment` (TEXT)
*   `visibility` (ENUM: 'public', 'unlisted', 'private') - Default: 'private'
*   `unlisted_token` (VARCHAR, Unique, Nullable) - Random token used for unlisted URLs.
*   `views_count` (INT) - Visit counter (useful for the owner). Default: 0.
*   `is_skipper` (BOOLEAN) - Flag indicating if the user was skipper / chef de bord (Indexed). Default: 1 (true).
*   `created_at` (DATETIME)
*   `updated_at` (DATETIME)

### `trip_steps` Table (Navigation steps)
*   `id` (PK, INT)
*   `trip_id` (FK, INT) -> `trips.id` (ON DELETE CASCADE)
*   `title` (VARCHAR) - e.g.: "Tuesday" or "Outward Crossing"
*   `order_index` (INT) - Order of the step
*   `created_at` (DATETIME)

### `trip_links` Table (Links associated with the trip)
*   `id` (PK, INT)
*   `trip_id` (FK, INT) -> `trips.id` (ON DELETE CASCADE)
*   `url` (VARCHAR)
*   `label` (VARCHAR)

### `gpx_tracks` Table (Associated tracks)
*   `id` (PK, INT)
*   `trip_step_id` (FK, INT) -> `trip_steps.id` (ON DELETE CASCADE)
*   `file_path` (VARCHAR) - File path stored on the server.
*   `start_time` (DATETIME) - Extracted during upload.
*   `end_time` (DATETIME) - Extracted during upload.
*   `distance_meters` (FLOAT) - Calculated during upload.
*   `duration_seconds` (INT) - Calculated during upload.
*   `avg_speed_knots` (FLOAT) - Calculated average speed.
*   `max_speed_knots` (FLOAT) - Calculated max speed.
*   `created_at` (DATETIME)

### `rate_limits` Table (Brute-force & abuse protection, see `Utils\RateLimiter`)
*   `id` (PK, INT)
*   `bucket` (CHAR(64)) - HMAC-SHA256 of `<action>|<key>` keyed with a secret generated automatically in `data/rate_limit_secret` (or `RATE_LIMIT_SECRET` from `src/config.local.php` if defined). IPs and emails are never stored in clear, and cannot be brute-forced back without the secret.
*   `expires_at` (INT) - Unix timestamp = hit time + the action's window (15 min or 1 h); expired rows are deleted on every rate-limit check.

### `user_passkeys` Table (WebAuthn / Passkeys)
*   `id` (PK, INT)
*   `user_id` (FK, INT) -> `users.id` (ON DELETE CASCADE)
*   `credential_id` (TEXT)
*   `public_key` (TEXT)
*   `user_handle` (TEXT)
*   `sign_count` (INT)
*   `created_at` (DATETIME)

### `api_tokens` Table (Mobile / External API)
*   `id` (PK, INT)
*   `user_id` (FK, INT) -> `users.id` (ON DELETE CASCADE)
*   `token` (VARCHAR, Unique) - Stored hashed as `sha256:<hex>` (legacy plaintext tokens are upgraded transparently on first use or via `php migrate.php`).
*   `device_name` (VARCHAR)
*   `last_used_at` (DATETIME, Nullable)
*   `created_at` (DATETIME)

### `migrations` Table (Schema versioning)
*   `id` (PK, INT, Auto-increment)
*   `migration` (VARCHAR, Unique) - Migration script filename
*   `applied_at` (DATETIME)

## 4. Processing Logic and Features

### A. Security & Authentication
1.  **Authentication**: Passwords (`password_hash` / bcrypt) + **WebAuthn (Passkeys)** support via `lbuchs/webauthn`, centralized in `Core\Auth` (including `users.is_admin`).
2.  **CSRF & Session Hardening**: Global `Core\Csrf` router middleware protects all web POST forms (`_csrf`) and AJAX POST calls (`X-CSRF-Token`), while stateless Bearer API routes (`/api/trips`, `/api/tracks/upload`) are exempted. Session cookies enforce `HttpOnly`, `SameSite=Lax`, and `Secure` over HTTPS.
3.  **Redirect & URL Safety**: Local post-login redirects are validated (`Auth::sanitizeLocalRedirect`), native OAuth `redirect_uri` is restricted to the `sillage://` scheme (`Auth::isAllowedOAuthRedirectUri`), and user-submitted trip links only allow `http://` and `https://`.
4.  **Brute-Force & Bot Protection**: Sliding-window rate limiting (`Utils\RateLimiter`, `rate_limits` table, HTTP 429 + `Retry-After`): failed password logins (5 / 15 min per IP, IPv6 grouped by /64, and 10 / 15 min per targeted account), registrations (5 / hour per IP), failed passkey logins (10 / 15 min per IP), OpenFoodFacts lookups (120 / hour per user) and co-owner additions (20 / hour per user). Plus Cloudflare Turnstile integration (`Utils\Turnstile`) on registration and email reveal.
5.  **Error Visibility (admin only)**: the admin page shows the end of the PHP error log (`Utils\ErrorLogReader`, path taken from the `error_log` ini setting, never from a request), so failures are visible without SSH. Only the last 256 KB are read and the newest 50 entries listed, HTML-escaped. A red marker on the avatar and in the user menu flags entries written since the admin's last visit (`data/error_log_seen`). The log can be emptied with `POST admin/clear_error_log` (admin + CSRF).
6.  **Visibility Management**:
    *   **Public**: Accessible via trip ID (`?route=trip&id=123`) and `api/track`.
    *   **Private**: Only the owner (logged in) can view the trip, download GPX, or fetch `api/track`. Anyone else gets a 403 error.
    *   **Unlisted**: Accessible only via a unique token (`?route=trip&token=...`), enforced on both the trip view and `api/track`, with one-click token regeneration to revoke old links.

7.  **Consent for Sharing (Invitations)**: Nobody can be added to a boat or a trip crew without accepting (`Models\Invitation`, `Controllers\InvitationController`, `invitations` table):
    *   **Invite**: any current member invites a Sillage account (by username or email for boats, by email or boat co-owner for trips). Guests without an account (free-text names) are unaffected.
    *   **Answer**: only the invitee can accept or decline (`POST invitation_accept` / `invitation_decline`, CSRF-protected). Any current member can cancel a pending invitation (`invitation_cancel`), not only the inviter.
    *   **Atomic accept**: the invitation row is deleted first and the membership inserted in the same transaction, so concurrent accepts add the member exactly once.
    *   **Expiry**: unanswered invitations stop counting after 30 days (reads filter them, so showing the menu counter never writes) and are purged the next time an invitation is created.
    *   **UI**: received invitations are answered on "My boats" (boats) and the dashboard (trips); the menu shows a counter next to each, and the crew form / boat overview list pending invitees with a cancel button.

### B. GPX Files Processing (`Services\GpxTrackService`)
Both web uploads (`TripController`) and mobile API uploads (`ApiController`) share `Services\GpxTrackService`:
1.  `Utils\GpxParser` parses the GPX XML safely (`libxml_use_internal_errors` and guarded `DateTime` parsing), extracting start/end times, Haversine distance, sailing duration, and average/max speeds.
2.  Invalid or duplicate GPX files (matching SHA-256 `file_hash` or `track_uuid`) are rejected and cleaned up immediately along with empty directories.
3.  Downsampled JSON (`map_points` + `speed_points`) is saved alongside the archived raw GPX file, and `trips.start_date` / `trips.end_date` are recalculated automatically on both upload and track deletion.
4.  **Upload limits** (`Services\UploadLimits`): 20 MB per file, 20 files and 100 MB per web upload, lowered automatically when PHP's `upload_max_filesize`, `max_file_uploads` or `post_max_size` are smaller. The form announces them and `app.js` checks the selection before sending; on the server, every file left out is listed on the trip page with its reason. A body over `post_max_size` gets an HTTP 413 (checked before CSRF, whose token is lost with the body).

### C. Visualization (Mapping and Charts)
The visualization interface for a trip will offer a map (Leaflet), a speed chart (e.g., Chart.js), and a timeline by **Steps** (and not strictly by calendar day).
*   **Global View**: Loads the lightweight data to draw the path on the map and displays the speed curve over the entire duration of the trip.
*   **Step View**: The user selects a specific step (which can regroup several close navigations or a continuous crossing). The frontend dynamically filters the map and the speed curve (1 point every 10 min) to target only this step.
*   **Manual Step Creation**: The navigator has the choice to split and group their GPX tracks into "Steps" as they wish when editing the trip.
*   **Audience Tracking**: Display of the number of people who have viewed the page (via `views_count`), data visible exclusively to the trip owner.

## 5. User Interface (UI/UX) & i18n
*   **Theme and Design**: Modern, premium interface, with native Dark Mode support. Use of harmonious palettes (e.g., marine themes, deep blues, slate grays, "Glassmorphism" effects for modals).
*   **Internationalization (i18n)**: The application fully supports bilingual views (English and French). Language dictionaries are managed centrally, and user preferences are saved via cookies.
*   **User Dashboard**: List of their trips in the form of elegant cards with visibility badges (Public/Private/Shared link).
*   **Trip Management & Editing**: Smooth form with drag & drop for GPX track uploads, and the ability to entirely delete a trip (with automatic cleanup of associated files and data).
*   **Micro-interactions**: Subtle animations on hover over timeline elements and map markers.

## 6. Deployment & Architecture
*   **Zero-Config Installation**: The project includes an automated `install.sh` script that handles folder creation (`data/`, `db/`), permission management, Composer dependency installation, and SQLite schema initialization.
*   **Dependency Management**: `composer.json` tracks dependencies like `lbuchs/webauthn` for secure and reproducible environments.

## 7. Possible Future Evolutions
*   **Historical Weather Overlay**: Integrate an API to display historical winds/currents corresponding to the dates and locations of the GPX track.
*   **GPX Export**: Offer visitors the possibility to download the raw GPX track if the user has made the trip public or shared it.

*(Note: For simplicity, photos will be managed via external links (e.g., Google Photos) added to the trip.)*
