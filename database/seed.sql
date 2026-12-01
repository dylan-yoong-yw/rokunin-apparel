SET NAMES utf8mb4;

INSERT INTO users (full_name, email, phone, password_hash, role) VALUES
('Rokunin Admin', 'admin@rokunin.test',  '0123456789', '$2y$10$OD64sRMVHB6p.YkcA/dgMeZjISEIEcB50jsCZ5ltxfbmsO6mGvbrK', 'admin'),
('Test Member',   'member@rokunin.test', '0198765432', '$2y$10$TnUacGLYHbDf0lGUeqZQG.3VjUmBD9WM7XOf7VQ86DI6RJboi3tzW', 'customer');

INSERT INTO category (name, sort_order) VALUES
('Jerseys', 1), ('Limited Edition', 2), ('Accessories', 3);

INSERT INTO product (category_id, name, base_price) VALUES
(1, 'Rokunin Jersey - Design A', 40.00),
(1, 'Rokunin Jersey - Design B', 45.00),
(2, 'Rokunin Jersey - Design C', 47.00);

INSERT INTO product_size (product_id, size_label, surcharge) VALUES
(1,'S',0),(1,'M',0),(1,'L',0),(1,'XL',0),(1,'2XL',2),(1,'3XL',5),
(2,'S',0),(2,'M',0),(2,'L',0),(2,'XL',0),(2,'2XL',2),(2,'3XL',5),
(3,'S',0),(3,'M',0),(3,'L',0),(3,'XL',0),(3,'2XL',2),(3,'3XL',5);

INSERT INTO settings (setting_key, setting_value) VALUES
('courier_fee', '8.00');