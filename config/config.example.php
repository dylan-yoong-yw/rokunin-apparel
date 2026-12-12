<?php
define('DB_HOST', 'localhost');        // where MySQL runs
define('DB_NAME', 'rokunin');          // database name you created in phpMyAdmin
define('DB_USER', 'root');             // XAMPP default username
define('DB_PASS', '');                 // XAMPP default password is empty
define('BASE_URL', '/rokunin-apparel'); // folder name inside htdocs
define('APP_DEBUG', true); // true on your laptop, false on the live host

// ---------- Package 5: email (PHPMailer SMTP) ----------
// Gmail example: turn on 2-Step Verification, then create an "App password" at
// https://myaccount.google.com/apppasswords and paste the 16 letters below (no spaces).
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);              // 587 = TLS, 465 = SSL
define('SMTP_SECURE', 'tls');          // 'tls' or 'ssl' ('' only for a local test mail server)
define('SMTP_USER', '');               // e.g. rokunin.apparel@gmail.com  (leave '' to turn email off)
define('SMTP_PASS', '');               // the 16-letter app password – NEVER commit the real one
define('MAIL_FROM', '');               // usually the same as SMTP_USER
define('MAIL_FROM_NAME', 'Rokunin Apparel');
define('APP_PUBLIC_URL', 'http://localhost/rokunin-apparel'); // full site address, used for links in emails
