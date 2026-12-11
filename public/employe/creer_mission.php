<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouvelle mission — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Nouvelle mission</h1>
                <p>Renseignez les informations de votre déplacement.</p>
            </div>
        </header>

        <div class="container">
            <div class="card" style="max-width: 640px;">
                <form method="post" action="">

                    <div class="form-group">
                        <label for="destination">Destination</label>
                        <input type="text" id="destination" name="destination"
                               class="form-control" maxlength="150" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="date_debut">Date de début</label>
                            <input type="date" id="date_debut" name="date_debut"
                                   class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="date_fin">Date de fin</label>
                            <input type="date" id="date_fin" name="date_fin"
                                   class="form-control" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="objectif">Objectif</label>
                        <textarea id="objectif" name="objectif" class="form-control"
                                  rows="4" maxlength="255" required></textarea>
                    </div>

                    <div class="form-actions">
                        <a href="dashboard.php" class="btn btn-secondary">Annuler</a>
                        <button type="submit" class="btn btn-primary">Créer la mission</button>
                    </div>

                </form>
            </div>
        </div>
    </main>
</body>
</html>