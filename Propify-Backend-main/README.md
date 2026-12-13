<div align="center">

# 🏠 Propify Backend

### Laravel REST API for the Propify Property Management System

<p>
A secure and scalable backend developed using <b>Laravel</b> that powers the Propify mobile application by providing RESTful APIs for authentication, property management, rental operations, maintenance requests, vendor services, and notifications.
</p>

<p>

![Laravel](https://img.shields.io/badge/Laravel-10.x-FF2D20?style=for-the-badge&logo=laravel)
![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?style=for-the-badge&logo=php)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=for-the-badge&logo=mysql)
![Firebase](https://img.shields.io/badge/Firebase-Cloud%20Messaging-FFCA28?style=for-the-badge&logo=firebase)
![REST API](https://img.shields.io/badge/API-REST-success?style=for-the-badge)
![MIT License](https://img.shields.io/badge/License-MIT-blue?style=for-the-badge)

</p>

</div>

---

# 📖 About

**Propify Backend** is the server-side component of the Propify Property Management System developed as a **Final Year Project**.

The backend exposes REST APIs that enable seamless communication between the Flutter mobile application and the MySQL database. It manages authentication, property listings, rental workflows, maintenance operations, notifications, and role-based access for all users.

---

# 🎯 Objectives

- Build a secure RESTful API
- Manage property-related operations
- Handle rental applications
- Manage maintenance requests
- Support vendor assignment
- Generate notifications
- Provide scalable backend architecture

---

# 🚀 Core Features

## 🔐 Authentication

- User Registration
- Secure Login
- Role-Based Authentication
- Password Recovery

---

## 🏠 Property Management

- Add Properties
- Update Property Details
- Delete Properties
- Property Images
- Property Amenities
- Property Search
- Property Details API

---

## 👤 Owner Module

- Owner Dashboard
- Property Management
- Assign Managers
- View Rental Applications
- Financial Reports
- Chat System

---

## 👨‍💼 Manager Module

- Dashboard
- Assigned Properties
- Rent Collection
- Lease Management
- Maintenance Tracking
- Vendor Assignment
- Financial Reports

---

## 🏡 Renter Module

- Browse Properties
- Property Details
- Rental Application
- Rent Payments
- Maintenance Requests
- Notifications
- Messaging

---

## 🔧 Vendor Module

- Assigned Jobs
- Update Job Status
- Job Completion
- Vendor Dashboard

---

## 🔔 Notifications

- Firebase Cloud Messaging
- Real-time Notifications
- Payment Alerts
- Maintenance Updates

---

# ⚙️ Technology Stack

- Laravel
- PHP
- MySQL
- Firebase Cloud Messaging
- REST API
- Composer
- Git
- GitHub

---

# 📂 Project Structure

```
app/
bootstrap/
config/
database/
lang/
public/
resources/
routes/
storage/
tests/

artisan
composer.json
composer.lock
README.md
```

---

# 🔌 REST API Modules

- Authentication APIs
- Owner APIs
- Manager APIs
- Renter APIs
- Vendor APIs
- Property APIs
- Maintenance APIs
- Notification APIs
- Chat APIs
- Payment APIs

---

# 🛠 Installation

Clone the repository

```bash
git clone https://github.com/zulekhaamjad/Propify-Backend.git
```

Move into the project

```bash
cd Propify-Backend
```

Install dependencies

```bash
composer install
```

Copy environment file

```bash
cp .env.example .env
```

Generate application key

```bash
php artisan key:generate
```

Configure the database inside `.env`

Run migrations

```bash
php artisan migrate
```

Start the server

```bash
php artisan serve
```

---

# 🔒 Security

- Authentication Middleware
- Role-Based Authorization
- Request Validation
- CSRF Protection
- Secure Password Hashing
- API Security Best Practices

---

# 📈 Future Improvements

- Stripe Payment Integration
- JazzCash Integration
- EasyPaisa Integration
- AI Property Recommendation
- Analytics Dashboard
- Multi-language Support
- Cloud Deployment

---

# 👩‍💻 Developed By

**Zulekha Amjad**

Bachelor of Science in Information Technology

Baba Guru Nanak University, Nankana Sahib

---

# 📄 License

This project is licensed under the **MIT License**.

---

<div align="center">

## ⭐ Support

If you found this project useful, please consider giving this repository a ⭐.

Thank you for visiting the project.

</div>
