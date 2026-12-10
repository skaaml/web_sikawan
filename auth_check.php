<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_auth(string $loginUrl = 'login.php'): void
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: ' . $loginUrl);
        exit;
    }
}

function require_role(array $allowedRoles, string $loginUrl = 'login.php', string $fallbackUrl = 'index.php'): void
{
    require_auth($loginUrl);

    if (!in_array($_SESSION['role'], $allowedRoles, true)) {
        header('Location: ' . $fallbackUrl);
        exit;
    }
}