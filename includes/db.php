<?php
function db(): PDO
{
    static $pdo = null;   // remembers the connection, so it's only opened once per page

    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // show a clear error if a query fails
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows come back as ['name' => 'Design A']
                PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements (SQL injection protection)
            ]
        );
    }

    return $pdo;
}