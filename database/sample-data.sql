-- =====================================================
--  AngResham — Sample Catalogue Data
--  Run AFTER angresham.sql
--  Images use the bundled SVG placeholder generator so the
--  storefront looks complete before real photos are uploaded.
-- =====================================================

USE angresham_db;

-- ---------- PRODUCTS ----------
-- category_id: 1=Silk 2=Cotton 3=Banarasi 4=Wedding 5=Party 6=Daily

INSERT INTO products
(category_id, name, slug, sku, short_description, description, fabric, color, blouse_color, saree_length, blouse_piece_available, occasion, care_instructions, mrp, selling_price, stock_quantity, status, is_featured)
VALUES
(1, 'Kanjivaram Pure Silk Saree', 'kanjivaram-pure-silk-saree', 'AR-SLK-001',
 'Handwoven Kanjivaram silk with temple-border zari.',
 'A timeless Kanjivaram woven by master artisans, finished with a rich contrast pallu and pure zari temple border. Drapes beautifully for weddings and festive occasions.',
 'Pure Silk', 'Maroon', 'Gold', '6.3 m (with blouse)', 1, 'Wedding', 'Dry clean only', 12999.00, 8499.00, 12, 'active', 1),

(1, 'Mysore Soft Silk Saree', 'mysore-soft-silk-saree', 'AR-SLK-002',
 'Feather-light Mysore silk with a subtle sheen.',
 'Lightweight Mysore silk with a smooth fall and delicate gold border. An everyday luxury that carries from office to evening with ease.',
 'Mysore Silk', 'Rose Pink', 'Rose Pink', '5.5 m', 1, 'Festive', 'Dry clean recommended', 5999.00, 3999.00, 20, 'active', 0),

(2, 'Handloom Cotton Saree', 'handloom-cotton-saree', 'AR-COT-001',
 'Breathable handloom cotton for all-day grace.',
 'Pure handloom cotton with a crisp texture and woven stripe border. Soft, breathable and perfect for daily and casual wear.',
 'Handloom Cotton', 'Beige', 'Maroon', '5.5 m', 1, 'Daily', 'Machine wash gentle', 2499.00, 1499.00, 35, 'active', 0),

(2, 'Jamdani Cotton Saree', 'jamdani-cotton-saree', 'AR-COT-002',
 'Traditional Jamdani motifs on fine cotton.',
 'Intricate Jamdani weave with floral buttis across a fine cotton body. A heritage drape that feels light yet elegant.',
 'Cotton Jamdani', 'Ivory', 'Maroon', '5.5 m', 1, 'Casual', 'Hand wash cold', 3499.00, 2299.00, 18, 'active', 0),

(3, 'Banarasi Katan Silk Saree', 'banarasi-katan-silk-saree', 'AR-BAN-001',
 'Pure Banarasi Katan silk with all-over zari jaal.',
 'A regal Banarasi in pure Katan silk featuring an all-over zari jaal and a richly woven pallu. The heirloom your wardrobe deserves.',
 'Katan Silk', 'Deep Maroon', 'Gold', '6.3 m (with blouse)', 1, 'Wedding', 'Dry clean only', 15999.00, 10999.00, 8, 'active', 1),

(3, 'Banarasi Georgette Saree', 'banarasi-georgette-saree', 'AR-BAN-002',
 'Soft Banarasi georgette with floral zari.',
 'Lightweight Banarasi georgette with delicate floral zari work, designed for a graceful, fluid drape at receptions and parties.',
 'Georgette', 'Wine', 'Wine', '5.5 m', 1, 'Party', 'Dry clean only', 7999.00, 5499.00, 15, 'active', 0),

(4, 'Bridal Red Zari Saree', 'bridal-red-zari-saree', 'AR-WED-001',
 'Opulent bridal red with heavy zari work.',
 'An opulent bridal saree in classic red, lavished with heavy zari and a grand pallu. Crafted to make your wedding day unforgettable.',
 'Art Silk', 'Bridal Red', 'Red', '6.3 m (with blouse)', 1, 'Wedding', 'Dry clean only', 18999.00, 12999.00, 6, 'active', 1),

(4, 'Royal Maroon Wedding Saree', 'royal-maroon-wedding-saree', 'AR-WED-002',
 'Regal maroon with gold woven border.',
 'A regal maroon wedding saree with an ornate gold woven border and embellished pallu, balancing tradition with modern shine.',
 'Silk Blend', 'Maroon', 'Gold', '6.3 m (with blouse)', 1, 'Wedding', 'Dry clean only', 13999.00, 9499.00, 10, 'active', 0),

(5, 'Sequin Shimmer Party Saree', 'sequin-shimmer-party-saree', 'AR-PTY-001',
 'All-over sequin shimmer for evening glamour.',
 'Catch the light in this all-over sequin saree with a soft net body and ready-to-wear ease. Made for parties and celebrations.',
 'Net', 'Rose Gold', 'Rose Gold', '5.5 m', 1, 'Party', 'Dry clean only', 6999.00, 4299.00, 22, 'active', 1),

