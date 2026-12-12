-- ICNHAEM-2027 Database Schema (Complete: 14-Day Sessions, Device Notifications, Auth Preferences, Support Tickets)
-- Import or run new statements in Hostinger phpMyAdmin (PHP files also auto-create/migrate safely)

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    auth_method ENUM('password','otp') NOT NULL DEFAULT 'password',
    has_password TINYINT(1) NOT NULL DEFAULT 1
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS abstracts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    user_id INT DEFAULT NULL,
    temp_id VARCHAR(50) NOT NULL UNIQUE,
    full_abstract_id VARCHAR(50) DEFAULT NULL,
    full_name VARCHAR(255) NOT NULL,
    gender VARCHAR(30) NOT NULL,
    email VARCHAR(255) NOT NULL,
    mobile VARCHAR(60) NOT NULL,
    designation VARCHAR(255) DEFAULT NULL,
    department VARCHAR(255) DEFAULT NULL,
    institute VARCHAR(255) NOT NULL,
    address TEXT DEFAULT NULL,
    country VARCHAR(100) NOT NULL,
    abstract_title TEXT NOT NULL,
    abstract_file VARCHAR(255) NOT NULL,
    comm_author_name VARCHAR(255) DEFAULT NULL,
    comm_author_email VARCHAR(255) DEFAULT NULL,
    comm_author_affiliation TEXT DEFAULT NULL,
    presentation_preference VARCHAR(100) DEFAULT NULL,
    status ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    reviewer_remarks TEXT DEFAULT NULL,
    agreed TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_abstracts_email (email),
    INDEX idx_abstracts_user (user_id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    user_id INT DEFAULT NULL,
    reg_temp_id VARCHAR(50) DEFAULT NULL,
    reg_full_id VARCHAR(50) DEFAULT NULL,
    full_name VARCHAR(255) NOT NULL,
    gender VARCHAR(30) NOT NULL,
    email VARCHAR(255) NOT NULL,
    mobile VARCHAR(60) NOT NULL,
    designation VARCHAR(255) DEFAULT NULL,
    department VARCHAR(255) DEFAULT NULL,
    institute VARCHAR(255) NOT NULL,
    address TEXT DEFAULT NULL,
    country VARCHAR(100) NOT NULL,
    participation_type VARCHAR(50) NOT NULL,
    themes TEXT DEFAULT NULL,
    publish_journal VARCHAR(255) DEFAULT NULL,
    abstract_id VARCHAR(50) DEFAULT NULL,
    fee_category VARCHAR(100) NOT NULL,
    fee_paid VARCHAR(50) NOT NULL,
    currency VARCHAR(10) DEFAULT NULL,
    payment_date DATE DEFAULT NULL,
    transaction_id VARCHAR(255) DEFAULT NULL,
    payment_proof VARCHAR(255) DEFAULT NULL,
    student_doc VARCHAR(255) DEFAULT NULL,
    status ENUM('pending','confirmed','rejected') NOT NULL DEFAULT 'pending',
    admin_remarks TEXT DEFAULT NULL,
    agreed TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_registrations_email (email),
    INDEX idx_registrations_user (user_id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ticket_id VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('open','resolved') NOT NULL DEFAULT 'open',
    resolution_note TEXT DEFAULT NULL,
    closed_at DATETIME DEFAULT NULL,
    INDEX idx_tickets_email (email),
    INDEX idx_tickets_status (status)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    user_id INT NOT NULL,
    email VARCHAR(255) NOT NULL,
    type ENUM('reset_link','login_otp') NOT NULL,
    token_hash CHAR(64) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    INDEX idx_resets_email_type (email, type),
    INDEX idx_resets_token (token_hash)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    rl_key VARCHAR(191) NOT NULL PRIMARY KEY,
    attempts INT NOT NULL DEFAULT 0,
    window_start INT NOT NULL,
    blocked_until INT NOT NULL DEFAULT 0
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    ua_hash CHAR(64) NOT NULL,
    last_active_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usess_user (user_id),
    INDEX idx_usess_exp (expires_at)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL,
    user_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL,
    INDEX idx_dev_email (email),
    INDEX idx_dev_user (user_id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
