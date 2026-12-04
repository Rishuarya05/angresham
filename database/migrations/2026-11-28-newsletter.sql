-- AngResham — 2026-11-28
-- "Join the AngResham Circle" newsletter sign-ups (footer form). Safe to run more than once.

USE angresham_db;

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL UNIQUE,
    user_id BIGINT UNSIGNED NULL,
    status ENUM('subscribed', 'unsubscribed') DEFAULT 'subscribed',
    unsubscribe_token CHAR(32) NOT NULL,
    source VARCHAR(50) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    unsubscribed_at DATETIME NULL,
    CONSTRAINT fk_newsletter_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
