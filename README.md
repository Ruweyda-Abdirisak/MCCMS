# 🏙️ Mogadishu City Cleanliness Complaint Management System (MCCMS)

A web-based complaint management system built with **PHP**, **MySQL**, and **HTML5/CSS3** to streamline reporting, tracking, and resolving city cleanliness complaints.

## ✨ Features
- **Citizen Portal (`MCCMS/citizen/`):** Submit complaints (`submit_complaint.php`), track complaint status (`track_complaint.php`), view submitted complaints (`my_complaints.php`), receive notifications (`notifications.php`), and manage account details (`my_account.php`).
- **Admin Dashboard (`MCCMS/admin/`):** Manage and review reported complaints (`complaints.php`, `view_complaint.php`) and monitor system activity (`dashboard.php`).
- **Staff Portal (`MCCMS/staff/`):** Handle assigned operational tasks and updates (`dashboard.php`).
- **Authentication & Media Uploads:** User registration (`register.php`), login (`login.php`), and complaint image uploads stored under `MCCMS/uploads/complaints/`.

## 🛠️ Tech Stack
- **Backend:** PHP
- **Database:** MySQL (`MCCMS/config/database.php`)
- **Frontend:** HTML5, CSS3 (`MCCMS/assets/style.css`)
- **Local Server Environment:** XAMPP (Apache & MySQL)

## ⚙️ How to Run Locally
1. Clone or download this repository and place the `MCCMS` folder inside your local web server root (for example, `htdocs` in XAMPP).
2. Start **Apache** and **MySQL** in XAMPP.
3. Create your MySQL database and configure the connection details in `MCCMS/config/database.php` (you can also check `MCCMS/test_db.php` to verify the database connection).
4. Open your browser and navigate to `http://localhost/MCCMS/`.
