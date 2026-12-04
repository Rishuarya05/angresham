-- AngResham — 2026-11-27
-- Adds the contact_messages table (Contact Us form now stores enquiries)
-- and seeds the ANG20 launch coupon advertised on the home page banner.
-- Safe to run more than once.

USE angresham_db;

CREATE TABLE IF NOT EXISTS contact_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    full_name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(150) NULL,
    message TEXT NOT NULL,
    status ENUM('new', 'read', 'resolved') DEFAULT 'new',
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_contact_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO coupons (code, title, description, discount_type, discount_value, min_order_amount, max_discount_amount, usage_limit, status) VALUES
('ANG20', 'Flat 20% Off', '20% off on orders above ₹2999', 'percentage', 20.00, 2999.00, NULL, NULL, 'active');
