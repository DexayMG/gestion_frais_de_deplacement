<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: creer_utilisateur.php');
    exit;
}

csrf_verifier();

$prenom = trim($_POST['prenom'] ?? '');
$nom = trim($_POST['nom'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$role = $_POST['role'] ?? 'EMPLOYE';
$managerIdRaw = $_POST['manager_id'] ?? '';
$motDePasse = $_POST['mot_de_passe'] ?? '';

$erreurs = [];
$rolesAutorises = ['EMPLOYE', 'MANAGER', 'ADMIN'];

if ($prenom === '') {
    $erreurs[] = 'Le prénom est obligatoire.';
}
if ($nom === '') {
    $erreurs[] = 'Le nom est obligatoire.';
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $erreurs[] = 'Veuillez saisir une adresse e-mail valide.';
}
if (!in_array($role, $rolesAutorises, true)) {
    $erreurs[] = 'Le rôle sélectionné est invalide.';
}
if ($motDePasse === '' || strlen($motDePasse) < 6) {
    $erreurs[] = 'Le mot de passe temporaire doit contenir au moins 6 caractères.';
}

$managerId = null;

if ($role === 'EMPLOYE') {
    if ($managerIdRaw === '' || !ctype_digit($managerIdRaw)) {
        $erreurs[] = 'Pour un employé, le choix d\'un manager est obligatoire.';
    } else {
        $managerId = (int) $managerIdRaw;
        $stmtCheckMgr = $pdo->prepare("SELECT id FROM utilisateur WHERE id = :id AND role = 'MANAGER' AND statut = 'ACTIF'");
        $stmtCheckMgr->execute(['id' => $managerId]);
        if (!$stmtCheckMgr->fetch()) {
            $erreurs[] = 'Le manager sélectionné n\'existe pas ou n\'a pas le rôle Manager.';
        }
    }
} else {
    // Pour MANAGER ou ADMIN, aucun manager hiérarchique n'est rattaché
    $managerId = null;
}

// Vérification de l'unicité de l'e-mail en base
if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $stmtEmail = $pdo->prepare("SELECT id FROM utilisateur WHERE email = :email LIMIT 1");
    $stmtEmail->execute(['email' => $email]);
    if ($stmtEmail->fetch()) {
        $erreurs[] = 'Cette adresse e-mail est déjà associée à un compte.';
    }
}

if (!empty($erreurs)) {
    $_SESSION['form_errors'] = $erreurs;
    $_SESSION['form_old'] = [
        'prenom' => $prenom,
        'nom' => $nom,
        'email' => $email,
        'role' => $role,
        'manager_id' => $managerIdRaw,
        'mot_de_passe' => $motDePasse,
    ];
    header('Location: creer_utilisateur.php');
    exit;
}

$hashMotDePasse = password_hash($motDePasse, PASSWORD_DEFAULT);

$stmtInsert = $pdo->prepare(
    "INSERT INTO utilisateur (prenom, nom, email, mot_de_passe, role, manager_id, statut)
     VALUES (:prenom, :nom, :email, :mot_de_passe, :role, :manager_id, 'ACTIF')"
);

$stmtInsert->execute([
    'prenom' => $prenom,
    'nom' => $nom,
    'email' => $email,
    'mot_de_passe' => $hashMotDePasse,
    'role' => $role,
    'manager_id' => $managerId,
]);

header('Location: liste_utilisateurs.php?created=1');
exit;
