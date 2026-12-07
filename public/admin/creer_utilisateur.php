<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

// Récupération de la liste des managers actifs pour le menu déroulant
$stmtManagers = $pdo->prepare(
    "SELECT id, prenom, nom FROM utilisateur WHERE role = 'MANAGER' AND statut = 'ACTIF' ORDER BY prenom ASC, nom ASC"
);
$stmtManagers->execute();
$managers = $stmtManagers->fetchAll();

// Récupération des éventuels messages d'erreur ou anciennes valeurs après redirection
$erreurs = $_SESSION['form_errors'] ?? [];
$old = $_SESSION['form_old'] ?? [
    'prenom' => '',
    'nom' => '',
    'email' => '',
    'role' => 'EMPLOYE',
    'manager_id' => '',
    'mot_de_passe' => 'Tmp-' . substr(bin2hex(random_bytes(4)), 0, 7) . '!1',
];

unset($_SESSION['form_errors'], $_SESSION['form_old']);

$succes = $_GET['success'] ?? null;
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Créer un utilisateur — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Créer un utilisateur</h1>
                <p>Le compte est créé par l'administrateur ; l'utilisateur changera son mot de passe à la première connexion.</p>
            </div>
        </header>

        <div class="container">
            <?php if ($succes === '1'): ?>
                <div class="alert alert-success">
                    Le compte utilisateur a bien été créé.
                </div>
            <?php endif; ?>

            <?php if (!empty($erreurs)): ?>
                <div class="alert alert-error">
                    <strong>Veuillez corriger les erreurs suivantes :</strong>
                    <ul style="margin-top: 6px; margin-left: 18px;">
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form action="traitement_creation.php" method="post" class="form-layout" id="form-creer-utilisateur">
                <?= csrf_champ() ?>
                <!-- Colonne gauche : Informations du compte -->
                <div class="card">
                    <h2 class="card-title">Informations du compte</h2>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prenom">Prénom *</label>
                            <input
                                type="text"
                                id="prenom"
                                name="prenom"
                                class="form-control"
                                placeholder="Ex. Kenza"
                                value="<?= htmlspecialchars($old['prenom'], ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="nom">Nom *</label>
                            <input
                                type="text"
                                id="nom"
                                name="nom"
                                class="form-control"
                                placeholder="Ex. Alaoui"
                                value="<?= htmlspecialchars($old['nom'], ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email">Adresse e-mail * (unique)</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="nom.prenom@entreprise.ma"
                            value="<?= htmlspecialchars($old['email'], ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Rôle *</label>
                        <div class="role-grid">
                            <div class="role-option">
                                <input
                                    type="radio"
                                    id="role_employe"
                                    name="role"
                                    value="EMPLOYE"
                                    <?= ($old['role'] === 'EMPLOYE') ? 'checked' : '' ?>
                                >
                                <label for="role_employe">Employé</label>
                            </div>

                            <div class="role-option">
                                <input
                                    type="radio"
                                    id="role_manager"
                                    name="role"
                                    value="MANAGER"
                                    <?= ($old['role'] === 'MANAGER') ? 'checked' : '' ?>
                                >
                                <label for="role_manager">Manager</label>
                            </div>

                            <div class="role-option">
                                <input
                                    type="radio"
                                    id="role_admin"
                                    name="role"
                                    value="ADMIN"
                                    <?= ($old['role'] === 'ADMIN') ? 'checked' : '' ?>
                                >
                                <label for="role_admin">Administrateur</label>
                            </div>
                        </div>
                    </div>

                    <!-- Champ Manager rattaché : obligatoire uniquement pour EMPLOYE -->
                    <div class="form-group" id="manager-group">
                        <label for="manager_id">Manager rattaché *</label>
                        <select id="manager_id" name="manager_id" class="form-control">
                            <option value="">-- Sélectionner un manager --</option>
                            <?php foreach ($managers as $manager): ?>
                                <?php
                                $mgrId = (string) $manager['id'];
                                $selected = ((string) $old['manager_id'] === $mgrId) ? 'selected' : '';
                                $libelle = $manager['prenom'] . ' ' . $manager['nom'];
                                ?>
                                <option value="<?= htmlspecialchars($mgrId, ENT_QUOTES, 'UTF-8') ?>" <?= $selected ?>>
                                    <?= htmlspecialchars($libelle, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 6px;">
                        <label for="mot_de_passe">Mot de passe temporaire *</label>
                        <input
                            type="text"
                            id="mot_de_passe"
                            name="mot_de_passe"
                            class="form-control"
                            value="<?= htmlspecialchars($old['mot_de_passe'], ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                    </div>

                    <p class="security-note">
                        🔒 Le mot de passe est stocké haché (password_hash) et ne sera plus affiché.
                    </p>

                    <div class="form-actions">
                        <a href="liste_utilisateurs.php" class="btn btn-secondary">Annuler</a>
                        <button type="submit" class="btn btn-primary">Créer le compte</button>
                    </div>
                </div>

                <!-- Colonne droite : Aide sur les rôles -->
                <div class="card">
                    <h2 class="card-title">Que peut faire chaque rôle ?</h2>

                    <div class="role-help-item">
                        <span class="badge badge-employe">Employé</span>
                        <p>Crée ses missions, déclare ses frais, joint ses justificatifs et suit ses remboursements.</p>
                    </div>

                    <div class="role-help-item">
                        <span class="badge badge-manager">Manager</span>
                        <p>Consulte les frais de son équipe, les valide ou les refuse avec un commentaire.</p>
                    </div>

                    <div class="role-help-item" style="margin-bottom: 0;">
                        <span class="badge badge-admin">Administrateur</span>
                        <p>Gère les comptes, les catégories de frais, les statistiques et les rapports.</p>
                    </div>
                </div>
            </form>
        </div>
    </main>

    <script>
        const roleRadios = document.querySelectorAll('input[name="role"]');
        const managerGroup = document.getElementById('manager-group');
        const managerSelect = document.getElementById('manager_id');

        function toggleManagerField() {
            const selectedRole = document.querySelector('input[name="role"]:checked')?.value;
            if (selectedRole === 'EMPLOYE') {
                managerGroup.style.display = 'block';
                managerSelect.required = true;
            } else {
                managerGroup.style.display = 'none';
                managerSelect.required = false;
                managerSelect.value = '';
            }
        }

        roleRadios.forEach((radio) => {
            radio.addEventListener('change', toggleManagerField);
        });

        // Initialisation au chargement de la page
        toggleManagerField();
    </script>
</body>
</html>
