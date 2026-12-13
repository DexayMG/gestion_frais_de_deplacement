<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];

// Mes missions uniquement, les plus récentes en premier
$stmt = $pdo->prepare(
    'SELECT m.id, m.destination, m.date_debut, m.date_fin, m.objectif,
            COUNT(f.id) AS nb_frais,
            COALESCE(SUM(f.montant), 0) AS total_montant
     FROM mission m
     LEFT JOIN frais f ON f.mission_id = m.id
     WHERE m.employe_id = :employe_id
     GROUP BY m.id, m.destination, m.date_debut, m.date_fin, m.objectif
     ORDER BY m.date_debut DESC, m.id DESC'
);
$stmt->execute(['employe_id' => $employeId]);
$missions = $stmt->fetchAll();

function formatDateFr(string $date): string
{
    $ts = strtotime($date);
    return $ts === false ? $date : date('d/m/Y', $ts);
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes missions — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Mes missions</h1>
                <p>Toutes vos missions de déplacement.</p>
            </div>
            <div class="topbar-actions">
                <a href="creer_mission.php" class="btn btn-primary">Nouvelle mission</a>
            </div>
        </header>

        <div class="container">

<?php if (isset($_GET['supprime'])): ?>
    <div class="alert alert-success">
        Mission supprimée avec succès.
    </div>
<?php endif; ?>

<?php if (isset($_GET['modifie'])): ?>
    <div class="alert alert-success">
        Mission modifiée avec succès.
    </div>
<?php endif; ?>

            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Destination</th>
                            <th>Début</th>
                            <th>Fin</th>
                            <th>Objectif</th>
                            <th>Frais</th>
                            <th>Total</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($missions)): ?>
                            <tr>
                                <td colspan="7" class="empty-state">Aucune mission.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($missions as $mission): ?>
                                <tr>
                                    <td><strong><?= e((string) $mission['destination']) ?></strong></td>
                                    <td><?= e(formatDateFr((string) $mission['date_debut'])) ?></td>
                                    <td><?= e(formatDateFr((string) $mission['date_fin'])) ?></td>
                                    <td><?= e((string) $mission['objectif']) ?></td>
                                    <td><?= (int) $mission['nb_frais'] ?></td>
                                    <td><?= e(number_format((float) $mission['total_montant'], 2, ',', ' ')) ?> DH</td>
                                    <td>
                                        <div class="table-actions">
                                            <a href="modifier_mission.php?id=<?= (int) $mission['id'] ?>"
                                               class="btn btn-secondary">
                                                Modifier
                                            </a>
                                            <a href="supprimer_mission.php?id=<?= (int) $mission['id'] ?>"
                                               class="btn btn-secondary">
                                                Supprimer
                                            </a>
                                        </div>
                                    </td>

                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</body>
</html>