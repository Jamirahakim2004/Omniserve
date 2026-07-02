-- ============================================================
-- Jamila Entertainment Platform – Database Schema
-- ============================================================

CREATE DATABASE IF NOT EXISTS jamila_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE jamila_db;

-- ─────────────────────────────────────────────
-- USERS
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(120)  NOT NULL,
    email        VARCHAR(255)  NOT NULL UNIQUE,
    phone        VARCHAR(25),
    password     VARCHAR(255)  NOT NULL,
    role         ENUM('client','provider','admin') NOT NULL DEFAULT 'client',
    avatar       VARCHAR(255),
    is_verified  TINYINT(1)    NOT NULL DEFAULT 0,
    is_active    TINYINT(1)    NOT NULL DEFAULT 1,
    reset_token  VARCHAR(64),
    reset_expires DATETIME,
    last_login   DATETIME,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role  (role),
    INDEX idx_email (email)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- PROVIDER PROFILES
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS provider_profiles (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL UNIQUE,
    category         ENUM('mc','dj','performance_group') NOT NULL,
    bio              TEXT,
    tagline          VARCHAR(200),
    specializations  TEXT,
    experience_years SMALLINT UNSIGNED DEFAULT 0,
    city             VARCHAR(100),
    region           VARCHAR(100),
    country          VARCHAR(100) DEFAULT 'Tanzania',
    latitude         DECIMAL(10,7),
    longitude        DECIMAL(10,7),
    base_rate        DECIMAL(10,2),
    rate_type        ENUM('hourly','per_event') DEFAULT 'per_event',
    equipment_list   TEXT,
    certifications   TEXT,
    cover_image      VARCHAR(255),
    rating           DECIMAL(3,2) DEFAULT 0.00,
    total_reviews    INT UNSIGNED DEFAULT 0,
    total_bookings   INT UNSIGNED DEFAULT 0,
    is_featured      TINYINT(1)  DEFAULT 0,
    is_approved      TINYINT(1)  DEFAULT 0,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_category  (category),
    INDEX idx_city      (city),
    INDEX idx_rating    (rating),
    INDEX idx_approved  (is_approved)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- PROVIDER PACKAGES
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS provider_packages (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id    INT UNSIGNED NOT NULL,
    name           VARCHAR(120) NOT NULL,
    description    TEXT,
    price          DECIMAL(10,2) NOT NULL,
    duration_hours SMALLINT UNSIGNED,
    inclusions     TEXT,
    is_active      TINYINT(1) DEFAULT 1,
    FOREIGN KEY (provider_id) REFERENCES provider_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- PROVIDER MEDIA
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS provider_media (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    media_type  ENUM('photo','video','audio') NOT NULL,
    file_path   VARCHAR(500) NOT NULL,
    thumb_path  VARCHAR(500),
    title       VARCHAR(200),
    description TEXT,
    sort_order  SMALLINT UNSIGNED DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (provider_id) REFERENCES provider_profiles(id) ON DELETE CASCADE,
    INDEX idx_provider_type (provider_id, media_type)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- PROVIDER AVAILABILITY
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS provider_availability (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id  INT UNSIGNED NOT NULL,
    avail_date   DATE NOT NULL,
    is_available TINYINT(1) DEFAULT 1,
    time_slots   JSON,
    note         VARCHAR(255),
    UNIQUE KEY uq_provider_date (provider_id, avail_date),
    FOREIGN KEY (provider_id) REFERENCES provider_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- BOOKINGS
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS bookings (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_ref         VARCHAR(20) NOT NULL UNIQUE,
    client_id           INT UNSIGNED NOT NULL,
    provider_id         INT UNSIGNED NOT NULL,
    package_id          INT UNSIGNED,
    event_title         VARCHAR(255) NOT NULL,
    event_date          DATE NOT NULL,
    event_time          TIME NOT NULL,
    event_duration      SMALLINT UNSIGNED DEFAULT 2,
    event_location      VARCHAR(500) NOT NULL,
    event_type          VARCHAR(100),
    requirements        TEXT,
    agreed_price        DECIMAL(10,2),
    deposit_amount      DECIMAL(10,2),
    status              ENUM('pending','confirmed','in_progress','declined','cancelled','completed') DEFAULT 'pending',
    cancelled_by        ENUM('client','provider','admin'),
    cancellation_reason TEXT,
    admin_note          TEXT,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id)   REFERENCES users(id),
    FOREIGN KEY (provider_id) REFERENCES provider_profiles(id),
    INDEX idx_client   (client_id),
    INDEX idx_provider (provider_id),
    INDEX idx_status   (status),
    INDEX idx_date     (event_date)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- MESSAGES
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id  INT UNSIGNED,
    sender_id   INT UNSIGNED NOT NULL,
    receiver_id INT UNSIGNED NOT NULL,
    message     TEXT NOT NULL,
    is_read     TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE SET NULL,
    FOREIGN KEY (sender_id)   REFERENCES users(id),
    FOREIGN KEY (receiver_id) REFERENCES users(id),
    INDEX idx_receiver (receiver_id, is_read),
    INDEX idx_booking  (booking_id)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- REVIEWS
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS reviews (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id             INT UNSIGNED NOT NULL UNIQUE,
    client_id              INT UNSIGNED NOT NULL,
    provider_id            INT UNSIGNED NOT NULL,
    overall_rating         TINYINT UNSIGNED NOT NULL CHECK (overall_rating BETWEEN 1 AND 5),
    professionalism_rating TINYINT UNSIGNED,
    quality_rating         TINYINT UNSIGNED,
    punctuality_rating     TINYINT UNSIGNED,
    value_rating           TINYINT UNSIGNED,
    comment                TEXT,
    provider_response      TEXT,
    is_approved            TINYINT(1) DEFAULT 1,
    created_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id)  REFERENCES bookings(id),
    FOREIGN KEY (client_id)   REFERENCES users(id),
    FOREIGN KEY (provider_id) REFERENCES provider_profiles(id),
    INDEX idx_provider_rating (provider_id, overall_rating)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- PAYMENTS
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS payments (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id     INT UNSIGNED NOT NULL,
    amount         DECIMAL(10,2) NOT NULL,
    payment_type   ENUM('deposit','full','refund') DEFAULT 'deposit',
    payment_method ENUM('card','mobile_money','bank_transfer','wallet') NOT NULL,
    transaction_id VARCHAR(150),
    status         ENUM('pending','completed','failed','refunded') DEFAULT 'pending',
    meta           JSON,
    paid_at        DATETIME,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id),
    INDEX idx_booking (booking_id),
    INDEX idx_status  (status)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- CONSULTATION APPOINTMENTS
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS consultation_appointments (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id          INT UNSIGNED NOT NULL,
    client_id           INT UNSIGNED NOT NULL,
    provider_id         INT UNSIGNED NOT NULL,
    appointment_date    DATE NOT NULL,
    appointment_time    TIME NOT NULL,
    appointment_type    ENUM('physical','phone','video') DEFAULT 'physical',
    duration_minutes    SMALLINT UNSIGNED DEFAULT 30,
    location            VARCHAR(500),
    meeting_link        VARCHAR(500),
    phone_number        VARCHAR(25),
    status              ENUM('pending','confirmed','cancelled','completed') DEFAULT 'pending',
    notes               TEXT,
    client_confirmed    TINYINT(1) DEFAULT 0,
    provider_confirmed  TINYINT(1) DEFAULT 0,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE CASCADE,
    FOREIGN KEY (client_id)   REFERENCES users(id),
    FOREIGN KEY (provider_id) REFERENCES provider_profiles(id),
    INDEX idx_booking   (booking_id),
    INDEX idx_provider  (provider_id),
    INDEX idx_client    (client_id),
    INDEX idx_status    (status),
    INDEX idx_date      (appointment_date)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- NOTIFICATIONS
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    type       VARCHAR(60) NOT NULL,
    title      VARCHAR(255) NOT NULL,
    body       TEXT,
    link       VARCHAR(500),
    is_read    TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_read (user_id, is_read)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- PLATFORM SETTINGS
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS settings (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key   VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    description   VARCHAR(255),
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Default settings
INSERT INTO settings (setting_key, setting_value, description) VALUES
('commission_rate',      '0.10',            'Platform commission percentage (decimal, e.g. 0.10 = 10%)'),
('min_deposit_percent',  '30',              'Minimum deposit percentage required'),
('booking_auto_cancel',  '48',              'Hours before auto-cancel pending bookings'),
('review_window_days',   '14',              'Days after event to submit a review'),
('featured_providers',   '8',              'Number of featured providers on homepage'),
('maintenance_mode',     '0',              'Enable/disable maintenance mode'),
('contact_email',        'hello@jamila.co', 'Platform contact email'),
('mpesa_enabled',        '1',              'Enable M-Pesa payments'),
('card_enabled',         '1',              'Enable card payments')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- ─────────────────────────────────────────────
-- SEED: Default admin account
-- password = Admin@1234 (bcrypt)
-- ─────────────────────────────────────────────
INSERT INTO users (name, email, password, role, is_verified, is_active) VALUES
('Admin', 'admin@jamila.co', '$2y$12$YourHashHere', 'admin', 1, 1)
ON DUPLICATE KEY UPDATE role = 'admin';



