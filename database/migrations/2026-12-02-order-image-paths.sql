-- AngResham — 2026-12-02: order item photos stored as site-relative paths
-- Older orders saved the photo as a display URL that included the site folder
-- (e.g. "/AngResham/assets/uploads/products/p5_ab12.webp"). On a site that lives in a
-- sub-folder that folder was added twice and the photo showed as broken, and the
-- "keep photos that past orders show" protection didn't recognise them.
-- This keeps only the "assets/…" part. Full https:// links are left alone.
-- Safe to re-run.

USE angresham_db;

UPDATE order_items
   SET product_image = SUBSTRING(product_image, LOCATE('assets/', product_image))
 WHERE product_image LIKE '%/assets/%'
   AND product_image NOT LIKE 'http%'
   AND product_image NOT LIKE 'assets/%';
