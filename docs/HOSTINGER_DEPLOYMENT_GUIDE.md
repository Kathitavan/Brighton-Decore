# Brighton Decor — Hostinger Deployment, API, SMTP, Security & SEO Guide

## 1. Hostinger Premium Shared Hosting Structure

Upload the contents of `hostinger-deploy/` to your Hostinger domain root (`/home/uXXXXXXXXX/domains/your-domain.com/`):

```text
domains/your-domain.com/
├── brighton_private/          <-- OUTSIDE public_html (never directly web-accessible)
│   ├── .env                   <-- Copy from .env.example and enter live secrets
│   ├── .htaccess              <-- Defense-in-depth deny rule
│   ├── config/
│   │   ├── env.php
│   │   └── config.php
│   ├── src/
│   │   ├── ApiHandlers.php
│   │   ├── Database.php
│   │   ├── Logger.php
│   │   ├── Mailer.php
│   │   ├── Repository.php
│   │   └── Security.php
│   │   └── Validator.php
│   ├── storage/
│   │   └── logs/              <-- Mail, DB, security, and app error logs
│   └── vendor/
│       ├── autoload.php
│       └── phpmailer/         <-- Bundled PHPMailer v7.4.1 (no Composer CLI required)
└── public_html/               <-- Web root
    ├── .htaccess              <-- HTTPS redirect, React SPA routing, /api/ exclusion, security headers
    ├── index.html
    ├── favicon.png
    ├── robots.txt
    ├── sitemap.xml
    ├── assets/                <-- Compiled JS, CSS, images, videos
    └── api/
        ├── .htaccess          <-- Extensionless API mapping & sensitive extension protection
        ├── bootstrap.php
        ├── csrf-token.php
        ├── appointments.php
        ├── contact.php
        ├── lead.php
        └── health.php
```

---

## 2. Step-by-Step Hostinger Setup Guide

### Step A: Verify PHP Version
1. Log in to **Hostinger hPanel** → **Advanced** → **PHP Configuration**.
2. Ensure **PHP 8.2** (or 8.3) is selected and extensions `pdo_mysql`, `openssl`, `mbstring`, `json` are enabled (enabled by default on Hostinger).

### Step B: Create MySQL Database & Import Schema
1. In **hPanel** → **Databases** → **Management**, create a new MySQL database and user with a strong password.
2. Open **phpMyAdmin** for the newly created database.
3. Click **Import**, select `database/schema.sql`, and click **Go**.
4. Verify that `appointments`, `contact_messages`, and `api_rate_limits` tables are created.

### Step C: Configure Hostinger SMTP Email Account
1. In **hPanel** → **Emails** → create an email account (e.g., `noreply@yourdomain.com` or `info@yourdomain.com`).
2. Check **Connect Apps & Devices** in Hostinger Email settings:
   - **SMTP Host**: `smtp.hostinger.com`
   - **SMTP Port**: `465` (`SMTP_ENCRYPTION=ssl`) or `587` (`SMTP_ENCRYPTION=tls`)
   - **SMTP Username**: your full Hostinger email address
   - **SMTP Password**: your email account password (must match `SMTP_USERNAME` on Hostinger to pass SPF/DKIM alignment!)
3. Set `SMTP_FROM_EMAIL` to the exact same Hostinger mailbox as `SMTP_USERNAME`, and set `ADMIN_EMAIL` to the owner's receiving inbox (e.g., `Shoieb@brightondecor.co`).

### Step D: Upload Files & Configure `.env`
1. Upload `hostinger-deploy/brighton_private/` into `/home/uXXXXXXXXX/domains/your-domain.com/brighton_private/`.
2. Copy `brighton_private/.env.example` to `brighton_private/.env` and fill in:
   - `APP_URL`: your current Hostinger temporary URL or permanent domain (`https://...`)
   - `ALLOWED_ORIGINS`: comma-separated exact domain(s) without trailing slash
   - `CSRF_SECRET`: a unique 64-character random hex string
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM_EMAIL`, `ADMIN_EMAIL`
3. Upload the contents of `hostinger-deploy/public_html/` into `/home/uXXXXXXXXX/domains/your-domain.com/public_html/` (confirm hidden `.htaccess` files are uploaded!).

### Step E: Smoke Tests on Live Hostinger Server
1. Open `https://your-domain.com/api/health?check=db` → Expect JSON `{ "status": "ok", "php": "8.2", "database": "connected" }`.
2. Open `https://your-domain.com/contact` and refresh the browser (Ctrl+F5) → Verify Apache serves the React route cleanly (not 404).
3. Submit a test Appointment Booking (future date) and a test General Enquiry → Verify:
   - `201 Created` JSON with Reference ID (`BD-...` / `ENQ-...`).
   - Row appears in `appointments` / `contact_messages` inside phpMyAdmin.
   - Admin email and Customer acknowledgement email arrive via Hostinger SMTP.
4. When connecting the permanent domain later: update `APP_URL`, `ALLOWED_ORIGINS` in `brighton_private/.env`, and update `robots.txt` / `sitemap.xml` / `index.html` canonical URL if migrating off `brightondecor.co` or temporary hostname.

---

## 3. REST API Documentation

All endpoints are same-origin under `/api/` and return `application/json`.

### `GET /api/health`
- Returns API health (`status`, `php`, `timestamp`). Append `?check=db` to verify MySQL PDO connectivity safely without exposing credentials.

### `GET /api/csrf-token`
- Issues an HMAC-SHA256 signed CSRF token (`{ "success": true, "csrfToken": "..." }`) and sets an `HttpOnly`, `SameSite=Lax` cookie (`bd_csrf_sid`).

### `POST /api/appointments`
- **Headers**: `Content-Type: application/json`, `X-CSRF-Token: <token>`
- **Body**:
  - `name` (string, 2–100 chars, required)
  - `email` (valid email, required)
  - `phone` (string, 7–15 digits, required)
  - `preferredDate` (`YYYY-MM-DD`, today or future <= 365 days, required)
  - `preferredTime` (enum window string, required)
  - `serviceName` / `service` (string, optional, defaults to `'Free Site Measurement'`)
  - `propertyAddress` (string <= 255 chars, optional)
  - `message` (string <= 2500 chars, optional)
  - `roomLook`, `screenshotBase64` (optional for 3D Studio leads)
  - `website` (honeypot, must remain empty)
- **Responses**: `201` created (`status: "pending_confirmation"`), `400` malformed JSON, `403` CSRF/origin error, `409` duplicate booking within window, `422` field validation errors, `429` rate limit exceeded, `503` DB unavailable.

### `POST /api/contact`
- **Headers**: `Content-Type: application/json`, `X-CSRF-Token: <token>`
- **Body**:
  - `type` (`general` | `quote` | `team` | `3d_studio`)
  - `name` (required), `email` (required), `phone` (optional, validated if provided)
  - `subject` (3–180 chars, required), `message` (>= 10 chars, required)
  - `service`, `productId`, `productName`, `roomLook`, `screenshotBase64` (optional context)
  - `website` (honeypot, must remain empty)
- **Responses**: `201` created, `403`, `409`, `422`, `429`, `503`.

### `POST /api/lead`
- Backward-compatible unified endpoint dispatching `measurement`/`consultation` to `handleAppointment` and `general`/`quote`/`team`/`3d_studio` to `handleContact`.
