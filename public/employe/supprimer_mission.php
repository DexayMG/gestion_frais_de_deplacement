
<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];
$missionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$missionId || $missionId <= 0) {
    refuser('Mission introuvable.');
}

// Charger uniquement une mission appartenant à l'employé connecté.
$stmt = $pdo->prepare(
    'SELECT m.id, m.destination,
            COUNT(f.id) AS nb_frais_traites
     FROM mission m
     LEFT JOIN frais f
       ON f.mission_id = m.id AND f.statut <> :statut
     WHERE m.id = :id AND m.employe_id = :employe_id
     GROUP BY m.id, m.destination'
);
$stmt->execute([
    'statut' => 'EN_ATTENTE',
    'id' => $missionId,
    'employe_id' => $employeId
]);
$mission = $stmt->fetch();

if (!$mission) {
    refuser('Mission introuvable ou accès interdit.');
}

$supprimable = (int) $mission['nb_frais_traites'] === 0;
$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();

    if (!$supprimable) {
        refuser('Cette mission contient des frais déjà traités.');
    }

    try {
        $stmt = $pdo->prepare(
            'DELETE FROM mission
             WHERE id = :id AND employe_id = :employe_id'
        );
        $stmt->execute([
            'id' => $missionId,
            'employe_id' => $employeId
        ]);

        if ($stmt->rowCount() > 0) {
            header('Location: mes_missions.php?supprime=1');
            exit;
        }

        $erreur = 'Mission introuvable ou suppression impossible.';
    } catch (PDOException $e) {
        $erreur = 'Suppression impossible : vérifiez les frais associés.';
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supprimer une mission — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Supprimer une mission</h1>
                <p>Confirmation de suppression</p>
            </div>
        </header>

        <div class="container">
            <?php if ($erreur !== ''): ?>
                <div class="alert alert-error"><?= e($erreur) ?></div>
            <?php endif; ?>

            <?php if (!$supprimable): ?>
                <div class="alert alert-error">
                    Cette mission contient des frais déjà traités.
                    Elle ne peut pas être supprimée.
                </div>
                <a href="mes_missions.php" class="btn btn-secondary">Retour</a>
            <?php else: ?>
                <div class="card" style="max-width: 640px;">
                    <h2 class="card-title">Confirmer la suppression ?</h2>

                    <p>
                        Mission :
                        <strong><?= e($mission['destination']) ?></strong>
                    </p>

                    <p>Cette action est définitive.</p>

                    <form method="post" action="">
                        <?= csrf_champ() ?>

                        <div class="form-actions">
                            <a href="mes_missions.php" class="btn btn-secondary">
                                Annuler
                            </a>
                            <button type="submit"
                                    class="btn btn-primary"
                                    style="background-color: #b91c1c;">
                                Supprimer définitivement
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
