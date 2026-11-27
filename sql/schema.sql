-- Online Quiz System - Full MySQL 8 / MariaDB 10.4+ Schema
-- Engine: InnoDB | Charset: utf8mb4

CREATE DATABASE IF NOT EXISTS `online_quiz_system`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `online_quiz_system`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `audit_log`;
DROP TABLE IF EXISTS `question_reports`;
DROP TABLE IF EXISTS `answers`;
DROP TABLE IF EXISTS `attempts`;
DROP TABLE IF EXISTS `options`;
DROP TABLE IF EXISTS `questions`;
DROP TABLE IF EXISTS `quizzes`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'instructor', 'student') NOT NULL DEFAULT 'student',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Quizzes
CREATE TABLE `quizzes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 30,
    `total_questions` INT UNSIGNED NOT NULL DEFAULT 0,
    `pass_percentage` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    `shuffle_questions` TINYINT(1) NOT NULL DEFAULT 0,
    `shuffle_options` TINYINT(1) NOT NULL DEFAULT 0,
    `start_at` DATETIME NULL,
    `end_at` DATETIME NULL,
    `is_published` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_quizzes_created_by` (`created_by`),
    KEY `idx_quizzes_published_window` (`is_published`, `start_at`, `end_at`),
    CONSTRAINT `fk_quizzes_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Questions
CREATE TABLE `questions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `quiz_id` INT UNSIGNED NOT NULL,
    `question_text` TEXT NOT NULL,
    `type` ENUM('mcq_single', 'mcq_multi', 'true_false', 'fill_blank') NOT NULL DEFAULT 'mcq_single',
    `difficulty` ENUM('easy', 'medium', 'hard') NOT NULL DEFAULT 'medium',
    `topic` VARCHAR(120) NOT NULL DEFAULT 'General',
    `marks` INT UNSIGNED NOT NULL DEFAULT 1,
    `explanation` TEXT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_questions_quiz_id` (`quiz_id`),
    KEY `idx_questions_type_diff` (`type`, `difficulty`),
    CONSTRAINT `fk_questions_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Options (also stores accepted answers for fill_blank with is_correct = 1)
CREATE TABLE `options` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `question_id` INT UNSIGNED NOT NULL,
    `option_text` VARCHAR(500) NOT NULL,
    `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_options_question_id` (`question_id`),
    CONSTRAINT `fk_options_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Attempts
CREATE TABLE `attempts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `quiz_id` INT UNSIGNED NOT NULL,
    `student_id` INT UNSIGNED NOT NULL,
    `attempt_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `submitted_at` DATETIME NULL,
    `score` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `total_marks` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('in_progress', 'submitted', 'auto_submitted') NOT NULL DEFAULT 'in_progress',
    `time_spent_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `tab_switches` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_attempt_quiz_student_no` (`quiz_id`, `student_id`, `attempt_no`),
    KEY `idx_attempts_quiz_student` (`quiz_id`, `student_id`),
    KEY `idx_attempts_student_status` (`student_id`, `status`),
    CONSTRAINT `fk_attempts_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_attempts_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Answers
CREATE TABLE `answers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `attempt_id` INT UNSIGNED NOT NULL,
    `question_id` INT UNSIGNED NOT NULL,
    `selected_option_id` INT UNSIGNED NULL,
    `selected_option_ids` TEXT NULL,
    `answer_text` TEXT NULL,
    `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
    `marks_awarded` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `time_taken_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_answers_attempt_question` (`attempt_id`, `question_id`),
    KEY `idx_answers_attempt_id` (`attempt_id`),
    KEY `idx_answers_question_id` (`question_id`),
    KEY `idx_answers_selected_option` (`selected_option_id`),
    CONSTRAINT `fk_answers_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_answers_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_answers_option` FOREIGN KEY (`selected_option_id`) REFERENCES `options` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Question Reports
CREATE TABLE `question_reports` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `question_id` INT UNSIGNED NOT NULL,
    `reported_by` INT UNSIGNED NOT NULL,
    `reason` TEXT NOT NULL,
    `status` ENUM('pending', 'reviewed', 'resolved', 'dismissed') NOT NULL DEFAULT 'pending',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_reports_question_id` (`question_id`),
    KEY `idx_reports_reported_by` (`reported_by`),
    KEY `idx_reports_status` (`status`),
    CONSTRAINT `fk_reports_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reports_user` FOREIGN KEY (`reported_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Audit Log
CREATE TABLE `audit_log` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity` VARCHAR(80) NOT NULL,
    `entity_id` INT UNSIGNED NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_user_id` (`user_id`),
    KEY `idx_audit_entity` (`entity`, `entity_id`),
    KEY `idx_audit_created_at` (`created_at`),
    CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Notifications
