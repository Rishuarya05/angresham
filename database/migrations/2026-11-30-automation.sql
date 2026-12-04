-- AngResham — 2026-11-30: automation & activity log
-- What the store did automatically (and what admins did in bulk), plus the
-- "already done?" check that stops a reminder email going out twice.
-- Safe to re-run.

USE angresham_db;

CREATE TABLE IF NOT EXISTS activity_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor VARCHAR(30) NOT NULL DEFAULT 'system',      -- system | admin | customer | webhook
    action VARCHAR(60) NOT NULL,                       -- e.g. auto_cancel, review_request, order_status
    ref_type VARCHAR(30) NULL,                         -- order | product | user | shipment | store
    ref_id BIGINT UNSIGNED NULL,
    message VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_ref (ref_type, ref_id),
    INDEX idx_activity_action (action, ref_id),
    INDEX idx_activity_created (created_at)
) ENGINE=InnoDB;

-- Default automation switches (only inserted when missing)
INSERT INTO settings (setting_key, setting_value, setting_type, group_name)
SELECT * FROM (
    SELECT 'auto_cancel_unpaid_hours' AS k, '24' AS v, 'number' AS t, 'automation' AS g UNION ALL
    SELECT 'auto_payment_reminder', 'true', 'boolean', 'automation' UNION ALL
    SELECT 'auto_book_shipment', 'true', 'boolean', 'automation' UNION ALL
    SELECT 'auto_deliver_days', '0', 'number', 'automation' UNION ALL
    SELECT 'auto_review_request_days', '3', 'number', 'automation' UNION ALL
    SELECT 'auto_cart_reminder_hours', '24', 'number', 'automation' UNION ALL
    SELECT 'low_stock_threshold', '3', 'number', 'automation' UNION ALL
    SELECT 'auto_low_stock_email', 'true', 'boolean', 'automation' UNION ALL
    SELECT 'auto_daily_digest', 'true', 'boolean', 'automation' UNION ALL
    SELECT 'auto_approve_reviews', 'false', 'boolean', 'automation' UNION ALL
    SELECT 'auto_tracking_sync', 'true', 'boolean', 'automation'
) d
WHERE NOT EXISTS (SELECT 1 FROM settings s WHERE s.setting_key = d.k);
