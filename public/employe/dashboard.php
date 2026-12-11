<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';

$employeId = (int) $currentUser['id'];
$prenomEmploye = (string) ($currentUser['prenom'] ?? 'Employé');

// 1. Statistiques KPI par statut de frais
$kpis = [
    'EN_ATTENTE' => ['nb' => 0, 'total' => 0.0],
    'VALIDE'     => ['nb' => 0, 'total' => 0.0],
    'REFUSE'     => ['nb' => 0, 'total' => 0.0],
    'REMBOURSE'  => ['nb' => 0, 'total' => 0.0],
];

$stmtKpi = $pdo->prepare(
    'SELECT f.statut, COUNT(*) AS nb, COALESCE(SUM(f.montant), 0) AS total
     FROM frais f
     INNER JOIN mission m ON f.mission_id = m.id
     WHERE m.employe_id = :employe_id
     GROUP BY f.statut'
);
$stmtKpi->execute(['employe_id' => $employeId]);

foreach ($stmtKpi->fetchAll() as $row) {
    $statut = (string) $row['statut'];
    if (isset($kpis[$statut])) {
        $kpis[$statut] = [
            'nb'    => (int) $row['nb'],
            'total' => (float) $row['total'],
        ];
    }
}

// 2. 5 frais les plus récents
$stmtRecents = $pdo->prepare(
    'SELECT f.id, f.date, f.montant, f.statut, m.destination, c.libelle AS categorie
     FROM frais f
     INNER JOIN mission m ON f.mission_id = m.id
     INNER JOIN categorie_frais c ON f.categorie_id = c.id
     WHERE m.employe_id = :employe_id
     ORDER BY f.date DESC, f.id DESC
     LIMIT 5'
);
$stmtRecents->execute(['employe_id' => $employeId]);
$fraisRecents = $stmtRecents->fetchAll();

// 3. Dépenses par catégorie (mois courant, ou dernier mois ayant des frais)
$moisCourant = date('Y-m');
$stmtCheckMois = $pdo->prepare(
    "SELECT COUNT(*) FROM frais f
     INNER JOIN mission m ON f.mission_id = m.id
     WHERE m.employe_id = :employe_id AND DATE_FORMAT(f.date, '%Y-%m') = :ym"
);
$stmtCheckMois->execute(['employe_id' => $employeId, 'ym' => $moisCourant]);

$targetYm = $moisCourant;
if ((int) $stmtCheckMois->fetchColumn() === 0) {
    $stmtLastYm = $pdo->prepare(
        "SELECT DATE_FORMAT(MAX(f.date), '%Y-%m')
         FROM frais f
         INNER JOIN mission m ON f.mission_id = m.id
         WHERE m.employe_id = :employe_id"
    );
    $stmtLastYm->execute(['employe_id' => $employeId]);
    $lastYm = $stmtLastYm->fetchColumn();
    if (is_string($lastYm) && $lastYm !== '') {
        $targetYm = $lastYm;
    }
}

$stmtCat = $pdo->prepare(
    "SELECT c.libelle, COALESCE(SUM(f.montant), 0) AS total
     FROM frais f
     INNER JOIN mission m ON f.mission_id = m.id
     INNER JOIN categorie_frais c ON f.categorie_id = c.id
     WHERE m.employe_id = :employe_id AND DATE_FORMAT(f.date, '%Y-%m') = :ym
     GROUP BY c.id, c.libelle
     ORDER BY total DESC, c.libelle ASC"
);
$stmtCat->execute(['employe_id' => $employeId, 'ym' => $targetYm]);
$depensesParCategorie = $stmtCat->fetchAll();

$maxCatTotal = 0.0;
foreach ($depensesParCategorie as $cat) {
    $val = (float) $cat['total'];
    if ($val > $maxCatTotal) {
        $maxCatTotal = $val;
    }
}

