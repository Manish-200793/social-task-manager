# Social Task Manager

Role-based team and department task management web app built with PHP, PDO (SQLite or MySQL), and Chart.js.

---

## Roles & Workflow

- **Admin:** Creates departments/groups, assigns SPOCs (Single Points of Contact), manages users, and monitors overall task progress.
- **SPOC:** Oversees a department, creates and assigns tasks with deadlines and priorities, reviews submitted work, and provides feedback.
- **Member:** Views assigned tasks, updates task progress (`todo -> in_progress -> under_review -> completed`), and responds to review notes.

---

## Tech Stack

- **Backend:** PHP (PDO, session cookies with `httponly`, JSON REST endpoints in `api/`)
- **Database:** SQLite (default local file via `database.sqlite`) or MySQL (`schema` in `database.sql`)
- **Frontend:** PHP views (`index.php`, `login.php`, `register.php`), vanilla JS (`assets/js/app.js`), CSS (`assets/css/style.css`), Chart.js

---

## Database Schema (`database.sql`)

- `groups` — Departments/workgroups and assigned SPOC reference
- `users` — Accounts with roles (`admin`, `spoc`, `member`), group mapping, and account status
- `tasks` — Task assignments, deadlines, status, priority (`low`, `medium`, `high`), and review feedback
- `otp_verification` — Email OTP verification records

---

## Running Locally

1. Clone the repository and ensure PHP (`pdo_sqlite` or `pdo_mysql`) is enabled.
2. Review `config.php` (`DB_TYPE` defaults to `sqlite`; switch to `mysql` if needed).
3. Initialize the database by running `php db_setup.php` (or visiting `/db_setup.php`).
4. Start the PHP development server:
   ```bash
   php -S localhost:8000
   ```
5. Open `http://localhost:8000` in your browser.