# AADi Reminder System

<div align="center">

![PHP](https://img.shields.io/badge/PHP-8.4+-777BB4?style=for-the-badge&logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-Supabase-3ECF8E?style=for-the-badge&logo=supabase&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=for-the-badge&logo=bootstrap&logoColor=white)
![Microsoft Graph](https://img.shields.io/badge/Microsoft_Graph-API-0078D4?style=for-the-badge&logo=microsoft&logoColor=white)
![Render](https://img.shields.io/badge/Deployed-Render-46E3B7?style=for-the-badge&logo=render&logoColor=white)

**Automated membership renewal reminder system for AADi organization.**
Sends personalized, interval-based emails to members whose memberships are expiring — so no member ever lapses unnoticed.

</div>

---

## Table of Contents

- [Overview](#overview)
- [Features](#features)
- [Architecture](#architecture)
- [Request Flow](#request-flow)
- [Batch Send Flow](#batch-send-flow)
- [Interval Logic](#interval-logic)
- [Database Schema](#database-schema)
- [Tech Stack](#tech-stack)
- [Project Structure](#project-structure)
- [Setup & Installation](#setup--installation)
- [Environment Variables](#environment-variables)
- [Deployment (Render)](#deployment-render)
- [Cron Jobs](#cron-jobs)
- [API Endpoints](#api-endpoints)
- [Usage](#usage)
- [Security](#security)

---

## Overview

AADi Reminder System is a single-admin PHP web application that automates membership renewal emails. Admins manage members, configure email templates, and trigger reminder campaigns via a clean dashboard UI. A secure API cron endpoint enables fully automated daily email delivery without any manual intervention.

```
No member expiring unnoticed  →  Import CSV  →  Select All  →  Send  →  Done
                              OR
Cron hits /api/cron.php daily  →  Auto-sends to all due members  →  Done
```

---

## Features

| Feature | Description |
|---|---|
| 📋 Member Management | Add, edit, delete members manually or via CSV import |
| 🏅 Lifetime Members | Stored with NULL expiry, permanently excluded from all reminders |
| 📧 Interval Reminders | 5 configurable windows: 30d, 15d, 7d, 1d, expired |
| 🔁 Duplicate Prevention | Per-interval sent timestamps — each window fires only once |
| ✉️ Email Template CMS | Rich-text editor (Quill.js) with live preview |
| 🔗 Variable Substitution | `{{first_name}}`, `{{membership_id}}`, `{{days_remaining}}` etc. |
| 📊 Analytics Dashboard | Member stats, activity charts, membership status breakdown |
| 📡 Real-time Progress | SSE-based live progress bar during batch sends |
| ❌ Cancel Mid-Send | Cancel an in-progress campaign at any time |
| 🔕 Unsubscribe | HMAC-SHA256 secure unsubscribe links in every email |
| 📤 CSV Export | Export current filtered member list |
| 🔍 Advanced Filters | Search, status, expiry date, days range filters |
| 📬 Dual Mail Provider | Microsoft Graph API (primary) + Gmail SMTP (fallback) |
| 🔒 Login System | Pepper+bcrypt auth, CSRF, rate limiting (5 attempts / 15 min) |
| 🤖 Keep-Alive Cron | `/api/cron.php` — daily DB ping + internal keep-alive email |
| 🚀 Auto Reminder Cron | `/api/auto_remind.php` — automated daily member reminder sender (disabled by default) |
| 🏥 Health Check | `/api/health.php` — DB connectivity check for uptime monitoring |
| ☑️ Lifetime Eligibility | Track members eligible for upgrade to Lifetime plan |

---

## Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                        BROWSER (Admin)                          │
└─────────────────────┬───────────────────────────────────────────┘
                      │ HTTP Request
                      ▼
┌─────────────────────────────────────────────────────────────────┐
│              index.php  (Login — pepper+bcrypt+CSRF)            │
└──────────┬──────────────────────────────────────────────────────┘
           │ Session authenticated
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                     admin/*.php  (Entry Points)                 │
│                                                                 │
│   dashboard.php   templates.php   settings.php   logs.php      │
└──────────┬──────────────────────────────────────────────────────┘
           │ require_once
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                        includes/                                │
│                                                                 │
│   config.php ──► db.php (PDO/PostgreSQL)                       │
│       │                                                         │
│       └──► functions.php  (e, csrf, json_response, etc.)       │
│                                                                 │
│   header.php  (Auth Guard + HTML Head + Navbar)                │
│   sidebar.php (Navigation — collapses to icons by default)     │
│   footer.php  (Flash Messages + JS)                            │
└──────────┬──────────────────────────────────────────────────────┘
           │
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                          mail/                                  │
│                                                                 │
│   send_mail.php ──► GraphMailer.php  (MS Graph OAuth2)         │
│        │                                                        │
│        └──────────► PHPMailer SMTP   (Gmail fallback)          │
│                                                                 │
│   email_template.php  (build_member_email, fill_template)      │
└──────────┬──────────────────────────────────────────────────────┘
           │
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                    Supabase PostgreSQL                          │
│   (aws-1-ap-south-1 — shared AADi project)                     │
│                                                                 │
│   reminder_members    reminder_settings    reminder_logs        │
│   users                                                         │
└─────────────────────────────────────────────────────────────────┘
```

---

## Request Flow

```
Browser
  │
  ├─► GET  index.php  (Login page)
  │         └─ CSRF token generated → form rendered
  │
  ├─► POST index.php  (Login submit)
  │         ├─ CSRF verify
  │         ├─ Rate limit check (5 attempts / 15 min per IP)
  │         ├─ DB lookup → pepper + bcrypt verify
  │         └─ Session set → redirect to admin/dashboard.php
  │
  ├─► GET  admin/dashboard.php
  │         │
  │         ├─ 1. require_once header.php
  │         │       └─ config.php → db.php → session start → auth guard
  │         │
  │         ├─ 2. POST handlers (add/edit/delete/import/toggle)
  │         │
  │         ├─ 3. Data queries (stats, members, charts)
  │         │
  │         ├─ 4. HTML output (table, modals, charts)
  │         │
  │         └─ 5. require_once footer.php → flash toast → JS
  │
  ├─► GET  api/cron.php?secret=...  (Keep-alive cron — no session)
  │         ├─ Secret key validated
  │         ├─ DB queried (keep Supabase active)
  │         └─ One fixed email sent to internal address
  │
  └─► GET  api/auto_remind.php?secret=...  (Auto reminder cron — no session)
            ├─ Secret key validated
            ├─ auto_remind_enabled flag checked (exits if '0')
            ├─ All eligible members fetched from DB
            ├─ resolve_interval_key() per member
            ├─ Skip: Lifetime, unsubscribed, already sent, outside window
            ├─ Emails sent via Graph/SMTP
            └─ reminder_logs updated
```

---

## Batch Send Flow

```
Admin clicks "Send Reminders"
         │
         ▼
  dashboard.php (JS)
  startRenewalReminderCampaign([ids])
         │
         ▼ POST action=start
  send_member_batch.php
  └─ Loads member records from DB
  └─ Returns targets array
         │
         ▼ POST action=start_job
  send_member_batch.php
  └─ Generates job_id
  └─ Creates /tmp/aadi_job_<id>.json
  └─ exec() → cli/send_job.php (background)
         │
         ├──────────────────────────────────────────┐
         │                                          │
         ▼ POST action=sse_progress            cli/send_job.php
  send_member_batch.php                             │
  └─ Polls /tmp/aadi_job_<id>.json            foreach member:
  └─ Streams SSE events                        ├─ skip if unsubscribed
         │                                     ├─ skip if Lifetime plan
         ▼                                     ├─ skip if >30 days (outside window)
  Dashboard progress bar                       ├─ skip if interval already sent
  updates in real-time                         ├─ resolve_interval_key()
                                               ├─ build_member_email()
                                               ├─ send_mail() → Graph/SMTP
                                               └─ UPDATE reminder_*_sent timestamp
```

---

## Interval Logic

```
Today
  │
  ├──────────────────────────────────────────────────► Expiry Date
  │
  │   > 30 days     │  30d  │  15d  │  7d  │ 1d │ Expired
  │   (skip)        │  win  │  win  │  win │win │  win
  │
  └─ resolve_interval_key($valid_till) returns:
       null     → outside all windows → SKIP (no email sent)
       '30day'  → 30 days or less remaining
       '15day'  → 15 days or less remaining
       '7day'   → 7 days or less remaining
       '1day'   → 1 day or less remaining
       'expired'→ already expired (up to 5 days past)
```

**Deduplication:** Each interval column (`reminder_30day_sent`, `reminder_15day_sent`, etc.) stores the timestamp when that reminder was sent. Once filled, that interval is permanently skipped for the current membership cycle. Columns are cleared automatically when `membership_valid_till` changes (renewal detected).

**Lifetime Members:** Members with `membership_plan = 'Lifetime Membership'` have `membership_valid_till = NULL` and are skipped entirely before any interval logic runs.

---

## Interval Pills (Dashboard UI)

```
Member Row:  [ 30d ]  [ 15d ]  [ 7d ]  [ 1d ]  [ Exp ]

Pill States:
  ──────────────────────────────────────────────────
  Solid filled     = sent in a past window (auto-closed)
  Dashed filled    = sent, currently in this window
  Dashed pulsing   = DUE — not sent yet
  Empty outline    = not yet due
  Grey + disabled  = Lifetime member
```

---

## Database Schema

```sql
-- Members directory
CREATE TABLE reminder_members (
    id                    SERIAL PRIMARY KEY,
    member_name           VARCHAR(255) NOT NULL,
    membership_id         VARCHAR(100) NOT NULL UNIQUE,
    membership_valid_till DATE,                          -- NULL for Lifetime members
    email_address         VARCHAR(255) NOT NULL,
    phone_no              VARCHAR(20),
    membership_plan       VARCHAR(50) DEFAULT 'Annual Membership',
    eligible_for_lifetime BOOLEAN DEFAULT FALSE,
    unsubscribed          BOOLEAN DEFAULT FALSE,
    reminder_30day_sent   TIMESTAMPTZ,
    reminder_15day_sent   TIMESTAMPTZ,
    reminder_7day_sent    TIMESTAMPTZ,
    reminder_1day_sent    TIMESTAMPTZ,
    reminder_expired_sent TIMESTAMPTZ,
    last_reminder_send    TIMESTAMPTZ,
    created_at            TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP
);

-- Key-value settings store
CREATE TABLE reminder_settings (
    setting_key   VARCHAR(50) PRIMARY KEY,
    setting_value TEXT
);

-- Send history log
CREATE TABLE reminder_logs (
    id         SERIAL PRIMARY KEY,
    member_id  INTEGER REFERENCES reminder_members(id),
    interval   VARCHAR(20),
    status     VARCHAR(10),
    sent_at    TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    error_msg  TEXT
);

-- Shared admin users table (shared with AADi Mailer)
CREATE TABLE users (
    id             SERIAL PRIMARY KEY,
    username       VARCHAR(100) NOT NULL UNIQUE,
    password_hash  TEXT NOT NULL,
    last_login     TIMESTAMPTZ,
    created_at     TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP
);
```

**Settings Key Namespaces:**

| Prefix | Purpose |
|---|---|
| `tpl_` | Email template content, logo, social links, footer |
| `flag_` | Interval enable/disable toggles (`flag_30day`, `flag_15day` …) |
| `mail_`, `batch_` | Mail provider, sender name, batch size/delay |
| `auto_remind_enabled` | Master switch for automated daily sends (`'0'` = off, `'1'` = on) |

---

## Tech Stack

**Backend**
- PHP 8.4 (procedural, no framework)
- PostgreSQL via Supabase (PDO) — shared project on `aws-1-ap-south-1`
- PHPMailer 6.9 (Gmail SMTP fallback)

**Email Delivery**
- Microsoft Graph API — OAuth2 Client Credentials (primary)
- Gmail SMTP via PHPMailer (fallback)

**Frontend (CDN — no build step)**
- Bootstrap 5.3.2
- Font Awesome 6.4.2
- SweetAlert2 11
- Chart.js 4.4.1
- Quill.js 1.3.6

**Infrastructure**
- Deployed on Render (Docker, free tier) via `render.yaml`
- Supabase (hosted PostgreSQL, `aws-1-ap-south-1`)
- Background jobs via CLI PHP + `exec()`
- Job progress via temp JSON files + SSE polling
- Automated cron via cron.org + Render cron service

---

## Project Structure

```
Reminder System/
├── index.php                  # Login page (pepper+bcrypt+CSRF+rate limiting)
├── unsubscribe.php            # Unsubscribe handler (HMAC verified)
├── .env                       # Secrets (git-ignored)
├── .env.example               # Template for environment variables
├── composer.json
├── Dockerfile                 # Docker image for Render deployment
├── render.yaml                # Render web service + cron job config
├── migration.sql              # DB schema + settings seed (reference)
│
├── api/
│   ├── cron.php               # Keep-alive cron — DB ping + internal email only
│   ├── auto_remind.php        # Automated daily reminder sender (disabled by default)
│   ├── health.php             # Health check — DB status + member count
│   └── .htaccess              # Disable directory listing
│
├── admin/
│   ├── dashboard.php          # Members table, CSV import, send reminders
│   ├── templates.php          # Email template CMS (Quill editor)
│   ├── settings.php           # Mail provider config, branding, test email
│   ├── logs.php               # Mail log viewer
│   ├── send_member_batch.php  # AJAX + SSE endpoint for batch sends
│   └── logout.php
│
├── cli/
│   └── send_job.php           # Background worker — interval logic + sends
│
├── includes/
│   ├── config.php             # Bootstrap: env, DB, session, constants
│   ├── db.php                 # PDO connection factory
│   ├── functions.php          # e(), csrf, json_response, validate_email
│   ├── header.php             # Auth guard + HTML head + navbar
│   ├── sidebar.php            # Collapsible navigation sidebar (60px → 240px)
│   └── footer.php             # Flash messages + closing HTML
│
├── mail/
│   ├── GraphMailer.php        # MS Graph OAuth2 mailer + retry logic
│   ├── send_mail.php          # Provider router (Graph / SMTP)
│   └── email_template.php     # Template builder + variable substitution
│
└── assets/
    └── css/
        └── style.css          # Custom UI theme (Bootstrap 5 extension)
```

---

## Setup & Installation

### Prerequisites
- PHP 8.4+
- Composer
- PostgreSQL (or Supabase account)
- Microsoft 365 app registration (for Graph API) **or** Gmail App Password

### 1. Clone & Install

```bash
git clone https://github.com/your-org/aadi-reminder-system.git
cd "aadi-reminder-system"
composer install
```

### 2. Configure Environment

```bash
cp .env.example .env
# Edit .env with your credentials
```

### 3. Set Up Database

Run `migration.sql` in your Supabase SQL editor, or run the schema manually:

```sql
-- See migration.sql for full schema + settings seed
```

### 4. Create Admin Account

```bash
php setup_admin.php
# Or insert directly:
# INSERT INTO users (username, password_hash) VALUES ('admin', '<bcrypt_hash>');
```

### 5. Start Dev Server

```bash
bash start.sh
# Opens http://localhost:8000
```

### 6. Login

```
Username: admin
Password: (set during setup)
```

---

## Environment Variables

```env
# Database (Supabase — aws-1-ap-south-1)
DB_HOST=aws-1-ap-south-1.pooler.supabase.com
DB_PORT=5432
DB_NAME=postgres
DB_USER=postgres.<your-project-ref>
DB_PASS=<your-db-password>

# Microsoft Graph API (primary mailer)
GRAPH_TENANT_ID=<your-tenant-id>
GRAPH_CLIENT_ID=<your-client-id>
GRAPH_CLIENT_SECRET=<your-client-secret>
GRAPH_SENDER_EMAIL=noreply@yourdomain.org
GRAPH_SENDER_NAME=AADi Team

# App
APP_URL=https://your-render-app.onrender.com
APP_ENV=production
UNSUBSCRIBE_SALT=<your-random-salt-string>

# Auth
APP_PEPPER=<your-pepper-string>

# Cron API secret (used by cron.org / Render cron)
CRON_SECRET=<your-cron-secret>

# Gmail SMTP (optional fallback)
# GMAIL_USER=yourname@gmail.com
# GMAIL_APP_PASSWORD=xxxx xxxx xxxx xxxx
```

> After updating `.env` locally, also update the same variables in **Render → Environment tab** and save to trigger a redeploy.

---

## Deployment (Render)

The app is deployed on [Render](https://render.com) using Docker.

### First-time deploy
1. Push code to GitHub
2. Create a new **Web Service** on Render → connect your repo
3. Render auto-detects `render.yaml` and `Dockerfile`
4. Go to **Environment** tab → add all variables from `.env`
5. Deploy

### Update environment variables
1. Render Dashboard → your service → **Environment** tab
2. Update values → **Save Changes** → Render auto-redeploys

### Manual redeploy
```
Render Dashboard → your service → Manual Deploy → Deploy latest commit
```

---

## Cron Jobs

Three cron jobs keep the system running:

### 1. Keep-alive ping (every 5 minutes)
Prevents Render free tier from sleeping and keeps Supabase active.

| Setting | Value |
|---|---|
| URL | `https://your-app.onrender.com/api/health.php` |
| Schedule | `*/5 * * * *` |
| Method | GET |

### 2. Daily keep-alive email (once per day)
Sends one fixed internal email and queries the DB — keeps Supabase from pausing. No member emails sent.

| Setting | Value |
|---|---|
| URL | `https://your-app.onrender.com/api/cron.php?secret=YOUR_CRON_SECRET` |
| Schedule | `0 3 * * *` (9:00 AM IST) |
| Method | GET |

### 3. Automated daily member reminders (once per day) — disabled by default
Scans all members, resolves interval windows, sends due reminder emails. Respects all interval flags and batch settings. Each interval fires only once per membership cycle.

| Setting | Value |
|---|---|
| URL | `https://your-app.onrender.com/api/auto_remind.php?secret=YOUR_CRON_SECRET` |
| Schedule | `0 6 * * *` (11:30 AM IST) |
| Method | GET |

> **This job is OFF by default.** Add the URL to cron-job.org now, but it will return `"status": "skipped"` until you activate it.

**To activate** — run once in Supabase SQL editor:
```sql
UPDATE reminder_settings SET setting_value = '1' WHERE setting_key = 'auto_remind_enabled';
```

**To deactivate:**
```sql
UPDATE reminder_settings SET setting_value = '0' WHERE setting_key = 'auto_remind_enabled';
```

Set up all jobs at [cron-job.org](https://console.cron-job.org/dashboard). The `render.yaml` also includes a Render-native cron service as a backup.

---

## API Endpoints

### `GET /api/health.php`
No authentication required. Returns DB status and member count.

```json
{
  "status": "ok",
  "db": "connected",
  "db_error": null,
  "member_count": 342,
  "checked_at": "2026-01-15 09:00:01",
  "timezone": "Asia/Kolkata"
}
```

### `GET /api/cron.php?secret=YOUR_CRON_SECRET`
Requires `CRON_SECRET`. Queries the DB (keeps Supabase active) and sends one fixed keep-alive email. No member reminder emails triggered.

```json
{
  "status": "ok",
  "run_at": "15 Jan 2026, 09:00 AM",
  "db": "connected",
  "member_count": 342,
  "email_sent": true,
  "email_error": null
}
```

### `GET /api/auto_remind.php?secret=YOUR_CRON_SECRET`
Requires `CRON_SECRET`. Scans all eligible members and sends interval-based reminder emails. Returns `"skipped"` when `auto_remind_enabled = '0'`.

```json
{
  "status": "ok",
  "run_at": "15 Jan 2026, 12:00 PM",
  "total_members": 342,
  "sent": 12,
  "skipped": 298,
  "failed": 0,
  "results": [
    { "id": 5, "email": "doctor@example.com", "interval": "30day", "status": "sent" }
  ]
}
```

---

## Usage

### Daily Workflow (Manual)

```
1. Open dashboard
2. Check the member table — expiring members highlighted automatically
   - 🔴 Red row    = expired
   - 🟠 Orange row = ≤ 7 days
   - 🟡 Yellow row = ≤ 15 days
3. Select All (checkbox in header)
4. Click "Send Reminders"
5. Confirm → watch real-time progress bar
6. Done — each member only receives the email for their current window
```

### CSV Import Format

| Column | Required | Notes |
|---|---|---|
| Member Name | ✅ | Titles (Dr., Mr.) stripped for `{{first_name}}` |
| Membership ID | ✅ | Used as unique key for upsert |
| Membership Valid Till | ✅ | Accepts `YYYY-MM-DD`, `DD/MM/YYYY`, `DD-MM-YYYY` etc. |
| Email Address | ✅ | Validated before import |
| Phone No. | ❌ | Optional |
| Membership Plan | ❌ | `Annual Membership` or `Lifetime Membership` (defaults to Annual) |

### Email Template Variables

```
{{first_name}}      → First name (titles stripped)
{{full_name}}       → Full name with title
{{membership_id}}   → Membership ID
{{membership_plan}} → Annual or Lifetime
{{valid_till}}      → Expiry date formatted as "15 Aug, 2026"
{{days_remaining}}  → Days left as integer
{{phone_no}}        → Phone number or "—"
{{email}}           → Member email address
```

---

## Security

| Measure | Implementation |
|---|---|
| Login Auth | Pepper + bcrypt (cost 12) via `password_verify()` |
| CSRF Protection | `generate_csrf_token()` / `verify_csrf_token()` on every POST |
| Rate Limiting | 5 failed attempts per IP per 15 min — session-based |
| XSS Protection | `e()` wrapper (`htmlspecialchars`) on all output |
| SQL Injection | PDO prepared statements throughout |
| Cron Auth | `CRON_SECRET` key — `hash_equals()` comparison |
| Unsubscribe Tokens | HMAC-SHA256 signed with `UNSUBSCRIBE_SALT` |
| Credentials | Stored in `.env` (git-ignored), never hardcoded |
| Session Security | `httponly`, `use_only_cookies`, secure flag on HTTPS |
| CLI Guard | `send_job.php` exits if not invoked via CLI |
| Sort Injection | Sort columns whitelisted before use in queries |

---

## Mail Provider Setup

### Microsoft Graph API (Recommended)

1. Go to [Azure Portal](https://portal.azure.com) → App Registrations → New Registration
2. Add API Permission: `Mail.Send` (Application, not Delegated)
3. Grant admin consent
4. Create a Client Secret
5. Copy Tenant ID, Client ID, Client Secret → `.env` and Render Environment

### Gmail SMTP (Fallback)

1. Enable 2FA on your Google account
2. Go to [App Passwords](https://myaccount.google.com/apppasswords)
3. Generate a password for "Mail"
4. Set `GMAIL_USER` and `GMAIL_APP_PASSWORD` in `.env`
5. Switch provider to `gmail` in Mail Settings

---

<div align="center">

Built for **AADi** — Automated membership renewal, zero manual tracking.
Designed & Developed by [S-Sense Media](https://s-sensemedia.com)

</div>
