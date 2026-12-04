
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Récupérer les missions
$sql = "
    SELECT
        m.id,
        m.destination,
        m.date_debut,
        m.date_fin,
        m.objectif,
        u.nom,
        u.prenom,
        (
            SELECT COUNT(*)
            FROM frais f
            WHERE f.mission_id = m.id
              AND f.statut <> 'EN_ATTENTE'
        ) AS frais_traites
    FROM mission m
    JOIN utilisateur u ON m.employe_id = u.id
    ORDER BY m.id DESC
";

$missions = $pdo->query($sql)->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestion des missions</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<main class="container">
    <h1>Gestion des missions</h1>

<?php if (isset($_SESSION['message'])): ?>
    <p>
        <?= htmlspecialchars($_SESSION['message']) ?>
    </p>
    <?php unset($_SESSION['message']); ?>
<?php endif; ?>

    <p>Liste des missions de déplacement</p>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Destination</th>
                <th>Employé</th>
                <th>Date début</th>
                <th>Date fin</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($missions as $mission): ?>
            <tr>
                <td><?= (int)$mission['id'] ?></td>
                <td><?= htmlspecialchars($mission['destination']) ?></td>
                <td><?= htmlspecialchars(
                    $mission['prenom'] . ' ' . $mission['nom']
                ) ?></td>
                <td><?= htmlspecialchars($mission['date_debut']) ?></td>
                <td><?= htmlspecialchars($mission['date_fin']) ?></td>
                <td>
                    
<?php if ($mission['frais_traites'] == 0): ?>
    <form action="supprimer_mission.php" method="POST"
          onsubmit="return confirm('Voulez-vous vraiment supprimer cette mission ?');">

        <input type="hidden" name="mission_id"
               value="<?= (int)$mission['id'] ?>">

        <button type="submit">
            Supprimer
        </button>
    </form>
<?php else: ?>
    <span>Suppression interdite</span>
<?php endif; ?>

                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (empty($missions)): ?>
            <tr>
                <td colspan="6">
                    Aucune mission disponible.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</main>

</body>
</html>

