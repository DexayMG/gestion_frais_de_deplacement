<?php

declare(strict_types=1);

require_once __DIR__ . '/../../core/db.php';

$pdo = db();

function start_session(int $lifetime = 0): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']),
        ]);
        session_start();
    }
}
