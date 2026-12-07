<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

start_session();

function require_auth(?string $requiredRole = null, string $loginPath = '../index.php'): array
{
    if (empty($_SESSION['user'])) {
        header('Location: ' . $loginPath);
        exit;
    }

    $user = $_SESSION['user'];

    if ($requiredRole !== null && ($user['role'] ?? '') !== $requiredRole) {
        http_response_code(403);
        die('Accès refusé : vous n\'avez pas les droits nécessaires pour accéder à cette page.');
    }

    return $user;
}

function redirect_by_role(string $role): never
{
    $target = match ($role) {
        'ADMIN'   => 'admin/liste_utilisateurs.php',
        'EMPLOYE' => 'employe/dashboard.php',
        'MANAGER' => 'manager/dashboard.php',
        default   => 'index.php',
    };

    header('Location: ' . $target);
    exit;
}
