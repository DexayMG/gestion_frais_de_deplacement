<?php

declare(strict_types=1);

// US-03 : changer mon mot de passe (commun aux trois rôles). Nom, prénom et e-mail ne sont pas modifiables.
// Inclus par public/{employe,manager,admin}/profil.php, une fois le contrôle d'accès passé ($currentUser).

$pdo    = db();
$userId = (int) $currentUser['id'];

$libellesRole = [
    'ADMIN'   => 'Administrateur',
    'MANAGER' => 'Manager',
    'EMPLOYE' => 'Employé',
];

// ----------------------------------------------------------------------------
// Traitement du formulaire (Post / Redirect / Get)
// ----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();

    $action  = (string) ($_POST['action'] ?? '');
    $erreurs = [];

    if ($action === 'mot_de_passe') {
        $actuel       = (string) ($_POST['mot_de_passe_actuel'] ?? '');
        $nouveau      = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
        $confirmation = (string) ($_POST['confirmation'] ?? '');

        $stmt = $pdo->prepare('SELECT mot_de_passe FROM utilisateur WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $hashActuel = (string) $stmt->fetchColumn();

        if ($actuel === '' || !verifier_mot_de_passe($actuel, $hashActuel)) {
            $erreurs[] = 'Le mot de passe actuel est incorrect.';
        }
        if (strlen($nouveau) < 8) {
            $erreurs[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($nouveau) > 72) {
            $erreurs[] = 'Le nouveau mot de passe ne doit pas dépasser 72 caractères.';
        }
        if ($nouveau !== $confirmation) {
            $erreurs[] = 'La confirmation ne correspond pas au nouveau mot de passe.';
        }
        if ($nouveau !== '' && $nouveau === $actuel) {
            $erreurs[] = 'Le nouveau mot de passe doit être différent de l\'actuel.';
        }

        if (empty($erreurs)) {
            $pdo->prepare('UPDATE utilisateur SET mot_de_passe = :hash WHERE id = :id')
                ->execute(['hash' => hacher_mot_de_passe($nouveau), 'id' => $userId]);

            session_regenerate_id(true); // nouvel identifiant de session après un changement sensible

            $_SESSION['profil_flash'] = ['type' => 'success', 'messages' => ['Votre mot de passe a été modifié.']];
            header('Location: profil.php');
            exit;
        }
    } else {
        $erreurs[] = 'Action inconnue.';
    }

    // Erreurs : retour au formulaire (les mots de passe saisis ne sont jamais conservés)
    $_SESSION['profil_flash'] = ['type' => 'error', 'messages' => $erreurs];
    header('Location: profil.php');
    exit;
}

// ----------------------------------------------------------------------------
// Affichage
// ----------------------------------------------------------------------------
$flash = $_SESSION['profil_flash'] ?? null;
unset($_SESSION['profil_flash']);

$stmt = $pdo->prepare('SELECT role FROM utilisateur WHERE id = :id');
$stmt->execute(['id' => $userId]);
$profil = $stmt->fetch();

if (!$profil) {
    deconnecter_utilisateur();
    header('Location: ../index.php');
    exit;
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon profil — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../../public/css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Mon profil</h1>
                <p>Votre rôle : <?= e($libellesRole[$profil['role']] ?? (string) $profil['role']) ?>. Vous pouvez modifier ici votre mot de passe.</p>
            </div>
        </header>

        <div class="container">
            <?php if ($flash !== null && !empty($flash['messages'])): ?>
                <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?php if (count($flash['messages']) === 1): ?>
                        <?= e((string) $flash['messages'][0]) ?>
                    <?php else: ?>
                        <ul style="margin-left: 18px;">
                            <?php foreach ($flash['messages'] as $message): ?>
                                <li><?= e((string) $message) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <h2 class="card-title">Changer mon mot de passe</h2>
                <form action="profil.php" method="post" novalidate>
                    <?= csrf_champ() ?>
                    <input type="hidden" name="action" value="mot_de_passe">

                    <div class="form-group">
                        <label for="mot_de_passe_actuel">Mot de passe actuel</label>
                        <input type="password" id="mot_de_passe_actuel" name="mot_de_passe_actuel"
                               class="form-control" autocomplete="current-password" required>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div class="form-group">
                            <label for="nouveau_mot_de_passe">Nouveau mot de passe (8 caractères minimum)</label>
                            <input type="password" id="nouveau_mot_de_passe" name="nouveau_mot_de_passe"
                                   class="form-control" autocomplete="new-password" required>
                        </div>
                        <div class="form-group">
                            <label for="confirmation">Confirmer le nouveau mot de passe</label>
                            <input type="password" id="confirmation" name="confirmation"
                                   class="form-control" autocomplete="new-password" required>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Changer le mot de passe</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</body>
</html>