// 4. Missions récentes / en cours
$stmtMissions = $pdo->prepare(
    'SELECT m.id, m.destination, m.date_debut, m.date_fin, m.objectif,
            COUNT(f.id) AS nb_frais,
            COALESCE(SUM(f.montant), 0) AS total_montant
     FROM mission m
     LEFT JOIN frais f ON f.mission_id = m.id
     WHERE m.employe_id = :employe_id
     GROUP BY m.id, m.destination, m.date_debut, m.date_fin, m.objectif
     ORDER BY m.date_fin DESC, m.id DESC
     LIMIT 3'
);
$stmtMissions->execute(['employe_id' => $employeId]);
$missions = $stmtMissions->fetchAll();

function formatMontant(float $montant, int $decimals = 2): string
{
    return number_format($montant, $decimals, ',', ' ') . ' DH';
}

function moisCourtFr(int $month): string
{
    $mois = [
        1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.',
        5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août',
        9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.',
    ];
    return $mois[$month] ?? '';
}

function moisCompletFr(string $ym): string
{
    $parts = explode('-', $ym);
    $m = (int) ($parts[1] ?? date('n'));
    $mois = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
        5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
        9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];
    return $mois[$m] ?? '';
}

function formatDateCourteFr(string $dateStr): string
{
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return $dateStr;
    }
    return date('d', $ts) . ' ' . moisCourtFr((int) date('n', $ts));
}

function formatPlageMissionFr(string $debut, string $fin): string
{
    $ts1 = strtotime($debut);
    $ts2 = strtotime($fin);
    if ($ts1 === false || $ts2 === false) {
        return $debut . ' – ' . $fin;
    }
    $d1 = date('d', $ts1);
    $m1 = (int) date('n', $ts1);
    $y1 = date('Y', $ts1);
    $d2 = date('d', $ts2);
    $m2 = (int) date('n', $ts2);
    $y2 = date('Y', $ts2);

    if ($y1 === $y2 && $m1 === $m2) {
        return "{$d1} – {$d2} " . moisCourtFr($m2) . " {$y2}";
    }
    if ($y1 === $y2) {
        return "{$d1} " . moisCourtFr($m1) . " – {$d2} " . moisCourtFr($m2) . " {$y2}";
    }
    return "{$d1} " . moisCourtFr($m1) . " {$y1} – {$d2} " . moisCourtFr($m2) . " {$y2}";
}

