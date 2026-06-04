# 🎭 Jamila — Entertainment Service Management Platform

> Connect clients with top-rated MCs, DJs, and performance groups across East Africa.

---

## 📋 Table of Contents

- [Features](#features)
- [Tech Stack](#tech-stack)
- [Project Structure](#project-structure)
- [Installation](#installation)
- [Configuration](#configuration)
- [User Roles](#user-roles)
- [API Reference](#api-reference)
- [Security](#security)

---

## ✨ Features

### For Clients

- Search and discover entertainment providers by category, city, price and date
- View detailed provider profiles with media galleries and packages
- Submit booking requests with event details
- Real-time messaging with providers per booking
- Track bookings through a full lifecycle (pending → confirmed → completed)
- Leave reviews and ratings after events
- Manage profile and account settings

### For Providers

- Create a rich professional profile with bio, specializations, media gallery
- Manage service packages with custom pricing
- Accept or decline booking requests
- Manage availability calendar (block dates, set available dates)
- Track earnings and view payment history
- Respond to client reviews
- Real-time messaging with clients

### For Admins

- Full platform dashboard with charts and KPIs
- User management (suspend, activate, delete)
- Provider approval workflow
- Booking oversight and management
- Revenue and analytics reports
- Platform settings (commission rate, deposit %, M-Pesa config)

---

## 🛠 Tech Stack

| Layer    | Technology                                     |
| -------- | ---------------------------------------------- |
| Backend  | PHP 8.0+ (procedural + PDO)                    |
| Database | MySQL 8.0+ / MariaDB 10.6+                     |
| Frontend | HTML5, CSS3 (custom design system), Vanilla JS |
| Icons    | Font Awesome 6.5                               |
| Charts   | Chart.js 4.4                                   |
| Fonts    | Google Fonts — Inter                           |
| Payments | M-Pesa (Safaricom Daraja API — configurable)   |

---

## 📂 Project Structure

```
jamila/
├── admin/                  # Admin panel pages
│   ├── dashboard.php
│   ├── users.php
│   ├── bookings.php
│   ├── providers.php
│   ├── reports.php
│   └── settings.php
├── api/                    # JSON API endpoints
│   ├── bookings.php
│   ├── messages.php
│   ├── notifications.php
│   ├── reviews.php
│   ├── search.php
│   └── upload.php
├── assets/
│   ├── css/
│   │   ├── style.css       # Main design system
│   │   └── dashboard.css   # Dashboard-specific styles
│   └── js/
│       └── main.js         # UI interactions
├── auth/
│   ├── login.php
│   ├── register.php
│   ├── logout.php
│   └── forgot-password.php
├── client/                 # Client-facing pages
│   ├── dashboard.php
│   ├── search.php
│   ├── provider-profile.php
│   ├── booking-request.php
│   ├── booking-detail.php
│   ├── my-bookings.php
│   ├── messages.php
│   ├── profile.php
│   └── review.php
├── config/
│   ├── config.php          # App constants & settings
│   └── database.php        # PDO singleton class
├── database/
│   └── schema.sql          # Full DB schema
├── includes/
│   ├── functions.php       # Helper functions
│   ├── header.php          # Layout header (public + dashboard)
│   └── footer.php          # Layout footer
├── provider/               # Provider pages
│   ├── dashboard.php
│   ├── profile-setup.php
│   ├── availability.php
│   ├── bookings.php
│   ├── booking-detail.php
│   ├── earnings.php
│   └── messages.php
├── uploads/                # User-uploaded files (auto-created)
│   ├── avatars/
│   ├── covers/
│   └── media/
├── index.php               # Landing page
├── setup.php               # Installation wizard (delete after use)
└── README.md
```

---

## 🚀 Installation

### Requirements

| Requirement        | Minimum Version |
| ------------------ | --------------- |
| PHP                | 8.0             |
| MySQL / MariaDB    | 8.0 / 10.6      |
| PDO + PDO_MySQL    | enabled         |
| GD extension       | enabled         |
| fileinfo extension | enabled         |
| mbstring           | enabled         |

### Quick Install (Wizard)

1. Upload the project to your web server
2. Navigate to `http://yourdomain.com/setup.php`
3. Follow the 4-step installation wizard
4. **Delete `setup.php` after installation**

### Manual Install

```bash
# 1. Clone / copy files to your web root
cp -r jamila/ /var/www/html/

# 2. Create MySQL database
mysql -u root -p -e "CREATE DATABASE jamila_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 3. Import schema
mysql -u root -p jamila_db < database/schema.sql

# 4. Set permissions
chmod 775 uploads/ uploads/avatars/ uploads/covers/ uploads/media/
```

---

## ⚙️ Configuration

Edit `config/config.php`:

```php
// Application
define('APP_URL',  'https://yourdomain.com');
define('APP_NAME', 'Jamila');

// Database
define('DB_HOST', 'localhost');
define('DB_NAME', 'jamila_db');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');

// Platform
define('COMMISSION_RATE', 0.10); // 10% platform commission
define('CURRENCY',        'KES');
define('TIMEZONE',        'Africa/Dar_es_Salaam');
```

---

## 👥 User Roles

| Role       | Access                                            |
| ---------- | ------------------------------------------------- |
| `client`   | Search, book, message providers, leave reviews    |
| `provider` | Manage profile, accept bookings, set availability |
| `admin`    | Full platform management, approvals, reports      |

### Default Admin URL

```
/admin/dashboard.php
```

---

## 🔌 API Reference

All endpoints return JSON. Authentication via session cookie.

### Search Providers

```
GET /api/search.php?q=MC&city=Dar es Salaam&category=mc&date=2025-12-25&sort=rating
```

### Notifications

```
GET /api/notifications.php?action=list&limit=15
GET /api/notifications.php?action=mark_read&id=42
GET /api/notifications.php?action=count
```

### Messages

```
GET  /api/messages.php?action=list&booking_id=10&since=2025-01-01T12:00:00
POST /api/messages.php  body: { booking_id, message }
```

### Bookings

```
GET  /api/bookings.php?action=list&status=pending
GET  /api/bookings.php?action=get&id=5
POST /api/bookings.php  body: { action: "cancel", booking_id: 5, reason: "" }
```

### Reviews

```
GET  /api/reviews.php?provider_id=3&page=1
POST /api/reviews.php  body: { booking_id, overall_rating, comment }
PUT  /api/reviews.php  body: { review_id, response }
```

### File Upload

```
POST /api/upload.php  multipart: file, type (avatar|cover|media), title
```

---

## 🔐 Security

- **CSRF protection** on all POST forms via token validation
- **Password hashing** with `bcrypt` (cost 12)
- **PDO prepared statements** — no raw SQL interpolation
- **Input sanitization** via `htmlspecialchars()` on all output
- **Role-based access control** enforced on every protected page
- **File upload validation** — MIME type + extension whitelisting
- **Session security** — `HttpOnly`, `SameSite=Strict` cookies
- **SQL injection** prevention via parameterized queries throughout

---

## 📱 Responsive Design

The platform is fully responsive with breakpoints at:

- **Mobile**: < 640px
- **Tablet**: 640px – 1024px
- **Desktop**: > 1024px

---

## 📄 License

MIT License — © 2025 Jamila Platform

---

_Built with ❤️ for the East African entertainment industry_
