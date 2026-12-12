SET NAMES utf8mb4;

CREATE TABLE users (
    user_id         INT AUTO_INCREMENT PRIMARY KEY,
    full_name       VARCHAR(100) NOT NULL,
    email           VARCHAR(150) NOT NULL UNIQUE,
    phone           VARCHAR(15)  NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('customer','admin') NOT NULL DEFAULT 'customer',
    institution     VARCHAR(100),
    default_address TEXT,
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- NEW: wrong password count (NFR-09)
    locked_until    DATETIME NULL,                        -- NEW: account locked until this time (NFR-09)
    created_at      DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- NEW: one-time password reset links (FR-03)
CREATE TABLE password_resets (
    user_id    INT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE category (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(60) NOT NULL UNIQUE,
    sort_order  INT DEFAULT 0,
    is_active   TINYINT(1) DEFAULT 1
);

CREATE TABLE product (
    product_id  INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT,
    name        VARCHAR(100) NOT NULL,
    design_lore TEXT,
    base_price  DECIMAL(8,2) NOT NULL,
    fabric_spec TEXT,
    is_active   TINYINT(1) DEFAULT 1,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES category(category_id) ON DELETE SET NULL
);

CREATE TABLE product_image (
    image_id   INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    sort_order INT DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES product(product_id) ON DELETE CASCADE
);

CREATE TABLE product_size (
    size_id    INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    size_label VARCHAR(10) NOT NULL,
    surcharge  DECIMAL(6,2) DEFAULT 0,
    chest_cm   DECIMAL(5,1),
    length_cm  DECIMAL(5,1),
    FOREIGN KEY (product_id) REFERENCES product(product_id) ON DELETE CASCADE
);

CREATE TABLE collection_slot (
    slot_id   INT AUTO_INCREMENT PRIMARY KEY,
    location  VARCHAR(150) NOT NULL,
    slot_time DATETIME NOT NULL,
    is_active TINYINT(1) DEFAULT 1
);

CREATE TABLE orders (
    order_id         INT AUTO_INCREMENT PRIMARY KEY,
    order_code       VARCHAR(20) NOT NULL UNIQUE,
    user_id          INT NOT NULL,
    delivery_method  ENUM('meetup','courier') NOT NULL,
    slot_id          INT,
    delivery_address TEXT,
    delivery_fee     DECIMAL(8,2) DEFAULT 0,
    total_amount     DECIMAL(10,2) NOT NULL,
    status           ENUM('pending_payment','payment_submitted','confirmed',
                          'in_production','ready','completed','cancelled')
                     DEFAULT 'pending_payment',
    tracking_no      VARCHAR(50),
    created_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (slot_id) REFERENCES collection_slot(slot_id) ON DELETE SET NULL
);

CREATE TABLE order_item (
    item_id    INT AUTO_INCREMENT PRIMARY KEY,
    order_id   INT NOT NULL,
    product_id INT NOT NULL,
    size_id    INT NOT NULL,
    quantity   INT NOT NULL,
    unit_price DECIMAL(8,2) NOT NULL,
    FOREIGN KEY (order_id)   REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES product(product_id),
    FOREIGN KEY (size_id)    REFERENCES product_size(size_id)
);

CREATE TABLE payment (
    payment_id    INT AUTO_INCREMENT PRIMARY KEY,
    order_id      INT NOT NULL,
    proof_path    VARCHAR(255) NOT NULL,
    reference_no  VARCHAR(30) NOT NULL,
    status        ENUM('submitted','verified','rejected') DEFAULT 'submitted',
    verified_by   INT,
    verified_at   DATETIME,
    reject_reason VARCHAR(255),
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)    REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (verified_by) REFERENCES users(user_id) ON DELETE SET NULL
);

CREATE TABLE review (
    review_id  INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    product_id INT NOT NULL,
    order_id   INT NOT NULL,
    rating     TINYINT NOT NULL,
    comment    VARCHAR(500) NOT NULL,
    photo_path VARCHAR(255),
    is_visible TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES product(product_id) ON DELETE CASCADE,
    FOREIGN KEY (order_id)   REFERENCES orders(order_id) ON DELETE CASCADE
);

CREATE TABLE inquiry (
    inquiry_id   INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT,
    name         VARCHAR(100) NOT NULL,
    email        VARCHAR(150) NOT NULL,
    inquiry_type ENUM('Order Update','Product Question','Other') NOT NULL,
    order_id     INT,
    message      TEXT NOT NULL,
    status       ENUM('New','In Progress','Resolved') DEFAULT 'New',
    admin_reply  TEXT,
    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL
);

CREATE TABLE bulk_inquiry (
    bulk_id        INT AUTO_INCREMENT PRIMARY KEY,
    rep_name       VARCHAR(100) NOT NULL,
    organisation   VARCHAR(150) NOT NULL,
    email          VARCHAR(150) NOT NULL,
    phone          VARCHAR(15) NOT NULL,
    design_request TEXT NOT NULL,
    est_quantity   INT NOT NULL,
    size_breakdown TEXT,
    required_date  DATE NOT NULL,
    status         ENUM('New','Quoted','Accepted','Declined') DEFAULT 'New',
    quoted_price   DECIMAL(10,2),
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE settings (
    setting_key   VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL
);

-- Package 5: log of every email sent or failed (IR-08, NFR-23)
CREATE TABLE email_log (
    log_id     INT AUTO_INCREMENT PRIMARY KEY,
    recipient  VARCHAR(150) NOT NULL,
    subject    VARCHAR(200) NOT NULL,
    status     ENUM('sent','failed') NOT NULL,
    attempts   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    last_error VARCHAR(500),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