function statutBadgeInfo(string $statut): array
{
    return match ($statut) {
        'EN_ATTENTE' => ['class' => 'badge-attente', 'label' => '• En attente'],
        'VALIDE'     => ['class' => 'badge-valide', 'label' => '• Validé'],
        'REFUSE'     => ['class' => 'badge-refuse', 'label' => '• Refusé'],
        'REMBOURSE'  => ['class' => 'badge-rembourse', 'label' => '• Remboursé'],
        default      => ['class' => 'badge-employe', 'label' => $statut],
    };
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Bonjour, <?= htmlspecialchars($prenomEmploye, ENT_QUOTES, 'UTF-8') ?></h1>
                <p>Voici un résumé de vos missions et de vos frais.</p>
            </div>
            <div class="topbar-actions">

                <a href="creer_mission.php" class="btn btn-secondary">Nouvelle mission</a>
                <a href="declarer_frais.php" class="btn btn-primary">Déclarer un frais</a>


                <button type="button" class="btn btn-icon" aria-label="Notifications" title="Notifications">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                    </svg>
                </button>
            </div>
        </header>

        <div class="container">
            <!-- Cartes KPI -->
            <section class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Frais en attente</div>
                    <div class="kpi-value"><?= $kpis['EN_ATTENTE']['nb'] ?></div>
                    <div class="kpi-sub"><?= htmlspecialchars(formatMontant($kpis['EN_ATTENTE']['total'], 0), ENT_QUOTES, 'UTF-8') ?> à valider</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Frais validés</div>
                    <div class="kpi-value"><?= $kpis['VALIDE']['nb'] ?></div>
                    <div class="kpi-sub"><?= htmlspecialchars(formatMontant($kpis['VALIDE']['total'], 0), ENT_QUOTES, 'UTF-8') ?> en cours de paiement</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Frais refusés</div>
                    <div class="kpi-value"><?= $kpis['REFUSE']['nb'] ?></div>
                    <div class="kpi-sub">
                        <?= $kpis['REFUSE']['nb'] > 0 ? 'Voir le commentaire du manager' : 'Aucun frais refusé' ?>
                    </div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Frais remboursés</div>
                    <div class="kpi-value"><?= $kpis['REMBOURSE']['nb'] ?></div>
                    <div class="kpi-sub"><?= htmlspecialchars(formatMontant($kpis['REMBOURSE']['total'], 0), ENT_QUOTES, 'UTF-8') ?> versés</div>
                </div>
            </section>

            <!-- Contenu principal 2 colonnes -->
            <div class="dashboard-grid">
                <!-- Colonne gauche -->
                <div class="dashboard-left">
                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Frais récents</h2>
                            <a href="mes_frais.php" class="section-link">Tout voir</a>
                        </div>

                        <div class="table-card">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Mission</th>
                                        <th>Catégorie</th>
                                        <th>Montant</th>
                                        <th>Statut</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($fraisRecents)): ?>
                                        <tr>
                                            <td colspan="5" class="empty-state">
                                                Aucun frais déclaré pour le moment.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($fraisRecents as $frais): ?>
                                            <?php $badge = statutBadgeInfo((string) $frais['statut']); ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars(formatDateCourteFr((string) $frais['date']), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                                <td><?= htmlspecialchars((string) $frais['destination'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars((string) $frais['categorie'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><strong><?= htmlspecialchars(formatMontant((float) $frais['montant'], 2), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                                <td>
                                                    <span class="badge <?= htmlspecialchars($badge['class'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($badge['label'], ENT_QUOTES, 'UTF-8') ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card card-compact">
                        <div class="section-header" style="margin-bottom: 16px;">
                            <h2 class="section-title">
                                Dépenses par catégorie · <?= htmlspecialchars(moisCompletFr($targetYm), ENT_QUOTES, 'UTF-8') ?>
                            </h2>
                            <a href="#details-categories" class="section-link">Détails</a>
                        </div>

                        <?php if (empty($depensesParCategorie)): ?>
                            <div class="empty-state">Aucune dépense enregistrée sur cette période.</div>
                        <?php else: ?>
                            <div class="category-list">
                                <?php foreach ($depensesParCategorie as $index => $cat): ?>
                                    <?php
                                    $total = (float) $cat['total'];
                                    $pct = $maxCatTotal > 0 ? max(8, (int) round(($total / $maxCatTotal) * 100)) : 0;
                                    $barClass = '';
                                    if ($index === 2) {
                                        $barClass = 'is-teal';
                                    } elseif ($index >= 3) {
                                        $barClass = 'is-muted';
                                    }
                                    ?>
                                    <div class="category-row">
                                        <span class="category-name"><?= htmlspecialchars((string) $cat['libelle'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <div class="progress-track">
                                            <div class="progress-fill <?= $barClass ?>" style="width: <?= $pct ?>%;"></div>
                                        </div>
                                        <span class="category-amount"><?= htmlspecialchars(formatMontant($total, 0), ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Colonne droite : Missions en cours -->
                <div>
                    <div class="section-header">
                        <h2 class="section-title">Missions en cours</h2>
                    </div>

                    <?php if (empty($missions)): ?>
                        <div class="card empty-state">
                            Aucune mission enregistrée pour le moment.
                        </div>
                    <?php else: ?>
                        <div class="missions-stack">
                            <?php foreach ($missions as $mission): ?>
                                <?php $nbFrais = (int) $mission['nb_frais']; ?>
                                <div class="mission-item-card">
                                    <div class="mission-item-top">
                                        <div class="mission-icon-box">
                                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <rect x="3" y="7" width="18" height="13" rx="2"/>
                                                <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <div class="mission-city"><?= htmlspecialchars((string) $mission['destination'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <div class="mission-dates">
                                                <?= htmlspecialchars(formatPlageMissionFr((string) $mission['date_debut'], (string) $mission['date_fin']), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mission-objective">
                                        Objectif : <?= htmlspecialchars((string) ($mission['objectif'] ?: '—'), ENT_QUOTES, 'UTF-8') ?>
                                    </div>

                                    <div class="mission-item-footer">
                                        <span class="mission-count"><?= $nbFrais ?> frais</span>
                                        <span class="mission-total"><?= htmlspecialchars(formatMontant((float) $mission['total_montant'], 0), ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
