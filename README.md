# St. Benedict's Early Years British Academy

Official school website, online admissions system, and multi-role school management portal for **St. Benedict's Early Years British Academy**, New G.R.A. Trans-Ekulu, Enugu, Nigeria.

Built with **PHP 8 + MySQL/MariaDB** (zero framework and zero Composer dependencies) for fast, reliable deployment on standard cPanel / LAMP hosting.

- **Live Website:** https://stbenedictsacademy.com
- **Motto:** *Christo Duce, Simul Crescimus — Guided by Christ, Growing Together*
- **Academic Session:** 2026/2027

---

## Key Features

### 1. Public Website & Online Admissions
- **Dynamic Landing Page:** Hero playground photo slider, Six Pillars, DRTIM Core Values, Our Story, News & Events, Gallery, FAQ, and Privacy Notice — editable directly from the Admin CMS.
- **Official 2026/2027 Online Admission Form (`/public/apply` & `/public/admissions`):**
  - 1-to-1 digital match of the school's official Admission Form (Class Applying For, Child's Personal Information with auto-calculated Age, Dynamic Nigerian 37 States → 774 LGAs dropdown, Father's / Mother's / Guardian's Details, Previous School, Medical Condition & Allergies, Emergency Contact, Documents Submitted, and Parent/Guardian's Declaration).
  - **Mandatory 11-digit Parent / Guardian NIN** and **strict 11-digit phone number validation**.
  - **Optional** Student Passport Photograph and Parent / Guardian Photograph uploads.
  - Sequential private document uploader (stored outside the public web root).
  - Flexible form fee payment (**₦2,000**) via Paystack Online, Bank Transfer, or Pay at School with printable **Official Admission Application Slip / Receipt**.
- **School Assistant Chatbot & Direct WhatsApp Support:** Interactive school assistant powered by live database records plus a floating **Chat on WhatsApp** button.
- **Branded Social Sharing:** Dedicated square school crest Open Graph preview (`assets/images/school-logo-share.jpg`) for WhatsApp, Facebook, and X/Twitter links.

### 2. Multi-Role Management Portals (7 Roles)
| Role | Portal Directory | Scope |
|---|---|---|
| **Super Administrator** (`super_admin`) | `/admin/` | Full system, security, roles, finance, payroll, CMS, audit logs |
| **Administrator** (`admin`) | `/admin/` | Full school operations, admissions, fees, staff, academics, CMS |
| **Head Teacher** (`head_teacher`) | `/admin/` | Academic leadership, students, classes, subjects, results approval, attendance, staff oversight |
| **Supervisor** (`supervisor`) | `/admin/` | Academic supervision, classes, timetables, attendance, exams, student records |
| **Teacher** (`teacher`) | `/teacher/` | Assigned classes, attendance marking, continuous assessment & exam score entry, assignments |
| **Parent** (`parent`) | `/parent/` | Children's performance, attendance, fee schedule & partial payments, printable receipts, End-of-Term Report Sheet |
| **Student** (`student`) | `/student/` | Results (fee-cleared), attendance, assignments, timetable, messages |

### 3. Academics, Official Subjects & Report Sheets
- **Official Classes:** Day Care, Pre-Nursery, Nursery 1–2, Primary 1–6.
- **13 Official Curriculum Subjects (Backend-Managed):** English Language, Mathematics, Igbo, Colouring, Verbal Reasoning, Quantitative Reasoning, Christian Religious Knowledge, Basic Science & Technology, Civic Education, Rhymes, Computer Science, Cultural/Creative Arts, and Social Studies.
- **Official End-of-Term Report Sheet (`includes/report_card.php`):**
  - Printable layout matching the academy's physical report sheet (1st Assessment 20%, 2nd Assessment 20%, End-of-Term Exam 60%, Total 100%, Class Average, Subject Position, Pass/Fail, 5-point Affective & Psychomotor Traits, Class Position, Teacher & Headmistress Comments, Next Term Begins Date).
  - **Strict Fee-Clearance Gate:** Parents are notified when their child's Report Sheet is ready, but printing/viewing results is locked until all outstanding class fees for the session are cleared.

### 4. Fees, Partial Payments & Payroll
- **Official Fee Schedule (₦131,000 Sub-Total):**
  - **Admission & Term Fees (₦63,000):** Form (₦2,000), Registration Fee (₦10,000), Tuition Fee (₦45,000), Development Fee (₦2,000), PTA Levy (₦2,000), Exam Fee (₦2,000).
  - **Pupils' Needs (₦68,000):** Uniform (₦10,000), 1 Pair of Stocking (₦1,500), 1 P.E. Uniform (₦9,000), 1 Friday Wear (₦5,000), 1 Outing Polo (₦5,000), 1 Tie (₦1,500), Textbooks / Writing Materials (₦36,000).
