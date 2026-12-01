<?php
// ---------- 1. Escape output (stops XSS) ----------
// Use for EVERYTHING printed from the user or the database, e.g. e($row['name'])
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// ---------- 2. Links that work locally and online ----------
// url('pages/shop.php') gives '/rokunin-apparel/pages/shop.php' on XAMPP, '/pages/shop.php' online
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

// ---------- 3. Redirect to another page ----------
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit; // stop the script so nothing else runs after the redirect
}

// ---------- 4. CSRF protection for forms ----------
// Creates one secret random token per session
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Put csrf_field() inside every form that uses method="post"
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// Call csrf_verify() first thing when handling a POST request
function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Invalid form token. Please refresh the page and try again.');
    }
}

// ---------- 5. Price format ----------
// format_rm(45) gives 'RM45.00'
function format_rm($amount): string
{
    return 'RM' . number_format((float) $amount, 2);
}