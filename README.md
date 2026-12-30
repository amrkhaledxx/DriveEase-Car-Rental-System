# DriveEase - Car Rental System

## Project Overview
DriveEase is a database-driven car rental management
system developed using PHP, MySQL, HTML, CSS, and JavaScript.

## Technologies Used
- PHP 8
- MySQL / MariaDB
- HTML5
- CSS3
- JavaScript
- XAMPP
- phpMyAdmin
- Visual Studio Code

## Customer Features
- Account registration and login
- Search and filter available cars
- Search by plate number and rental dates
- Car reservations
- Automatic rental price calculation
- View reservation history
- Prevention of overlapping reservations

## Admin Features
- Admin dashboard
- Car registration
- Car status management
- Customer management
- Reservation management
- Car pickup and return
- Payment management
- Overpayment prevention
- Car status history tracking

## Reports
1. Reservations within a specified period.
2. Car statuses on a specific day.
3. Reservations of a specific customer.
4. Daily payments within a specified period.

Historical car statuses are available from the date
when status tracking was introduced.

## Database Tables
- admins
- customers
- offices
- cars
- reservations
- payments
- rental_records
- car_status_history

## Database Features
- Primary Keys
- Foreign Keys
- Unique Constraints
- AUTO_INCREMENT
- Prepared Statements
- Database Transactions
- Triggers

## Security Features
- Password hashing
- CSRF protection
- Session authentication
- Input validation
- SQL injection protection

## Installation
1. Install XAMPP.
2. Copy CarRentalSystem into the htdocs directory.
3. Start Apache and MySQL.
4. Open phpMyAdmin.
5. Create a database named car_rental_db.
6. Import car_rental_db.sql.
7. Configure config/database.php.
8. Check the MySQL port.

The development database uses port 3308.
Adjust this port according to your XAMPP configuration.

## Project URLs

Customer:
http://localhost/CarRentalSystem/

Admin:
http://localhost/CarRentalSystem/admin/login.php

## Project Scope
The system runs locally using XAMPP.
Public internet deployment is outside the current scope.
Payments are recorded by administrators without
an external payment gateway.

## University
Alexandria National University

## Academic Project
Database Systems - Fall 2026

## Database note
The included schema contains structure only, with no operational records. Some queries were compared with it, but a fresh import and end-to-end run have not been tested. Create your own local data and administrator account. Set the database name and port in config/database.php to match your local setup.