# e-Khairat – Local Dev Credentials (TEMPLATE)

> Copy this file to `CREDENTIALS.md`, fill in your values.
> `CREDENTIALS.md` is gitignored — never commit real credentials.

---

## Site
| | |
|---|---|
| URL | http://khairat.local/login.php |

## Admin Login
| Field | Value |
|---|---|
| Role | Admin |
| Emel | your_admin_email@example.com |
| Kata Laluan | YourAdminPassword |

## Ahli (Member) Login
| Field | Value |
|---|---|
| Role | Ahli |
| Kata Laluan (default) | YourMemberPassword |

Sample IC numbers (from `sql/scheme.sql` seed data):
- see seeded records in the SQL file

## MySQL
| Field | Value |
|---|---|
| Host | localhost (port 3306) |
| User | root |
| Password | your_password |
| Database | khairat |

## Apache & PHP
| | |
|---|---|
| Document root | /Library/WebServer/Documents/fyp (macOS) or C:\xampp\htdocs\fyp (Windows) |
| PHP-FPM | 127.0.0.1:9000 |
| Error log | /private/var/log/apache2/khairat-error_log |
