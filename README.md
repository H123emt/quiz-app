# Online Quiz System (PHP 8+, MySQL 8, Vanilla JS)

A production-quality, plain PHP MVC-lite Online Quiz System with role-based dashboards (**Admin**, **Instructor**, **Student**), server-enforced quiz timers, AJAX auto-save, deterministic shuffling, item/distractor analytics (Chart.js), bulk CSV import/export, and PDF result cards (Dompdf).

## Folder Structure

```
/quiz-system
  /config        (db.php, config.php)
  /includes      (auth.php, functions.php, header.php, footer.php, csrf.php)
  /assets        (/css/style.css, /js/quiz.js, /img)
  /admin         (dashboard, manage_users, manage_quizzes, reported_questions, audit_log)
  /instructor    (dashboard, create_quiz, edit_quiz, question_bank, import_csv, analytics, results, export_csv)
  /student       (dashboard, take_quiz, result, download_pdf, my_results, leaderboard, profile)
  /api           (save_progress.php, submit_quiz.php, get_question.php, report_question.php)
  /uploads       (/csv, /pdf, /logs)
  /sql           (schema.sql)
  index.php, login.php, register.php, logout.php, composer.json
```

## Setup Guide (XAMPP / LAMP)

1. **Place the project** in your web root (`C:\xampp\htdocs\online-quiz-system`).
2. **Install Composer dependencies** (for Dompdf PDF result cards):
   ```bash
   cd C:\xampp\htdocs\online-quiz-system
   composer install
   ```
3. **Import the Database**:
   - Start **Apache** and **MySQL** in XAMPP Control Panel.
   - Open phpMyAdmin (`http://localhost/phpmyadmin`) or run via CLI:
     ```bash
     mysql -u root -p < sql/schema.sql
     ```
   - This creates the `online_quiz_system` database, all 10 tables with foreign keys and indexes, and seed data (4 users + 1 published quiz with 5 questions).
4. **Configure Database Credentials** (if different from XAMPP defaults):
   - Edit `config/config.php` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).
5. **Run the Application**:
   - Open `http://localhost/online-quiz-system/` in your browser.

## Default Login Credentials

All seeded accounts use the password: **`Password@123`**

| Role       | Email                         | Password       |
|------------|-------------------------------|----------------|
| Admin      | `admin@quizsystem.local`      | `Password@123` |
| Instructor | `instructor@quizsystem.local` | `Password@123` |
| Student 1  | `alice@quizsystem.local`      | `Password@123` |
| Student 2  | `bob@quizsystem.local`        | `Password@123` |

## Scoring Rules
- **MCQ Single**: 1 correct option -> full marks.
- **MCQ Multi**: Exact match of all correct options (no partial credit) -> full marks.
- **True / False**: Exact match -> full marks.
- **Fill in the Blank**: Normalized string match (lowercase, trimmed, whitespace-collapsed, punctuation-stripped) against multiple pipe-separated accepted answers -> full marks.
