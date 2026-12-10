SET NAMES utf8mb4;

-- ---------- Test accounts ----------
INSERT INTO users (full_name, email, phone, password_hash, role) VALUES
('Rokunin Admin', 'admin@rokunin.test',  '0123456789', '$2y$10$OD64sRMVHB6p.YkcA/dgMeZjISEIEcB50jsCZ5ltxfbmsO6mGvbrK', 'admin'),
('Test Member',   'member@rokunin.test', '0198765432', '$2y$10$TnUacGLYHbDf0lGUeqZQG.3VjUmBD9WM7XOf7VQ86DI6RJboi3tzW', 'customer');

-- ---------- Categories = jersey styles ----------
INSERT INTO category (name, sort_order) VALUES
('Roundneck', 1),
('Roundneck Long Sleeve', 2),
('Polo', 3),
('Polo Long Sleeve', 4);

-- ---------- Products: 3 designs x 4 styles ----------
INSERT INTO product (category_id, name, design_lore, base_price, fabric_spec) VALUES
(1, 'Rising Sun - Roundneck', 'A radiant white base with intricate golden patterns that capture the energy of the rising sun. A vertical script runs down the front, while the back carries motifs of nature and tradition, blending cultural heritage with a modern look.', 40.00, 'Lightweight, breathable full-sublimation jersey. White base with gold accents on the collar and sleeves.'),
(2, 'Rising Sun - Roundneck Long Sleeve', 'A radiant white base with intricate golden patterns that capture the energy of the rising sun. A vertical script runs down the front, while the back carries motifs of nature and tradition, blending cultural heritage with a modern look.', 43.00, 'Lightweight, breathable full-sublimation jersey. White base with gold accents on the collar and sleeves.'),
(3, 'Rising Sun - Polo', 'A radiant white base with intricate golden patterns that capture the energy of the rising sun. A vertical script runs down the front, while the back carries motifs of nature and tradition, blending cultural heritage with a modern look.', 45.00, 'Lightweight, breathable full-sublimation jersey. White base with gold accents on the collar and sleeves.'),
(4, 'Rising Sun - Polo Long Sleeve', 'A radiant white base with intricate golden patterns that capture the energy of the rising sun. A vertical script runs down the front, while the back carries motifs of nature and tradition, blending cultural heritage with a modern look.', 47.00, 'Lightweight, breathable full-sublimation jersey. White base with gold accents on the collar and sleeves.'),
(1, 'Kappa - Roundneck', 'Inspired by the calm and harmony of nature: a soft beige base with green nature-inspired patterns and delicate white floral accents on the front and back.', 40.00, 'Comfortable full-sublimation jersey. Beige base with green trim on the collar and sleeves.'),
(2, 'Kappa - Roundneck Long Sleeve', 'Inspired by the calm and harmony of nature: a soft beige base with green nature-inspired patterns and delicate white floral accents on the front and back.', 43.00, 'Comfortable full-sublimation jersey. Beige base with green trim on the collar and sleeves.'),
(3, 'Kappa - Polo', 'Inspired by the calm and harmony of nature: a soft beige base with green nature-inspired patterns and delicate white floral accents on the front and back.', 45.00, 'Comfortable full-sublimation jersey. Beige base with green trim on the collar and sleeves.'),
(4, 'Kappa - Polo Long Sleeve', 'Inspired by the calm and harmony of nature: a soft beige base with green nature-inspired patterns and delicate white floral accents on the front and back.', 47.00, 'Comfortable full-sublimation jersey. Beige base with green trim on the collar and sleeves.'),
(1, 'Path of Flowers - Roundneck', 'A journey of grace and strength: a sleek black base with pink floral patterns and a cascade of cherry blossoms, made for both sport and casual wear.', 40.00, 'Lightweight full-sublimation jersey. Black base with pink accents on the collar and sleeves.'),
(2, 'Path of Flowers - Roundneck Long Sleeve', 'A journey of grace and strength: a sleek black base with pink floral patterns and a cascade of cherry blossoms, made for both sport and casual wear.', 43.00, 'Lightweight full-sublimation jersey. Black base with pink accents on the collar and sleeves.'),
(3, 'Path of Flowers - Polo', 'A journey of grace and strength: a sleek black base with pink floral patterns and a cascade of cherry blossoms, made for both sport and casual wear.', 45.00, 'Lightweight full-sublimation jersey. Black base with pink accents on the collar and sleeves.'),
(4, 'Path of Flowers - Polo Long Sleeve', 'A journey of grace and strength: a sleek black base with pink floral patterns and a cascade of cherry blossoms, made for both sport and casual wear.', 47.00, 'Lightweight full-sublimation jersey. Black base with pink accents on the collar and sleeves.');

-- ---------- Sizes for every product ----------
-- Real price list: 3XL +RM3, 4XL and 5XL +RM5
INSERT INTO product_size (product_id, size_label, surcharge)
SELECT p.product_id, s.size_label, s.surcharge
FROM product p
CROSS JOIN (
    SELECT 'S'   AS size_label, 0.00 AS surcharge, 1 AS sort_key UNION ALL
    SELECT 'M',   0.00, 2 UNION ALL
    SELECT 'L',   0.00, 3 UNION ALL
    SELECT 'XL',  0.00, 4 UNION ALL
    SELECT '2XL', 0.00, 5 UNION ALL
    SELECT '3XL', 3.00, 6 UNION ALL
    SELECT '4XL', 5.00, 7 UNION ALL
    SELECT '5XL', 5.00, 8
) s
ORDER BY p.product_id, s.sort_key;

-- ---------- Product photos ----------
INSERT INTO product_image (product_id, image_path, sort_order) VALUES
(1,  'assets/images/products/rising_sun_roundneck.jpg', 0),
(2,  'assets/images/products/rising_sun_roundneck_long_sleeve.jpg', 0),
(3,  'assets/images/products/rising_sun_polo.jpg', 0),
(4,  'assets/images/products/rising_sun_polo_long_sleeve.jpg', 0),
(5,  'assets/images/products/kappa_roundneck.jpg', 0),
(6,  'assets/images/products/kappa_roundneck_long_sleeve.jpg', 0),
(7,  'assets/images/products/kappa_polo.jpg', 0),
(8,  'assets/images/products/kappa_polo_long_sleeve.jpg', 0),
(9,  'assets/images/products/path_of_flowers_roundneck.jpg', 0),
(10, 'assets/images/products/path_of_flowers_roundneck_long_sleeve.jpg', 0),
(11, 'assets/images/products/path_of_flowers_polo.jpg', 0),
(12, 'assets/images/products/path_of_flowers_polo_long_sleeve.jpg', 0);

-- ---------- Meet-up collection slots (dates relative to import day) ----------
INSERT INTO collection_slot (location, slot_time) VALUES
('UNIMAS - Centre for Student Affairs', DATE_ADD(CURDATE(), INTERVAL 3 DAY) + INTERVAL 17 HOUR),
('UNIMAS - Library Entrance',           DATE_ADD(CURDATE(), INTERVAL 7 DAY) + INTERVAL 12 HOUR);

-- ---------- Settings ----------
INSERT INTO settings (setting_key, setting_value) VALUES
('courier_fee', '8.00');