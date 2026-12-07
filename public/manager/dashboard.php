<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_manager.php';

$prenomManager = (string) ($currentUser['prenom'] ?? 'Manager');
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Manager — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Bonjour, <?= htmlspecialchars($prenomManager, ENT_QUOTES, 'UTF-8') ?></h1>
                <p>Espace manager — validation des frais de votre équipe.</p>
            </div>
        </header>

        <div class="container">
            <div class="card">
                <h2 class="card-title">Bienvenue sur votre espace Manager</h2>
                <p style="color: var(--text-muted); font-size: 14px;">
                    Les écrans de validation des frais d'équipe seront bientôt disponibles ici. Utilisez le bouton de déconnexion en bas à gauche pour quitter votre session.
                </p>
            </div>
        </div>
    </main>
</body>
</html>
