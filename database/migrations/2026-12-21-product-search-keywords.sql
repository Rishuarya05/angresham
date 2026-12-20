-- AngResham — 2026-12-21: search keywords per saree (Admin → Products → "Search keywords").
-- A customer who types one of them sees that saree first. Safe to re-run. Works on MySQL and MariaDB.
-- Run it from the admin panel ("Update database"), or import it into the site's database in phpMyAdmin.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE products ADD COLUMN keywords VARCHAR(500) NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'keywords');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
