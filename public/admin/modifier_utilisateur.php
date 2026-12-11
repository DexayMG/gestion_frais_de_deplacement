<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    $_SESSION['flash_error'] = "Identifiant d'utilisateur invalide.";
    header('Location: liste_utilisateurs.php');
    exit;
}

// Charger l'utilisateur cible
$stmt = $pdo->prepare("SELECT id, nom, prenom, email, role, manager_id FROM utilisateur WHERE id = :id");
$stmt->execute(['id' => $id]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION['flash_error'] = "Utilisateur introuvable.";
    header('Location: liste_utilisateurs.php');
    exit;
}

// Liste des managers disponibles (en excluant l'utilisateur en cours d'édition)
$stmtManagers = $pdo->prepare("SELECT id, nom, prenom FROM utilisateur WHERE role = 'MANAGER' AND id != :id ORDER BY nom ASC");
$stmtManagers->execute(['id' => $id]);
$managers = $stmtManagers->fetchAll();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Erreur de validation CSRF.');
    }

    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? '';
    $managerId = !empty($_POST['manager_id']) ? (int) $_POST['manager_id'] : null;

    if ($nom === '' || $prenom === '') {
        $errors[] = "Le nom et le prénom sont obligatoires.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "L'adresse e-mail n'est pas valide.";
    }
    if (!in_array($role, ['EMPLOYE', 'MANAGER', 'ADMIN'], true)) {
        $errors[] = "Rôle sélectionné invalide.";
    }

    // Critère d'acceptation : Un manager ne peut pas être son propre manager
    if ($managerId !== null && $managerId === $id) {
        $errors[] = "Un utilisateur ne peut pas être son propre manager.";
    }

    if ($role === 'EMPLOYE' && $managerId === null) {
        $errors[] = "Veuillez rattacher un manager à cet employé.";
    }
    if ($role !== 'EMPLOYE') {
        $managerId = null;
    }

    // Unicité de l'e-mail
    $stmtCheckEmail = $pdo->prepare("SELECT COUNT(*) FROM utilisateur WHERE email = :email AND id != :id");
    $stmtCheckEmail->execute(['email' => $email, 'id' => $id]);
    if ((int) $stmtCheckEmail->fetchColumn() > 0) {
        $errors[] = "Cette adresse e-mail est déjà utilisée par un autre compte.";
    }

    if (empty($errors)) {
        $update = $pdo->prepare(
            "UPDATE utilisateur
             SET nom = :nom, prenom = :prenom, email = :email, role = :role, manager_id = :manager_id
             WHERE id = :id"
        );
        $update->execute([
            'nom'        => $nom,
            'prenom'     => $prenom,
            'email'      => $email,
            'role'       => $role,
            'manager_id' => $managerId,
            'id'         => $id,
        ]);

        $_SESSION['flash_success'] = "Les informations de {$prenom} {$nom} ont été mises à jour.";
        header('Location: liste_utilisateurs.php');
        exit;
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier un utilisateur — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
    <style>
        .form-card { background: #fff; border: 1px solid var(--border-color, #e2e8f0); border-radius: 12px; padding: 28px; max-width: 560px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
        .form-group input, .form-group select { width: 100%; padding: 10px 12px; border: 1px solid var(--border-color, #cbd5e1); border-radius: 8px; font-size: 14px; box-sizing: border-box; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Modifier un utilisateur</h1>
                <p>Mettre à jour les informations et le manager rattaché.</p>
            </div>
            <a href="liste_utilisateurs.php" class="btn">← Retour à la liste</a>
        </header>

        <div class="container">
            <div class="form-card">
                <?php if (!empty($errors)): ?>
                    <div class="alert-error">
                        <ul style="margin: 0; padding-left: 18px;">
                            <?php foreach ($errors as $err): ?>
                                <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="form-group">
                        <label for="prenom">Prénom</label>
                        <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($_POST['prenom'] ?? (string) $user['prenom'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="nom">Nom</label>
                        <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($_POST['nom'] ?? (string) $user['nom'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Adresse e-mail</label>
                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? (string) $user['email'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="role">Rôle</label>
                        <?php $currentRole = $_POST['role'] ?? (string) $user['role']; ?>
                        <select id="role" name="role" onchange="toggleManagerField()">
                            <option value="EMPLOYE" <?= $currentRole === 'EMPLOYE' ? 'selected' : '' ?>>Employé</option>
                            <option value="MANAGER" <?= $currentRole === 'MANAGER' ? 'selected' : '' ?>>Manager</option>
                            <option value="ADMIN" <?= $currentRole === 'ADMIN' ? 'selected' : '' ?>>Administrateur</option>
                        </select>
                    </div>

                    <div class="form-group" id="manager-group">
                        <label for="manager_id">Manager rattaché</label>
                        <?php $currentManager = $_POST['manager_id'] ?? $user['manager_id']; ?>
                        <select id="manager_id" name="manager_id">
                            <option value="">-- Sélectionner un manager --</option>
                            <?php foreach ($managers as $m): ?>
                                <option value="<?= (int) $m['id'] ?>" <?= (string) $currentManager === (string) $m['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($m['prenom'] . ' ' . $m['nom'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="margin-top: 24px; display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                        <a href="liste_utilisateurs.php" class="btn">Annuler</a>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <script>
        function toggleManagerField() {
            const role = document.getElementById('role').value;
            document.getElementById('manager-group').style.display = (role === 'EMPLOYE') ? 'block' : 'none';
        }
        toggleManagerField();
    </script>
</body>
</html>