(5, 'Georgette Ruffle Party Saree', 'georgette-ruffle-party-saree', 'AR-PTY-002',
 'Flowy georgette with a chic ruffle border.',
 'A contemporary georgette saree with a flowing ruffle border and subtle sheen — effortless glamour for cocktail evenings.',
 'Georgette', 'Blush Pink', 'Blush Pink', '5.5 m', 1, 'Party', 'Hand wash cold', 4499.00, 2999.00, 25, 'active', 0),

(6, 'Soft Cotton Daily Saree', 'soft-cotton-daily-saree', 'AR-DLY-001',
 'Easy-care cotton for comfortable everyday wear.',
 'A soft, easy-care cotton saree with a minimal woven border. Lightweight and comfortable for everyday grace.',
 'Cotton', 'Sage Green', 'Maroon', '5.5 m', 1, 'Daily', 'Machine wash gentle', 1799.00, 999.00, 40, 'active', 0),

(6, 'Linen Blend Daily Saree', 'linen-blend-daily-saree', 'AR-DLY-002',
 'Textured linen blend with an understated border.',
 'A textured linen-blend saree with a refined, understated border. Currently sold out — restocking soon.',
 'Linen Blend', 'Powder Blue', 'Navy', '5.5 m', 1, 'Daily', 'Hand wash cold', 2299.00, 1399.00, 0, 'out_of_stock', 0);

-- ---------- PRODUCT IMAGES ----------
-- Two placeholder images per product (primary + one alternate angle).
-- The placeholder generator colours each card from the &c seed.

INSERT INTO product_images (product_id, image_url, alt_text, is_primary, sort_order) VALUES
(1, 'assets/images/placeholder.php?c=2&name=Kanjivaram+Silk', 'Kanjivaram Pure Silk Saree', 1, 1),
(1, 'assets/images/placeholder.php?c=3&name=Kanjivaram+Pallu', 'Kanjivaram pallu detail', 0, 2),
(2, 'assets/images/placeholder.php?c=0&name=Mysore+Silk', 'Mysore Soft Silk Saree', 1, 1),
(2, 'assets/images/placeholder.php?c=4&name=Mysore+Border', 'Mysore silk border', 0, 2),
(3, 'assets/images/placeholder.php?c=1&name=Handloom+Cotton', 'Handloom Cotton Saree', 1, 1),
(3, 'assets/images/placeholder.php?c=5&name=Cotton+Weave', 'Handloom weave detail', 0, 2),
(4, 'assets/images/placeholder.php?c=5&name=Jamdani+Cotton', 'Jamdani Cotton Saree', 1, 1),
(4, 'assets/images/placeholder.php?c=1&name=Jamdani+Buttis', 'Jamdani buttis', 0, 2),
(5, 'assets/images/placeholder.php?c=2&name=Banarasi+Katan', 'Banarasi Katan Silk Saree', 1, 1),
(5, 'assets/images/placeholder.php?c=3&name=Banarasi+Jaal', 'Banarasi zari jaal', 0, 2),
(6, 'assets/images/placeholder.php?c=4&name=Banarasi+Georgette', 'Banarasi Georgette Saree', 1, 1),
(6, 'assets/images/placeholder.php?c=2&name=Floral+Zari', 'Floral zari detail', 0, 2),
(7, 'assets/images/placeholder.php?c=2&name=Bridal+Red+Zari', 'Bridal Red Zari Saree', 1, 1),
(7, 'assets/images/placeholder.php?c=4&name=Bridal+Pallu', 'Bridal pallu detail', 0, 2),
(8, 'assets/images/placeholder.php?c=3&name=Royal+Maroon', 'Royal Maroon Wedding Saree', 1, 1),
(8, 'assets/images/placeholder.php?c=2&name=Gold+Border', 'Gold woven border', 0, 2),
(9, 'assets/images/placeholder.php?c=4&name=Sequin+Shimmer', 'Sequin Shimmer Party Saree', 1, 1),
(9, 'assets/images/placeholder.php?c=0&name=Sequin+Detail', 'Sequin detail', 0, 2),
(10, 'assets/images/placeholder.php?c=0&name=Georgette+Ruffle', 'Georgette Ruffle Party Saree', 1, 1),
(10, 'assets/images/placeholder.php?c=4&name=Ruffle+Border', 'Ruffle border', 0, 2),
(11, 'assets/images/placeholder.php?c=1&name=Soft+Cotton', 'Soft Cotton Daily Saree', 1, 1),
(11, 'assets/images/placeholder.php?c=5&name=Cotton+Border', 'Cotton border', 0, 2),
(12, 'assets/images/placeholder.php?c=5&name=Linen+Blend', 'Linen Blend Daily Saree', 1, 1),
(12, 'assets/images/placeholder.php?c=1&name=Linen+Texture', 'Linen texture', 0, 2);

-- ---------- SAMPLE BANNERS ----------
INSERT INTO banners (title, subtitle, image_url, redirect_url, position, sort_order, status) VALUES
('Festive Edit', 'Up to 40% off on handpicked silks', 'assets/images/placeholder.php?c=3&name=Festive+Edit', 'products/', 'home_top', 1, 'active');

-- ---------- SAMPLE COUPON ----------
INSERT INTO coupons (code, title, description, discount_type, discount_value, min_order_amount, max_discount_amount, usage_limit, status) VALUES
('WELCOME10', 'Welcome Offer', '10% off your first order', 'percentage', 10.00, 1499.00, 1000.00, 1000, 'active');
