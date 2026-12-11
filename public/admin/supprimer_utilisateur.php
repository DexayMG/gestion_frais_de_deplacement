<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: liste_utilisateurs.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    $_SESSION['flash_error'] = "Jeton de sécurité invalide. Veuillez réessayer.";
    header('Location: liste_utilisateurs.php');
    exit;
}

$targetId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$targetId) {
    $_SESSION['flash_error'] = "Identifiant utilisateur invalide.";
    header('Location: liste_utilisateurs.php');
    exit;
}

// 1. Empêcher l'administrateur connecté de se supprimer lui-même
$currentUserId = (int) ($_SESSION['user_id'] ?? $_SESSION['utilisateur_id'] ?? 0);
if ($currentUserId > 0 && $targetId === $currentUserId) {
    $_SESSION['flash_error'] = "Suppression refusée : vous ne pouvez pas supprimer votre propre compte administrateur.";
    header('Location: liste_utilisateurs.php');
    exit;
}

// 2. Vérifier si l'utilisateur possède des missions (et par extension des frais liés aux missions)
$stmtMissions = $pdo->prepare("SELECT COUNT(*) FROM mission WHERE employe_id = :id");
$stmtMissions->execute(['id' => $targetId]);
$nbMissions = (int) $stmtMissions->fetchColumn();

if ($nbMissions > 0) {
    $_SESSION['flash_error'] = "Suppression refusée : cet utilisateur possède {$nbMissions} mission(s) ou des frais enregistrés.";
    header('Location: liste_utilisateurs.php');
    exit;
}

// 3. Vérifier si le manager encadre encore des employés
$stmtSubordonnes = $pdo->prepare("SELECT COUNT(*) FROM utilisateur WHERE manager_id = :id");
$stmtSubordonnes->execute(['id' => $targetId]);
$nbSubordonnes = (int) $stmtSubordonnes->fetchColumn();

if ($nbSubordonnes > 0) {
    $_SESSION['flash_error'] = "Suppression refusée : ce manager encadre encore {$nbSubordonnes} employé(s).";
    header('Location: liste_utilisateurs.php');
    exit;
}

// 4. Vérifier si le manager a déjà effectué des validations
$stmtValidations = $pdo->prepare("SELECT COUNT(*) FROM validation WHERE manager_id = :id");
$stmtValidations->execute(['id' => $targetId]);
if ((int) $stmtValidations->fetchColumn() > 0) {
    $_SESSION['flash_error'] = "Suppression refusée : ce manager possède un historique de validation de frais.";
    header('Location: liste_utilisateurs.php');
    exit;
}

// Suppression autorisée
$stmtDelete = $pdo->prepare("DELETE FROM utilisateur WHERE id = :id");
$stmtDelete->execute(['id' => $targetId]);

$_SESSION['flash_success'] = "L'utilisateur a été supprimé avec succès.";
header('Location: liste_utilisateurs.php');
exit;
