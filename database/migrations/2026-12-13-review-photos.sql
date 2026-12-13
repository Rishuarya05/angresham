-- AngResham — 2026-12-13: customers can add up to 4 photos to their product review.
-- Photo files live in assets/uploads/reviews/; a review's photo rows go with it (ON DELETE CASCADE).
-- Safe to re-run.

CREATE TABLE IF NOT EXISTS review_photos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    review_id BIGINT UNSIGNED NOT NULL,
    path VARCHAR(255) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_review_photos_review (review_id, sort_order),
    CONSTRAINT fk_review_photos_review FOREIGN KEY (review_id) REFERENCES product_reviews(id) ON DELETE CASCADE
) ENGINE=InnoDB;
