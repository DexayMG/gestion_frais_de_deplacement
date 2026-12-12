<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

// 1. Charger la liste des employés pour le sélecteur
$stmtEmployes = $pdo->query(
    "SELECT id, prenom, nom, email
     FROM utilisateur
     WHERE role = 'EMPLOYE'
     ORDER BY nom ASC, prenom ASC"
);
$employes = $stmtEmployes->fetchAll();

// 2. Récupérer les filtres GET (employé sélectionné + période)
$employeId = filter_input(INPUT_GET, 'employe_id', FILTER_VALIDATE_INT);
if (!$employeId && !empty($employes)) {
    $employeId = (int) $employes[0]['id'];
}

$dateDebut = $_GET['date_debut'] ?? date('Y-m-01');
$dateFin   = $_GET['date_fin']   ?? date('Y-m-t');

// Validation basique du format de date (YYYY-MM-DD)
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateDebut)) {
    $dateDebut = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFin)) {
    $dateFin = date('Y-m-t');
}

$employeSelectionne = null;
foreach ($employes as $emp) {
    if ((int) $emp['id'] === $employeId) {
        $employeSelectionne = $emp;
        break;
    }
}

$fraisListe       = [];
$totauxCategories = [];
$totauxStatuts    = [
    'EN_ATTENTE' => ['montant' => 0.0, 'count' => 0],
    'VALIDE'     => ['montant' => 0.0, 'count' => 0],
    'REFUSE'     => ['montant' => 0.0, 'count' => 0],
    'REMBOURSE'  => ['montant' => 0.0, 'count' => 0],
];
$totalGeneral     = 0.0;

if ($employeSelectionne !== null) {
    $params = [
        'employe_id' => $employeId,
        'date_debut' => $dateDebut,
        'date_fin'   => $dateFin,
    ];

    // Requête A : Liste détaillée des frais sur la période
    $stmtFrais = $pdo->prepare(
        "SELECT
            f.id,
            f.date,
            f.montant,
            f.description,
            f.statut,
            c.libelle AS categorie,
            m.destination AS mission_destination
         FROM frais f
         JOIN mission m ON f.mission_id = m.id
         JOIN categorie_frais c ON f.categorie_id = c.id
         WHERE m.employe_id = :employe_id
           AND f.date BETWEEN :date_debut AND :date_fin
         ORDER BY f.date DESC, f.id DESC"
    );
    $stmtFrais->execute($params);
    $fraisListe = $stmtFrais->fetchAll();

    // Requête B : Totaux par catégorie (calculés dynamiquement)
    $stmtCat = $pdo->prepare(
        "SELECT
            c.libelle AS categorie,
            COUNT(f.id) AS nb_frais,
            COALESCE(SUM(f.montant), 0) AS total_montant
         FROM frais f
         JOIN mission m ON f.mission_id = m.id
         JOIN categorie_frais c ON f.categorie_id = c.id
         WHERE m.employe_id = :employe_id
           AND f.date BETWEEN :date_debut AND :date_fin
         GROUP BY c.id, c.libelle
         ORDER BY total_montant DESC"
    );
    $stmtCat->execute($params);
    $totauxCategories = $stmtCat->fetchAll();

    // Requête C : Totaux par statut (calculés dynamiquement)
    $stmtStat = $pdo->prepare(
        "SELECT
            f.statut,
            COUNT(f.id) AS nb_frais,
            COALESCE(SUM(f.montant), 0) AS total_montant
         FROM frais f
         JOIN mission m ON f.mission_id = m.id
         WHERE m.employe_id = :employe_id
           AND f.date BETWEEN :date_debut AND :date_fin
         GROUP BY f.statut"
    );
    $stmtStat->execute($params);
    foreach ($stmtStat->fetchAll() as $row) {
        $st = (string) $row['statut'];
        if (isset($totauxStatuts[$st])) {
            $totauxStatuts[$st] = [
                'montant' => (float) $row['total_montant'],
                'count'   => (int) $row['nb_frais'],
            ];
        }
        $totalGeneral += (float) $row['total_montant'];
    }
}

function formatStatutBadge(string $statut): array
{
    return match ($statut) {
        'VALIDE'     => ['label' => 'Validé',     'bg' => '#dcfce7', 'color' => '#166534'],
        'REFUSE'     => ['label' => 'Refusé',     'bg' => '#fee2e2', 'color' => '#991b1b'],
        'REMBOURSE'  => ['label' => 'Remboursé',  'bg' => '#dbeafe', 'color' => '#1e40af'],
        default      => ['label' => 'En attente', 'bg' => '#fef3c7', 'color' => '#92400e'],
    };
}

