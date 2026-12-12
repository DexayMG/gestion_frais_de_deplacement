<?php

declare(strict_types=1);

// US-25 : Statistiques globales des dépenses — Administrateur

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

// Filtre par période
$dateDebut = (string) ($_GET['date_debut'] ?? date('Y-01-01'));
$dateFin = (string) ($_GET['date_fin'] ?? date('Y-12-31'));

function dateValide(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $d !== false && $d->format('Y-m-d') === $date;
}

if (!dateValide($dateDebut)) {
    $dateDebut = date('Y-01-01');
}

if (!dateValide($dateFin)) {
    $dateFin = date('Y-12-31');
}

if ($dateDebut > $dateFin) {
    [$dateDebut, $dateFin] = [$dateFin, $dateDebut];
}

$params = [
    'date_debut' => $dateDebut,
    'date_fin' => $dateFin
];

// 1. Total général
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS nb_frais,
            COALESCE(SUM(montant), 0) AS total
     FROM frais
     WHERE `date` BETWEEN :date_debut AND :date_fin'
);
$stmt->execute($params);
$resume = $stmt->fetch();

// 2. Totaux par catégorie
$stmt = $pdo->prepare(
    'SELECT c.libelle AS categorie,
            COUNT(f.id) AS nb_frais,
            COALESCE(SUM(f.montant), 0) AS total
     FROM frais f
     INNER JOIN categorie_frais c ON c.id = f.categorie_id
     WHERE f.`date` BETWEEN :date_debut AND :date_fin
     GROUP BY c.id, c.libelle
     ORDER BY total DESC'
);
$stmt->execute($params);
$parCategorie = $stmt->fetchAll();

// 3. Totaux par mois
$stmt = $pdo->prepare(
    "SELECT DATE_FORMAT(f.`date`, '%Y-%m') AS mois,
            COUNT(*) AS nb_frais,
            COALESCE(SUM(f.montant), 0) AS total
     FROM frais f
     WHERE f.`date` BETWEEN :date_debut AND :date_fin
     GROUP BY DATE_FORMAT(f.`date`, '%Y-%m')
     ORDER BY mois ASC"
);
$stmt->execute($params);
$parMois = $stmt->fetchAll();

// 4. Totaux par employé
$stmt = $pdo->prepare(
    'SELECT u.id,
            u.prenom,
            u.nom,
            COUNT(f.id) AS nb_frais,
            COALESCE(SUM(f.montant), 0) AS total
     FROM frais f
     INNER JOIN mission m ON m.id = f.mission_id
     INNER JOIN utilisateur u ON u.id = m.employe_id
     WHERE f.`date` BETWEEN :date_debut AND :date_fin
     GROUP BY u.id, u.prenom, u.nom
     ORDER BY total DESC'
);
$stmt->execute($params);
$parEmploye = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiques des dépenses — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin: 24px 0;
        }
        .stats-card {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
        }
        .stats-card h2 {
            font-size: 17px;
            margin-bottom: 16px;
        }
        .stats-table {
            width: 100%;
            border-collapse: collapse;
        }
        .stats-table th,
        .stats-table td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        .stats-table th {
            font-size: 13px;
            color: #64748b;
        }
        .stats-table td:last-child,
        .stats-table th:last-child {
            text-align: right;
        }
        .stats-filters {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            align-items: end;
            margin: 20px 0;
        }
        .stats-filters label {
            display: block;
            margin-bottom: 6px;
        }
        .stats-filters input {
            padding: 9px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }
        .stats-chart {
            display: flex;
            align-items: end;
            gap: 12px;
            min-height: 220px;
            overflow-x: auto;
            padding: 20px 0;
        }
        .stats-bar-group {
            min-width: 70px;
            flex: 1;
            text-align: center;
        }
        .stats-bar {
            background: #2563eb;
            border-radius: 6px 6px 0 0;
            min-height: 2px;
        }
        .stats-bar-label {
            font-size: 12px;
            margin-top: 8px;
        }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

<main class="main-content">
    <header class="topbar">
        <div>
            <h1>Statistiques des dépenses</h1>
            <p>Analyse globale des frais de déplacement</p>
        </div>
    </header>

    <div class="container">

        <form method="get" class="stats-filters">
            <div>
                <label for="date_debut">Date de début</label>
                <input type="date" id="date_debut"
                       name="date_debut"
                       value="<?= htmlspecialchars($dateDebut, ENT_QUOTES, 'UTF-8') ?>"
                       required>
            </div>

            <div>
                <label for="date_fin">Date de fin</label>
                <input type="date" id="date_fin"
                       name="date_fin"
                       value="<?= htmlspecialchars($dateFin, ENT_QUOTES, 'UTF-8') ?>"
                       required>
            </div>

            <button type="submit" class="btn btn-primary">
                Filtrer
            </button>
        </form>

        <div class="stats-card">
            <h2>Total des dépenses déclarées</h2>
            <h1><?= number_format((float) $resume['total'], 2, ',', ' ') ?> DH</h1>
            <p><?= (int) $resume['nb_frais'] ?> frais sur la période</p>
        </div>

        <div class="stats-grid">

            <section class="stats-card">
                <h2>Totaux par catégorie</h2>
                <table class="stats-table">
                    <thead>
                        <tr><th>Catégorie</th><th>Total</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($parCategorie as $cat): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) $cat['categorie'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= number_format((float) $cat['total'], 2, ',', ' ') ?> DH</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section class="stats-card">
                <h2>Totaux par employé</h2>
                <table class="stats-table">
                    <thead>
                        <tr><th>Employé</th><th>Total</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($parEmploye as $emp): ?>
                            <tr>
                                <td><?= htmlspecialchars($emp['prenom'] . ' ' . $emp['nom'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= number_format((float) $emp['total'], 2, ',', ' ') ?> DH</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section class="stats-card">
                <h2>Totaux par mois</h2>
                <table class="stats-table">
                    <thead>
                        <tr><th>Mois</th><th>Total</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($parMois as $mois): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) $mois['mois'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= number_format((float) $mois['total'], 2, ',', ' ') ?> DH</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

        </div>

        <section class="stats-card">
            <h2>Évolution mensuelle des dépenses</h2>

            <?php
            $maximum = max(
                array_merge(
                    [0.0],
                    array_map(
                        fn($m) => (float) $m['total'],
                        $parMois
                    )
                )
            );
            ?>

            <?php if (empty($parMois)): ?>
                <p>Aucune dépense pour cette période.</p>
            <?php else: ?>
                <div class="stats-chart">
                    <?php foreach ($parMois as $mois): ?>
                        <?php
                        $hauteur = $maximum > 0
                            ? ((float) $mois['total'] / $maximum) * 180
                            : 0;
                        ?>
                        <div class="stats-bar-group">
                            <div class="stats-bar"
                                 style="height: <?= round($hauteur) ?>px;"
                                 title="<?= number_format((float) $mois['total'], 2, ',', ' ') ?> DH">
                            </div>
                            <div class="stats-bar-label">
                                <?= htmlspecialchars((string) $mois['mois'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    </div>
</main>

</body>
</html>
