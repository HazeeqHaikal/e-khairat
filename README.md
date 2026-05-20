# e-Khairat — Sistem Pengurusan Khairat Kematian

> Final Year Project (FYP) — Universiti Teknologi MARA (UiTM)
> Developed by **Zahir Zainal** | Optimised for showcase by **Hazeeq Haikal**

A web-based funeral benefit management system built for **Masjid Shuhada, Felda Bersia**. Members pay monthly dues (RM10/month) into a collective fund, disbursed as financial assistance (RM3,000) when a member or their dependent passes away.

![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-9.x-4479A1?logo=mysql&logoColor=white)
![Apache](https://img.shields.io/badge/Apache-2.4-D22128?logo=apache&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green)

---

## Features

### Member (Ahli)
- Register and manage profile with beneficiary (waris) info
- Pay monthly dues (RM10/month) and registration fee (RM20 one-time)
- Submit death benefit claims (tuntutan kematian)
- View payment history and outstanding balance
- Receive automated payment reminders and claim status notifications

### Admin
- Manage members — activate, deactivate, view profiles
- Verify and approve payments (QR DuitNow, cash, bank transfer, e-wallet)
- Review and approve/reject death benefit claims
- Record and announce deaths (hebahkan kematian)
- Generate PDF letters and reports
- View analytics dashboard (collections, registrations, deaths by month/year)
- Audit trail of all system actions

---

## User Roles

| Role | Description |
|------|-------------|
| **Admin** | Full system access — member management, payment verification, claims approval, reporting |
| **Ketua Admin** | Super-admin with elevated privileges |
| **Ahli (Member)** | Self-service — payments, claims, profile, notifications |

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Backend | PHP 7+/8.x (procedural) |
| Database | MySQL 9.x (InnoDB) |
| Frontend | HTML5, CSS3, vanilla JS |
| Icons | Font Awesome 6 |
| Fonts | Google Fonts (Poppins) |
| Auth | Session-based with SHA-256 password hashing |
| Server | Apache + PHP-FPM |

---

## Database

**Database name**: `khairat`

| Table | Purpose |
|-------|---------|
| `users` | All user accounts |
| `ahli` | Extended member profiles |
| `waris` | Beneficiary info |
| `bayaran` | Monthly dues payments |
| `pembayaran` | Registration fee payments |
| `kematian` | Death records |
| `tuntutan` | Claim submissions |
| `berita_terkini` | Published death announcements |
| `notifikasi` | In-system notifications |
| `log_aktiviti` | Audit trail |
| `rumah_felda` | FELDA house directory with GPS |
| `system_settings` | System configuration |
| `sms_log` / `whatsapp_log` | Message logs |

---

## Key Business Rules

- Members must be **Aktif** status, have paid the registration fee, and at least 1 month's dues to be eligible for claims
- Cash payments generate a 3-day expiry verification code
- Approved claims automatically create a death record
- Automated notifications are sent at the start, mid, and end of each month for payment reminders
- All admin actions are logged with timestamp and IP address

---

## Getting Started

### 1. Clone the repository

```bash
git clone https://github.com/your-username/e-khairat.git
cd e-khairat
```

### 2. Set up credentials

```bash
cp config.example.php config.php
cp CREDENTIALS.example.md CREDENTIALS.md
```

Edit `config.php` with your MySQL credentials. Edit `CREDENTIALS.md` with your local login details.

### 3. Create the database

```bash
mysql -u root -p -e "CREATE DATABASE khairat;"
mysql -u root -p khairat < sql/scheme.sql
```

### 4. Start the server

Follow the platform-specific steps below.

---

## Local Setup

### macOS (Apache built-in)

**Requirements:** macOS with built-in Apache, PHP, MySQL

1. Clone or copy the project to `/Library/WebServer/Documents/fyp`
2. Import the database schema:
   ```bash
   mysql -u root -p khairat < sql/scheme.sql
   ```
3. Configure DB credentials in `config.php` (see `CREDENTIALS.md`)
4. Add a virtual host entry in `/etc/apache2/extra/httpd-vhosts.conf`:
   ```apache
   <VirtualHost *:8080>
       ServerName khairat.local
       DocumentRoot "/Library/WebServer/Documents/fyp"
   </VirtualHost>
   ```
5. Add `127.0.0.1 khairat.local` to `/etc/hosts`
6. Ensure `uploads/` is writable: `chmod -R 755 uploads/`
7. Start Apache:
   ```bash
   bash scripts/mac/start.sh
   ```
8. Visit: `http://khairat.local:8080/`

To stop: `bash scripts/mac/stop.sh`

---

### Windows (XAMPP)

**Requirements:** [XAMPP](https://www.apachefriends.org/) installed at `C:\xampp`

1. Copy the project folder to `C:\xampp\htdocs\fyp`
2. Import the database schema via phpMyAdmin or CLI:
   ```cmd
   C:\xampp\mysql\bin\mysql.exe -u root khairat < sql\scheme.sql
   ```
3. Configure DB credentials in `config.php` (see `CREDENTIALS.md`)
4. Add a virtual host in `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:
   ```apache
   <VirtualHost *:80>
       ServerName localhost
       DocumentRoot "C:/xampp/htdocs/fyp"
   </VirtualHost>
   ```
5. Ensure `uploads/` folder is writable
6. Start Apache — run as Administrator:
   ```
   scripts\windows\start.bat
   ```
7. Visit: `http://localhost/fyp/`

To stop: run `scripts\windows\stop.bat` as Administrator

---

## Cron Job (Automated Notifications)

The file `auto_notification_cron.php` sends payment reminders automatically.

**macOS/Linux** — add to crontab (`crontab -e`):
```
0 8 1 * *  php /Library/WebServer/Documents/fyp/auto_notification_cron.php
0 8 15 * * php /Library/WebServer/Documents/fyp/auto_notification_cron.php
0 8 28 * * php /Library/WebServer/Documents/fyp/auto_notification_cron.php
```

**Windows** — use Task Scheduler to run:
```
C:\xampp\php\php.exe C:\xampp\htdocs\fyp\auto_notification_cron.php
```

---

## Project Structure

```
/
├── index.php                  # Landing page
├── login.php                  # Login
├── Pendaftaran.php            # Member registration
├── dashboard_admin.php        # Admin dashboard
├── dashboardahli.php          # Member dashboard
├── manage_members.php         # Member management
├── manage_payments.php        # Payment management
├── manage_claims.php          # Claims management
├── manage_death.php           # Death records
├── permohonan_tuntutan.php    # Submit claim
├── hebahkan_kematian.php      # Announce death
├── bayar.php                  # Payment page
├── sejarah_bayaran.php        # Payment history
├── notifications.php          # Notifications
├── reports.php                # Reports & analytics
├── profile.php                # User profile
├── auto_notification_cron.php # Cron job for notifications
├── config.php                 # DB connection config
├── scripts/
│   ├── mac/
│   │   ├── start.sh           # Start Apache (macOS)
│   │   └── stop.sh            # Stop Apache (macOS)
│   └── windows/
│       ├── start.bat          # Start Apache (Windows/XAMPP)
│       └── stop.bat           # Stop Apache (Windows/XAMPP)
├── sql/
│   ├── scheme.sql             # Database schema (use this to set up)
│   ├── database.sql           # Full database dump
│   ├── database_export_2026-05-18.sql  # Timestamped export
│   └── backups/               # Periodic SQL backups (gitignored)
├── uploads/                   # Uploaded files (receipts, death certs) (gitignored)
└── assets/                    # Images, audio, video, documents
```

> `config.php` and `CREDENTIALS.md` are **gitignored**.
> Use `config.example.php` and `CREDENTIALS.example.md` as templates.

---

## License

This project was developed as a Final Year Project for academic purposes.
MIT License — free to use, modify, and redistribute with attribution.

---

## Acknowledgements

- **Zahir Zainal** — original developer of this system (FYP)
- Masjid Shuhada, Felda Bersia — for providing the use case
- UiTM — Faculty of Computer and Mathematical Sciences