function formatMontant(float $montant): string
{
    return number_format($montant, 2, ',', ' ') . ' DH';
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports par employé — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
    <style>
        .filter-card {
            background: #fff;
            border: 1px solid var(--border-color, #e2e8f0);
            border-radius: 12px;
            padding: 20px 24px;
            margin-bottom: 24px;
        }
        .filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 16px;
            align-items: end;
        }
        @media (max-width: 900px) {
            .filter-grid { grid-template-columns: 1fr; }
        }
        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted, #64748b);
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .form-group select,
        .form-group input[type="date"] {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid var(--border-color, #cbd5e1);
            border-radius: 8px;
            font-size: 14px;
            background: #fff;
            box-sizing: border-box;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .kpi-card {
            background: #fff;
            border: 1px solid var(--border-color, #e2e8f0);
            border-radius: 12px;
            padding: 18px 20px;
        }
        .kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted, #64748b);
            margin-bottom: 6px;
        }
        .kpi-value {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-dark, #0f172a);
        }
        .kpi-sub {
            font-size: 12px;
            color: var(--text-muted, #64748b);
            margin-top: 4px;
        }
        .section-title {
            font-size: 16px;
            font-weight: 700;
            margin: 0 0 12px 0;
            color: var(--text-dark, #0f172a);
        }
        .two-cols {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 1024px) {
            .two-cols { grid-template-columns: 1fr; }
        }
        .status-pill {
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        @media print {
            .sidebar, .filter-card, .btn-print { display: none !important; }
            .main-content { padding: 0 !important; }
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Rapport des frais par employé</h1>
                <p>Synthèse calculée à partir des notes de frais déclarées sur la période.</p>
            </div>
            <?php if ($employeSelectionne !== null): ?>
                <button type="button" class="btn btn-primary btn-print" onclick="window.print()">Imprimer / PDF</button>
            <?php endif; ?>
        </header>

        <div class="container">
            <!-- Filtres : Employé + Période -->
            <div class="filter-card">
                <form method="get" action="" class="filter-grid">
                    <div class="form-group">
                        <label for="employe_id">Employé</label>
                        <select id="employe_id" name="employe_id" required>
                            <?php if (empty($employes)): ?>
                                <option value="">Aucun employé enregistré</option>
                            <?php else: ?>
                                <?php foreach ($employes as $emp): ?>
                                    <option value="<?= (int) $emp['id'] ?>" <?= (int) $emp['id'] === $employeId ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($emp['prenom'] . ' ' . $emp['nom'] . ' (' . $emp['email'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="date_debut">Du</label>
                        <input type="date" id="date_debut" name="date_debut" value="<?= htmlspecialchars($dateDebut, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="date_fin">Au</label>
                        <input type="date" id="date_fin" name="date_fin" value="<?= htmlspecialchars($dateFin, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary">Générer le rapport</button>
                    </div>
                </form>
            </div>

            <?php if ($employeSelectionne !== null): ?>
                <!-- Totaux par statut (KPI) -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-label">Total déclaré (période)</div>
                        <div class="kpi-value"><?= formatMontant($totalGeneral) ?></div>
                        <div class="kpi-sub"><?= count($fraisListe) ?> frais au total</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Remboursés</div>
                        <div class="kpi-value" style="color: #1d4ed8;"><?= formatMontant($totauxStatuts['REMBOURSE']['montant']) ?></div>
                        <div class="kpi-sub"><?= $totauxStatuts['REMBOURSE']['count'] ?> frais</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Validés (à rembourser)</div>
                        <div class="kpi-value" style="color: #15803d;"><?= formatMontant($totauxStatuts['VALIDE']['montant']) ?></div>
                        <div class="kpi-sub"><?= $totauxStatuts['VALIDE']['count'] ?> frais</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">En attente</div>
                        <div class="kpi-value" style="color: #b45309;"><?= formatMontant($totauxStatuts['EN_ATTENTE']['montant']) ?></div>
                        <div class="kpi-sub"><?= $totauxStatuts['EN_ATTENTE']['count'] ?> frais</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Refusés</div>
                        <div class="kpi-value" style="color: #b91c1c;"><?= formatMontant($totauxStatuts['REFUSE']['montant']) ?></div>
                        <div class="kpi-sub"><?= $totauxStatuts['REFUSE']['count'] ?> frais</div>
                    </div>
                </div>

                <div class="two-cols">
                    <!-- Tableau 1 : Répartition par catégorie -->
                    <div>
                        <h2 class="section-title">Totaux par catégorie</h2>
                        <div class="table-card">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Catégorie</th>
                                        <th>Nb</th>
                                        <th style="text-align: right;">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($totauxCategories)): ?>
                                        <tr>
                                            <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 20px;">
                                                Aucune dépense sur cette période.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($totauxCategories as $cat): ?>
                                            <tr>
                                                <td style="font-weight: 600;"><?= htmlspecialchars((string) $cat['categorie'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= (int) $cat['nb_frais'] ?></td>
                                                <td style="text-align: right; font-weight: 600;">
                                                    <?= formatMontant((float) $cat['total_montant']) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Tableau 2 : Liste détaillée des frais -->
                    <div>
                        <h2 class="section-title">
                            Détail des frais — <?= htmlspecialchars($employeSelectionne['prenom'] . ' ' . $employeSelectionne['nom'], ENT_QUOTES, 'UTF-8') ?>
                        </h2>
                        <div class="table-card">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Mission</th>
                                        <th>Catégorie</th>
                                        <th>Description</th>
                                        <th>Statut</th>
                                        <th style="text-align: right;">Montant</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($fraisListe)): ?>
                                        <tr>
                                            <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 24px;">
                                                Aucun frais trouvé pour cet employé entre le <?= date('d/m/Y', strtotime($dateDebut)) ?> et le <?= date('d/m/Y', strtotime($dateFin)) ?>.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($fraisListe as $f): ?>
                                            <?php $badge = formatStatutBadge((string) $f['statut']); ?>
                                            <tr>
                                                <td><?= date('d/m/Y', strtotime((string) $f['date'])) ?></td>
                                                <td style="font-weight: 500;"><?= htmlspecialchars((string) $f['mission_destination'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars((string) $f['categorie'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td style="color: var(--text-muted);"><?= htmlspecialchars((string) ($f['description'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td>
                                                    <span class="status-pill" style="background: <?= $badge['bg'] ?>; color: <?= $badge['color'] ?>;">
                                                        <?= htmlspecialchars($badge['label'], ENT_QUOTES, 'UTF-8') ?>
                                                    </span>
                                                </td>
                                                <td style="text-align: right; font-weight: 600;">
                                                    <?= formatMontant((float) $f['montant']) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
