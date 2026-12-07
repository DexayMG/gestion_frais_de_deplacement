<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../../core/securite.php';

start_session();

function require_auth(?string $requiredRole = null, string $loginPath = '../index.php'): array
{
    if (empty($_SESSION['user']) && utilisateur_id() === null) {
        header('Location: ' . $loginPath);
        exit;
    }

    if (empty($_SESSION['user']) && utilisateur_id() !== null) {
        $stmt = db()->prepare('SELECT id, nom, prenom, email, role, statut FROM utilisateur WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => utilisateur_id()]);
        $row = $stmt->fetch();
        if (!$row || ($row['statut'] ?? 'ACTIF') !== 'ACTIF') {
            deconnecter_utilisateur();
            header('Location: ' . $loginPath);
            exit;
        }
        $_SESSION['user'] = $row;
    }

    $user = $_SESSION['user'];

    if ($requiredRole !== null && ($user['role'] ?? '') !== $requiredRole) {
        refuser('Accès refusé : vous n\'avez pas les droits nécessaires pour accéder à cette page.');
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
