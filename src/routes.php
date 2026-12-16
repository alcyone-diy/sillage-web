<?php
use App\Core\Csrf;
use App\Core\Router;
use App\Controllers\AdminController;
use App\Controllers\ApiAuthController;
use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\BoatController;
use App\Controllers\BoatEquipmentController;
use App\Controllers\BoatProvisionController;
use App\Controllers\InvitationController;
use App\Controllers\PageController;
use App\Controllers\PasskeyController;
use App\Controllers\ProfileController;
use App\Controllers\TripController;
use App\Services\UploadLimits;

$router = new Router();

// Must run before CSRF: a request over post_max_size arrives without its token
$router->addMiddleware(UploadLimits::middleware());

// Global CSRF protection for all web POST endpoints (stateless API / OAuth token routes exempted)
$router->addMiddleware(Csrf::middleware([
    'api/auth/token',
    'api/trips',
    'api/tracks/upload',
]));

// Public pages
$router->get('', [PageController::class, 'showHome']);
$router->get('home', [PageController::class, 'showHome']);
$router->get('about', [PageController::class, 'showAbout']);
$router->get('legal', [PageController::class, 'showLegal']);
$router->get('app', [PageController::class, 'showApp']);
$router->get('support', [PageController::class, 'redirectSupport']);
$router->post('api/reveal_email', [PageController::class, 'revealEmail']);

// Authentication
$router->get('login', [AuthController::class, 'showLogin']);
$router->post('login', [AuthController::class, 'handleLoginOrRegister']);
$router->post('auth/login', [AuthController::class, 'handleLogin']);
$router->post('auth/register', [AuthController::class, 'handleRegister']);
$router->post('logout', [AuthController::class, 'handleLogout']);

// Trips & Logbook
$router->get('dashboard', [TripController::class, 'showDashboard']);
$router->get('trip', [TripController::class, 'showTrip']);
$router->get('create_trip', [TripController::class, 'showCreateForm']);
$router->post('create_trip', [TripController::class, 'handleCreate']);
$router->get('edit_trip', [TripController::class, 'showEditForm']);
$router->post('edit_trip', [TripController::class, 'handleEdit']);
$router->post('delete_trip', [TripController::class, 'handleDeleteTrip']);
$router->post('leave_trip', [TripController::class, 'handleLeaveTrip']);
$router->post('delete_track', [TripController::class, 'handleDeleteTrack']);
$router->post('regenerate_token', [TripController::class, 'handleRegenerateToken']);
$router->get('download_gpx', [TripController::class, 'handleDownloadGpx']);
$router->get('api/track', [TripController::class, 'apiTrackData']);

// Boats & Co-ownership
$router->get('boats', [BoatController::class, 'showBoats']);
$router->get('boat', [BoatController::class, 'showBoat']);
$router->get('create_boat', [BoatController::class, 'showCreateForm']);
$router->post('create_boat', [BoatController::class, 'handleCreate']);
$router->get('edit_boat', [BoatController::class, 'showEditForm']);
$router->post('edit_boat', [BoatController::class, 'handleEdit']);
$router->post('delete_boat', [BoatController::class, 'handleDelete']);
$router->post('boat_add_coowner', [BoatController::class, 'handleAddCoowner']);
$router->post('boat_leave', [BoatController::class, 'handleLeaveBoat']);

// Invitations (boat co-ownership, trip crew): only the invitee accepts or declines,
// any current member of the boat / trip can cancel
$router->post('invitation_accept', [InvitationController::class, 'accept']);
$router->post('invitation_decline', [InvitationController::class, 'decline']);
$router->post('invitation_cancel', [InvitationController::class, 'cancel']);
$router->post('boat_link_trips', [BoatController::class, 'handleLinkExistingTrips']);

// Boat Equipment
$router->get('boat_equipment_create', [BoatEquipmentController::class, 'showCreateForm']);
$router->post('boat_equipment_create', [BoatEquipmentController::class, 'handleCreate']);
$router->get('boat_equipment_edit', [BoatEquipmentController::class, 'showEditForm']);
$router->post('boat_equipment_edit', [BoatEquipmentController::class, 'handleEdit']);
$router->post('boat_equipment_delete', [BoatEquipmentController::class, 'handleDelete']);

// Boat Provisions & Barcode Scanner
$router->get('boat_provision_create', [BoatProvisionController::class, 'showCreateForm']);
$router->post('boat_provision_create', [BoatProvisionController::class, 'handleCreate']);
$router->get('boat_provision_edit', [BoatProvisionController::class, 'showEditForm']);
$router->post('boat_provision_edit', [BoatProvisionController::class, 'handleEdit']);
$router->post('boat_provision_delete', [BoatProvisionController::class, 'handleDelete']);
$router->post('api/boat/provisions/adjust', [BoatProvisionController::class, 'apiAdjust']);
$router->post('api/boat/provisions/toggle_open', [BoatProvisionController::class, 'apiToggleOpen']);
$router->post('api/boat/provisions/set_level', [BoatProvisionController::class, 'apiSetLevel']);
$router->post('api/boat/provisions/set_expiry', [BoatProvisionController::class, 'apiSetExpiry']);
$router->post('api/boat/provisions/restore', [BoatProvisionController::class, 'apiRestore']);
$router->post('api/boat/provisions/create', [BoatProvisionController::class, 'apiQuickCreate']);
$router->post('api/boat/provisions/scan', [BoatProvisionController::class, 'apiScan']);
$router->get('api/boat/provisions/lookup', [BoatProvisionController::class, 'apiBarcodeLookup']);

// Profile, API Tokens & Passkeys
$router->get('profile', [ProfileController::class, 'showProfile']);
$router->post('profile', [ProfileController::class, 'updateProfile']);
$router->post('profile/delete', [ProfileController::class, 'deleteAccount']);
$router->post('api/token/create', [ProfileController::class, 'createApiToken']);
$router->post('api/token/delete', [ProfileController::class, 'deleteApiToken']);
$router->post('api/passkey/delete', [ProfileController::class, 'deletePasskey']);
$router->post('api/passkey/rename', [ProfileController::class, 'renamePasskey']);

$router->get('api/passkey/register/challenge', [PasskeyController::class, 'apiRegisterChallenge']);
$router->post('api/passkey/register/verify', [PasskeyController::class, 'apiRegisterVerify']);
$router->get('api/passkey/login/challenge', [PasskeyController::class, 'apiLoginChallenge']);
$router->post('api/passkey/login/verify', [PasskeyController::class, 'apiLoginVerify']);

// Admin
$router->get('admin', [AdminController::class, 'showAdmin']);
$router->post('admin/clear_error_log', [AdminController::class, 'clearErrorLog']);
$router->post('api/admin/recalculate_tracks', [AdminController::class, 'recalculateTracks']);

// Mobile / External JSON API
$router->get('api/auth/authorize', [ApiAuthController::class, 'showAuthorize']);
$router->post('api/auth/authorize', [ApiAuthController::class, 'handleAuthorize']);
$router->post('api/auth/token', [ApiAuthController::class, 'exchangeToken']);
$router->get('api/boats', [ApiController::class, 'listBoats']);
$router->get('api/trips', [ApiController::class, 'listTrips']);
$router->post('api/trips', [ApiController::class, 'createTrip']);
$router->post('api/tracks/upload', [ApiController::class, 'uploadTrack']);

return $router;
