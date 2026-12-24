# Video LMS

A role-based learning management system for publishing courses, delivering video lessons, tracking student progress, and managing interactive assessments. It includes separate experiences for administrators, instructors, and students.

## Live preview

**Try the application:** [https://videolms.unaux.com/](https://videolms.unaux.com/)

The preview is a shared demo environment. Please do not enter personal, payment, or other sensitive information.

## Screenshots

The screenshots below are from the live demo.

### Public website

<p align="center">
  <img src="doc/screencapture-videolms-unaux-2026-12-23-14_22_43.png" width="48%" alt="Video LMS homepage">
  <img src="doc/screencapture-videolms-unaux-courses-2026-12-23-14_22_11.png" width="48%" alt="Public course catalog">
</p>
<p align="center">
  <img src="doc/screencapture-videolms-unaux-pricing-2026-12-23-14_23_13.png" width="48%" alt="Subscription pricing">
  <img src="doc/screencapture-videolms-unaux-wishlist-2026-12-23-14_23_00.png" width="48%" alt="Course wishlist">
</p>
<p align="center">
  <img src="doc/screencapture-videolms-unaux-verify-certificate-2026-12-23-14_23_24.png" width="48%" alt="Public certificate verification">
  <img src="doc/screencapture-videolms-unaux-contact-2026-12-23-14_23_35.png" width="48%" alt="Contact page">
</p>

### Administrator workspace

<p align="center">
  <img src="doc/screencapture-videolms-unaux-admin-dashboard-2026-12-23-14_25_42.png" width="48%" alt="Administrator dashboard">
  <img src="doc/screencapture-videolms-unaux-admin-courses-2026-12-23-14_25_58.png" width="48%" alt="Administrator course management">
</p>
<p align="center">
  <img src="doc/screencapture-videolms-unaux-admin-courses-286-edit-2026-12-23-14_26_16.png" width="48%" alt="Course editor">
  <img src="doc/screencapture-videolms-unaux-admin-questions-6751-edit-2026-12-23-14_26_54.png" width="48%" alt="Interactive question editor">
</p>
<p align="center">
  <img src="doc/screencapture-videolms-unaux-admin-security-face-settings-2026-12-23-14_28_00.png" width="48%" alt="Course face verification settings">
  <img src="doc/screencapture-videolms-unaux-admin-settings-2026-12-23-14_27_41.png" width="48%" alt="Administrator settings">
</p>

### Instructor workspace

<p align="center">
  <img src="doc/screencapture-videolms-unaux-instructor-dashboard-2026-12-23-14_29_27.png" width="48%" alt="Instructor dashboard">
  <img src="doc/screencapture-videolms-unaux-instructor-courses-2026-12-23-14_29_45.png" width="48%" alt="Instructor course management">
</p>
<p align="center">
  <img src="doc/screencapture-videolms-unaux-instructor-students-2026-12-23-14_29_57.png" width="48%" alt="Instructor student list">
</p>

### Student workspace

<p align="center">
  <img src="doc/screencapture-videolms-unaux-student-dashboard-2026-12-23-14_23_54.png" width="48%" alt="Student dashboard">
  <img src="doc/screencapture-videolms-unaux-student-learn-class-8-maths-algebra-class-8-maths-algebra-1-variables-and-terms-2026-12-23-14_24_17.png" width="48%" alt="Interactive video lesson">
</p>
<p align="center">
  <img src="doc/screencapture-videolms-unaux-student-profile-2026-12-23-14_25_02.png" width="48%" alt="Student profile and learning preferences">
</p>

## Demo accounts

Open the [preview](https://videolms.unaux.com/) and sign in with any account below. **The password is `Demo@123` for every account.**

| Role | Demo email |
| --- | --- |
| Administrator | `admin@demolms.test` |
| Instructor | `instructor1@demolms.test` |
| Instructor | `instructor2@demolms.test` |
| Student | `student1@demolms.test` |
| Student | `student2@demolms.test` |
| Student | `student3@demolms.test` |

These are public demo credentials, not private accounts. On your own deployment, change or remove demo users before inviting real users.

## What the project does

Video LMS brings the main learning workflow into one application:

1. Administrators configure the platform, manage users and course content, and review activity.
2. Instructors create lessons, questions, and courses, then submit courses for approval.
3. Students discover or enroll in courses, watch lessons, answer in-video questions, and track their learning progress.

### Main features

- **Role-based workspaces** for administrators, instructors, and students.
- **Course publishing workflow** with instructor drafts, admin review, approval, and publishing.
- **Video lessons** supporting YouTube, Vimeo, and direct MP4 URLs.
- **Interactive checkpoints** with multiple-choice, image-based, hotspot, puzzle, and drawing questions.
- **Progress tracking** for lessons and courses, including completion and certificate eligibility.
- **Course access and payments** through individual purchases, subscriptions, manual payment review, and supported payment gateways.
- **User management** with instructor approval, student enrollment, and profile management.
- **Certificates** with a public verification page.
- **Notifications**, optional browser push notifications, and contact form management.
- **Optional face verification** for courses, with student consent and review tools.
- **Learning accessibility preferences**, including locally available question narration.

Some features require additional setup, such as payment-provider credentials, HTTPS for browser push, or camera access and consent for face verification. See the documentation linked below.

## Technology

- PHP 8.3+
- MySQL 8+
- PDO for database access
- HTML, CSS, and JavaScript for the interface
- Apache with URL rewriting, or PHP's built-in development server

Required PHP extensions: `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `curl`, and `openssl`.

## Run locally

### 1. Get the code

```bash
git clone <your-repository-url>
cd <your-repository-folder>
```

### 2. Configure the application

Copy `.env.example` to `.env`, then set the values for your local environment. At minimum, configure:

```dotenv
APP_URL=http://localhost:8000
APP_DEBUG=false
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=video_lms
DB_USER=your_mysql_user
DB_PASS=your_mysql_password
```

Never commit `.env` or put real credentials in `.env.example`. The `.env` file is excluded by `.gitignore`.

### 3. Start the application

From the project root, run:

```bash
php -S localhost:8000 -t public public/router.php
```

Open [http://localhost:8000/install](http://localhost:8000/install) and follow the first-run installer. The installer initializes an empty database and seeds the demo content; it will not overwrite a database that already contains tables. The database user needs permission to create the database if it does not already exist.

After setup, sign in at [http://localhost:8000/login](http://localhost:8000/login). The demo accounts listed above are seeded during installation.

> **Media note:** Demo video availability depends on the media files and URLs configured for your environment. Use videos you have the right to host or embed.

## Codebase

| Path | Purpose |
| --- | --- |
| `app/Controllers/` | HTTP controllers grouped by public, admin, instructor, student, and shared features |
| `app/Services/` | Application logic for courses, lessons, payments, learning, notifications, and other features |
| `app/Middleware/` | Authentication, guest-only, and role-based access checks |
| `app/Helpers/` | Shared application helper functions |
| `core/` | Application foundation: routing, database access, sessions, environment loading, and CSRF protection |
| `routes/web.php` | Web and API route definitions |
| `views/` | Page templates and reusable interface components |
| `public/` | Web entry point and public assets; configure the web server to use this as its document root |
| `config/` | Application, database, payments, and face-verification configuration |
| `database/install.sql` | First-install database schema and demo seed data |
| `database/schema.sql` | Database schema |
| `database/migrations/` | Additive migrations for existing installations |
| `tests/` | Smoke tests for business logic and selected features |
| `docs/` | Feature-specific setup and operational documentation |

### Request flow

Requests enter through `public/index.php`, load the application bootstrap, and are dispatched using routes in `routes/web.php`. Controllers handle the request, services contain feature logic, the database layer uses PDO/MySQL, and views render HTML responses.

## Tests

Run the business-logic checks from the project root:

```bash
php tests/read_only_business_smoke.php
php tests/payment_gateways_smoke.php
```

Additional feature smoke tests are available in `tests/`. Some require PHP, MySQL, and/or a Bash-compatible shell; check each script before running it. The read-only business smoke test uses the configured database and is designed to roll back simulated changes.

## Configuration and guides

- [Payment setup and webhooks](docs/PAYMENTS.md)
- [Face verification setup and privacy notes](docs/FACE_VERIFICATION.md)
- [Database initialization](database/install.sql)
- [Project checklist](docs/CHECKLIST.md)

For an existing installation, use the relevant migration in `database/migrations/` before deploying code that depends on it. Back up the database before applying migrations.

## Before deploying

- Set `APP_DEBUG=false` and serve the site over HTTPS.
- Use a unique database user with only the permissions the application needs.
- Keep `.env`, payment credentials, and other secrets out of Git.
- Replace or disable the seeded demo accounts and change their shared password.
- Configure and verify payment-provider settings before accepting payments.
- Review upload storage, backups, privacy requirements, and applicable face-verification consent rules.

## Security and public repositories

This repository's demo credentials are intentionally public and must only be used with demo data. Do not reuse the demo password for real accounts. If a database or API credential was ever committed or shared, rotate it with the provider; deleting the value from the latest version alone does not remove it from Git history.

