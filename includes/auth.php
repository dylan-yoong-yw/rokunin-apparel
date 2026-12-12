<?php
// ---------- Who is logged in? ----------
// Returns the logged-in user as an array, or null for a public user
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

// ---------- Log in / log out ----------
// Call AFTER password_verify() succeeds. $user is the row from the users table.
function login_user(array $user): void
{
    session_regenerate_id(true); // new session ID at login, stops session fixation attacks
    $_SESSION['user'] = [
        'user_id'   => (int) $user['user_id'],
        'full_name' => $user['full_name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
    ];
}

function logout_user(): void
{
    $_SESSION = [];       // clear all session data
    session_destroy();    // delete the session on the server
}

// ---------- Page protection ----------
// Put at the TOP of a members-only page, before any HTML: require_login();
function require_login(): void
{
    if (!is_logged_in()) {
        redirect('pages/login.php');
    }
}

// Put at the TOP of every admin page, before any HTML: require_admin();
function require_admin(): void
{
    if (!is_logged_in()) {
        redirect('pages/login.php');
    }
    if (!is_admin()) {
        http_response_code(403);
        exit('403 - Access denied. Administrators only.');
    }
}