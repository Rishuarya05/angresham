-- AngResham — 2026-11-28
-- Email + password accounts (verification / password reset / email change links sent via Gmail SMTP).
-- Replaces the old phone-OTP login. Safe to run more than once.

USE angresham_db;

CREATE TABLE IF NOT EXISTS user_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    purpose ENUM('verify_email', 'reset_password', 'change_email') NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    payload VARCHAR(255) NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user_tokens_user (user_id, purpose),
    CONSTRAINT fk_user_tokens_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;
