-- Package 5 (Payment, Receipt & Email)
-- Run this ONCE in phpMyAdmin (SQL tab) if your database was created before Package 5.
-- New installs get this table from schema.sql automatically.

CREATE TABLE IF NOT EXISTS email_log (
    log_id     INT AUTO_INCREMENT PRIMARY KEY,
    recipient  VARCHAR(150) NOT NULL,
    subject    VARCHAR(200) NOT NULL,
    status     ENUM('sent','failed') NOT NULL,
    attempts   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    last_error VARCHAR(500),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
