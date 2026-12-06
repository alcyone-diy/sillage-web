# Design Document: Sillage (iOS) ↔ Sillage (Web) Integration

This document describes the architecture and server-side (Sillage Web) developments needed to allow the Sillage iOS app to synchronize, upload GPX tracks, and communicate with the backend.

## 1. Overview
The goal is to evolve Sillage Web, currently a monolithic website, into a **proper API** capable of communicating with a native mobile application.
The iOS application should be able to:
- Authenticate securely.
- Upload a GPX track recorded at sea, automatically or manually.
- Retrieve the list of existing tracks.

---

## 2. Authentication (The Main Piece)

The website currently uses **Passkeys** for authentication. This works great on the web, while mobile integration requires some design consideration.

### Option A: API Tokens (Classic & Simple)
Create an access token system (API Keys or JWT).
- The user logs in on the iOS app (with a password or passkey).
- The server returns a `Bearer Token` valid for several months.
- The iOS app sends this token in HTTP headers for every request.
- **Server-side complexity**: Low/Medium (creating an `api_tokens` table).

### Option B: Native iOS Passkeys (Modern & Complex)
Apple supports native Passkeys (via `ASAuthorizationPlatformPublicKeyCredentialProvider`). Users can log in on the iOS app with Face ID, just like on the web.
- Requires hosting an `apple-app-site-association` (AASA) file on the web domain to link the iOS app to the Sillage domain.
- **Server-side complexity**: Medium (configuring the AASA file and adapting challenge/verify routes to return strict JSON without redirects).
- **iOS-side complexity**: High (Apple entitlements configuration).

> [!RECOMMENDATION]
> Configure the **AASA** file to enable Passkey authentication on iOS, then issue a persistent **API Token** to the iOS app to simplify background GPX uploads (when connectivity returns near the coast).

---

## 3. New API Endpoints to Create

Dedicated routes (e.g. `/api/v1/...`) that return **JSON only** (no HTML views) should be created.

### A. Upload Endpoint (`POST /api/v1/trips/upload`)
- **Role**: Receive a `.gpx` file from the iOS app.
- **Payload**: `multipart/form-data` containing the `.gpx` file, the trip title, and visibility (public/private).
- **Logic**: Verify the token, parse the GPX (as already done on the web via `TripController`), save to the SQLite database, and store the file.
- **Complexity**: Medium (~80% of existing code in `TripController::handleCreate` can be reused).

### B. Sync Endpoint (`GET /api/v1/trips`)
- **Role**: Return the list of trips in JSON format so the iOS app can display history.
- **Complexity**: Low (simple `SELECT` with JSON formatting).

### C. Download Endpoint (`GET /api/v1/trips/{id}/gpx`)
- **Role**: Allow the iOS app to download an existing GPX track to display it on its own native map (MapKit).
- **Complexity**: Low.

---

## 4. Database Changes

No major database overhaul is required—only a few minor additions:
1. **`api_tokens` table**: To manage persistent sessions for the iOS app.
2. **`trips` table (Optional)**: Add a `source VARCHAR` column (e.g. `"web"` or `"ios"`) to identify where a track originated.

---

## 5. Overall Complexity Summary

| Task | Backend Complexity | Estimated Effort |
|------|-------------------|------------------|
| AASA (Apple App Site Association) setup | Low | Quick |
| API Authentication (Tokens) | Medium | 1 session |
| GPX Upload Endpoint (API) | Low (existing code) | Quick |
| Listing/Download Endpoints | Low | Quick |
| **Total** | **Medium** | **Very doable** |

## Suggested Next Steps:
1. Validate this architecture (API Tokens vs Passkey login on iOS).
2. Create the `apple-app-site-association` file at the root of `public/`.
3. Create a dedicated `ApiController` to separate Web logic from Mobile logic.