- **Class-Based Selective & Partial Payments:** On `admin/new-admission` and `parent/fees`, parents can pay selected fee items upfront while unpaid balances remain tracked as outstanding debt.
- **Staff Payroll & Finance:** Salary management, salary reports, income & expense tracking, fee reminders, and fee deletion audit logs.

### 5. Security Posture
- **Authentication & Access Control:** bcrypt password hashing, per-account lockout & per-IP login throttling, optional TOTP 2FA, mandatory first-login password change, strict role hierarchy (`Security::requireRole()`), and portal isolation (logged-in users cannot navigate to public landing pages via URL edits without logging out).
- **Web & Data Security:** CSRF token protection on all state-changing forms/APIs, PDO prepared statements everywhere, HTML output escaping (`e()`), Cloudflare Turnstile bot protection on public forms/login, CSP with per-request nonces, self-hosted assets (zero third-party CDNs), validated file uploads stored in private directories, and full audit logging.

---

## Project Structure

```text
st-benedicts-academy/
├── admin/              # Admin, Super Admin, Head Teacher & Supervisor portal pages
├── api/                # JSON API endpoints (auth, chatbot, payments, results, etc.)
├── assets/             # Self-hosted CSS, JS, images, fonts, FontAwesome, DataTables, Chart.js
├── config/             # App config, database PDO wrapper, security helpers, local.php (gitignored)
├── docs/               # Architecture & API reference docs
├── includes/           # Shared layout, header/footer, auth, report card, fee & application helpers
├── parent/             # Parent portal pages
├── public/             # Public website pages (apply, admissions, about, contact, gallery, receipts)
├── scripts/            # CLI migration, backup, restore, and retention scripts
├── sql/                # Base MySQL schema (database.sql)
├── student/            # Student portal pages
├── teacher/            # Teacher portal pages
├── tests/              # Automated unit, role/security, chatbot, and E2E test suites
├── deploy.sh           # Production cPanel deployment & permission sync script
├── index.php           # Public landing page (with authenticated portal redirect)
└── login.php           # Unified multi-role login with Turnstile & 2FA
```

---

## Local Development Setup

### Requirements
- **PHP 8.1+** with extensions: `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `openssl`
- **MySQL 5.7+ / MariaDB 10.3+**

### Quick Start
```bash
# 1. Create the database and import base schema
mysql -u root -e "CREATE DATABASE st_benedicts_academy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root st_benedicts_academy < sql/database.sql

# 2. Configure local environment credentials (optional; defaults to XAMPP local DB)
# Create config/local.php with DB_HOST, DB_NAME, DB_USER, DB_PASS, ENVIRONMENT

# 3. Run migrations & optional demo seed
php scripts/migrate.php
php tests/seed.php

# 4. Start local PHP server (or use XAMPP Apache)
php -S 127.0.0.1:8080 router.php
```

---

## Production Deployment (cPanel / SSH)

1. Ensure `~/public_html/config/local.php` is configured on the server with production database credentials, `ENVIRONMENT = 'production'`, and Cloudflare Turnstile keys.
2. Pull the latest `main` branch and run `deploy.sh` (which syncs files to `public_html`, runs `scripts/migrate.php`, preserves `local.php` and uploads, and restores `755`/`644` permissions):

```bash
cd ~/repositories/st-benedicts-academy && git pull origin main && bash deploy.sh
```

See [DEPLOYMENT.md](DEPLOYMENT.md) for cron jobs, backups, SMTP setup, and recovery procedures.

---

## Automated Testing

```bash
php tests/roles_test.php      # 340+ role, RBAC, admission form, fee gate & security posture checks
php tests/unit_test.php       # 44 core unit tests (security, helpers, grading, validation)
php tests/chatbot_test.php    # School Assistant chatbot tests
```

---

## Additional Documentation

| File | Description |
|---|---|
| [DEPLOYMENT.md](DEPLOYMENT.md) | Production install, upgrades, cron jobs, backups, monitoring |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | System structure, request lifecycle, security model, CMS |
| [docs/API.md](docs/API.md) | JSON API endpoints reference |
| [SECURITY.md](SECURITY.md) | Security checklist & vulnerability reporting |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Coding conventions and contribution guidelines |
