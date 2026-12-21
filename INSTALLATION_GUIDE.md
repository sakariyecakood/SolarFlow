# SolarFlow Installation Guide

## Requirements

- Windows, Linux or compatible server
- XAMPP or equivalent PHP/MySQL environment
- Apache
- PHP with PDO MySQL support
- MySQL or MariaDB
- Web browser

## Installation

1. Download or clone the SolarFlow repository.
2. Copy the project folder into your web server document root.
3. Start Apache and MySQL.
4. Create a database named `solarflow_native_db`.
5. Import `database/solarflow_schema.sql` using phpMyAdmin.
6. In the project's `config` folder, copy `database.example.php` and name the copy `database.local.php`.
7. Open `database.local.php` and enter your own database host, database name, username and password.
8. Open SolarFlow through your local server URL.
9. Sign in using an account configured in your database.

## Database Configuration

The public repository does not contain private database credentials.

Keep your real credentials in:

`config/database.local.php`

Never commit this file to GitHub. It is excluded through `.gitignore`.

## Important Security Notes

- Do not overwrite an existing database without a backup.
- Use a dedicated database user rather than the MySQL root account for deployment.
- Change default or weak passwords.
- Configure HTTPS and secure session settings before public deployment.
- Review user permissions and security settings before production use.

This guide is intended for local portfolio installation. Production deployment requires additional testing and security review.