CREATE TABLE `notifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `message` VARCHAR(500) NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read` (`user_id`, `is_read`),
    CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Login Attempts (Rate Limiting)
CREATE TABLE `login_attempts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(190) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_lookup` (`email`, `ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- Default password for all seeded accounts: Password@123
-- Hash generated via PHP password_hash('Password@123', PASSWORD_DEFAULT)
-- ============================================================================

INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role`, `is_active`) VALUES
(1, 'System Admin', 'admin@quizsystem.local', '$2y$10$eQFAKDbw0ALRDSrTz.DS7OE9eEXiBfVi1/0c9xl7.yadZAEVdVvqG', 'admin', 1),
(2, 'Prof. Ada Lovelace', 'instructor@quizsystem.local', '$2y$10$eQFAKDbw0ALRDSrTz.DS7OE9eEXiBfVi1/0c9xl7.yadZAEVdVvqG', 'instructor', 1),
(3, 'Alice Johnson', 'alice@quizsystem.local', '$2y$10$eQFAKDbw0ALRDSrTz.DS7OE9eEXiBfVi1/0c9xl7.yadZAEVdVvqG', 'student', 1),
(4, 'Bob Smith', 'bob@quizsystem.local', '$2y$10$eQFAKDbw0ALRDSrTz.DS7OE9eEXiBfVi1/0c9xl7.yadZAEVdVvqG', 'student', 1);

-- Sample Quiz (published, open window)
INSERT INTO `quizzes` (`id`, `title`, `description`, `created_by`, `duration_minutes`, `total_questions`, `pass_percentage`, `shuffle_questions`, `shuffle_options`, `start_at`, `end_at`, `is_published`) VALUES
(1, 'Web Development Fundamentals', 'Covers PHP 8, MySQL, HTTP, and JavaScript basics.', 2, 15, 5, 60.00, 1, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 30 DAY), 1);

-- 5 Sample Questions covering all 4 question types
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`, `type`, `difficulty`, `topic`, `marks`, `explanation`) VALUES
(1, 1, 'Which PHP function is used to securely hash passwords using bcrypt or Argon2?', 'mcq_single', 'easy', 'PHP Security', 2, 'password_hash() creates a strong one-way password hash using a secure salt.'),
(2, 1, 'Which of the following are valid HTTP request methods? (Select all that apply)', 'mcq_multi', 'medium', 'HTTP', 3, 'GET, POST, and DELETE are standard HTTP methods, whereas FETCH is not.'),
(3, 1, 'PDO prepared statements help prevent SQL injection attacks.', 'true_false', 'easy', 'Database', 1, 'Prepared statements separate SQL structure from bound parameters.'),
(4, 1, 'What SQL clause is used to filter grouped rows after aggregation?', 'fill_blank', 'medium', 'SQL', 2, 'HAVING filters groups created by GROUP BY, whereas WHERE filters individual rows.'),
(5, 1, 'Which JavaScript API is used to make asynchronous HTTP requests natively in modern browsers?', 'mcq_single', 'easy', 'JavaScript', 2, 'The Fetch API (fetch()) is the modern native standard for async HTTP requests.');

-- Options for Question 1 (mcq_single)
INSERT INTO `options` (`question_id`, `option_text`, `is_correct`, `sort_order`) VALUES
(1, 'md5()', 0, 1),
(1, 'password_hash()', 1, 2),
(1, 'sha1()', 0, 3),
(1, 'base64_encode()', 0, 4);

-- Options for Question 2 (mcq_multi)
INSERT INTO `options` (`question_id`, `option_text`, `is_correct`, `sort_order`) VALUES
(2, 'GET', 1, 1),
(2, 'POST', 1, 2),
(2, 'FETCH', 0, 3),
(2, 'DELETE', 1, 4);

-- Options for Question 3 (true_false)
INSERT INTO `options` (`question_id`, `option_text`, `is_correct`, `sort_order`) VALUES
(3, 'True', 1, 1),
(3, 'False', 0, 2);

-- Accepted answers for Question 4 (fill_blank)
INSERT INTO `options` (`question_id`, `option_text`, `is_correct`, `sort_order`) VALUES
(4, 'HAVING', 1, 1),
(4, 'HAVING clause', 1, 2);

-- Options for Question 5 (mcq_single)
INSERT INTO `options` (`question_id`, `option_text`, `is_correct`, `sort_order`) VALUES
(5, 'fetch()', 1, 1),
(5, 'jQuery.ajax()', 0, 2),
(5, 'curl_exec()', 0, 3),
(5, 'fopen()', 0, 4);

-- Welcome notifications
INSERT INTO `notifications` (`user_id`, `message`, `is_read`) VALUES
(3, 'Welcome Alice! "Web Development Fundamentals" quiz is now open.', 0),
(4, 'Welcome Bob! "Web Development Fundamentals" quiz is now open.', 0);
