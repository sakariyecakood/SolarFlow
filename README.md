# SolarFlow
### Solar Company Management System

SolarFlow is a web-based management system with English and Somali language support. Translation coverage may vary across modules. It demonstrates how the daily operations of a solar energy company can be managed through one centralized application.

**Project type:** Professional Software Development Portfolio Project  
**Interface languages:** English and Somali (translation coverage varies by module)
**Platform:** Web application with Progressive Web App (PWA) support

## Key Features

- Dashboard and business overview
- Customer and employee management
- Solar project management
- Product, inventory and warehouse management
- Stock movements and stock history
- Supplier and supplier balance management
- Purchase management
- Sales, invoices and payment tracking
- Expense and expense payment management
- Installation and maintenance management
- User accounts, roles and permissions
- Sales and business reports

## Technology Stack

- PHP
- MySQL / MariaDB
- HTML5, CSS3 and JavaScript
- PDO database connectivity
- Progressive Web App technologies

## Local Installation

1. Install XAMPP or an equivalent PHP/MySQL environment.
2. Copy the SolarFlow folder into the web server document root.
3. Start Apache and MySQL.
4. Create a database named `solarflow_native_db`.
5. Import `database/solarflow_schema.sql` to create the database tables.
6. Copy `config/database.example.php` to `config/database.local.php`.
7. Update the database host, name, username and password in `database.local.php`.
8. Open SolarFlow through your local web server.
9. Sign in using an account configured in your database.

See [INSTALLATION_GUIDE.md](INSTALLATION_GUIDE.md) for details.

## Portfolio Purpose

SolarFlow demonstrates practical software development skills, including:

- Database-driven application development
- Business workflow implementation
- Inventory and financial record management
- Authentication and access control
- Dashboard and reporting design
- Responsive user interface development
- Bilingual application design

## Project Notes

This is a portfolio and demonstration project. It has not been independently audited or certified for production deployment.

Known limitations include incomplete historical product-cost information, a possible duplicate Installation Progress History issue, unverified offline transaction functionality and the absence of a full database restoration test.

See [FINAL_QA_REPORT.md](FINAL_QA_REPORT.md) for the current QA summary.

## Developer

**Developed by:** Sakariye Cakood  
**Project:** SolarFlow - Solar Company Management System
