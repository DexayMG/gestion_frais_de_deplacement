<?php

declare(strict_types=1);

// Tableau de bord MANAGER : vue d'ensemble de SON équipe uniquement.
// Toutes les requêtes sont limitées aux employés dont manager_id = manager connecté.

require_once __DIR__ . '/../../app/includes/auth_manager.php';

$managerId = (int) $currentUser['id'];
$prenomManager = (string) ($currentUser['prenom'] ?? 'Manager');

/**
 * Jointure commune : frais -> mission -> employé, limitée à l'équipe du manager.
 */
const SQL_FRAIS_EQUIPE = 'FROM frais f
     INNER JOIN mission m ON f.mission_id = m.id
     INNER JOIN utilisateur e ON m.employe_id = e.id';

// 1. Frais de l'équipe par statut
$parStatut = [
    'EN_ATTENTE' => ['nb' => 0, 'total' => 0.0],
    'VALIDE'     => ['nb' => 0, 'total' => 0.0],
    'REFUSE'     => ['nb' => 0, 'total' => 0.0],
    'REMBOURSE'  => ['nb' => 0, 'total' => 0.0],
];

$stmt = $pdo->prepare(
    'SELECT f.statut, COUNT(*) AS nb, COALESCE(SUM(f.montant), 0) AS total '
    . SQL_FRAIS_EQUIPE . '
     WHERE e.manager_id = :manager_id
     GROUP BY f.statut'
);
$stmt->execute(['manager_id' => $managerId]);
foreach ($stmt->fetchAll() as $row) {
    $statut = (string) $row['statut'];
    if (isset($parStatut[$statut])) {
        $parStatut[$statut] = ['nb' => (int) $row['nb'], 'total' => (float) $row['total']];
    }
}

// 2. Frais en attente SANS justificatif (à vérifier en priorité)
$stmt = $pdo->prepare(
    'SELECT COUNT(*) ' . SQL_FRAIS_EQUIPE . "
     WHERE e.manager_id = :manager_id
       AND f.statut = 'EN_ATTENTE'
       AND NOT EXISTS (SELECT 1 FROM justificatif j WHERE j.frais_id = f.id)"
);
$stmt->execute(['manager_id' => $managerId]);
$sansJustificatif = (int) $stmt->fetchColumn();

// 3. Taux d'approbation (frais déjà décidés : validés + remboursés vs refusés)
$approuves = $parStatut['VALIDE']['nb'] + $parStatut['REMBOURSE']['nb'];
$decides = $approuves + $parStatut['REFUSE']['nb'];
$tauxApprobation = $decides > 0 ? (int) round($approuves / $decides * 100) : null;

// 4. Mois affiché : mois courant, sinon le dernier mois ayant des frais dans l'équipe
$targetYm = date('Y-m');
$stmt = $pdo->prepare(
    "SELECT COUNT(*) " . SQL_FRAIS_EQUIPE . "
     WHERE e.manager_id = :manager_id AND DATE_FORMAT(f.date, '%Y-%m') = :ym"
);
$stmt->execute(['manager_id' => $managerId, 'ym' => $targetYm]);
if ((int) $stmt->fetchColumn() === 0) {
    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(MAX(f.date), '%Y-%m') " . SQL_FRAIS_EQUIPE . "
         WHERE e.manager_id = :manager_id"
    );
    $stmt->execute(['manager_id' => $managerId]);
    $dernierMois = $stmt->fetchColumn();
    if (is_string($dernierMois) && $dernierMois !== '') {
        $targetYm = $dernierMois;
    }
}

// 5. Dépenses du mois (hors frais refusés) : total et par catégorie
$stmt = $pdo->prepare(
    "SELECT c.libelle, COALESCE(SUM(f.montant), 0) AS total, COUNT(*) AS nb
     " . SQL_FRAIS_EQUIPE . "
     INNER JOIN categorie_frais c ON f.categorie_id = c.id
     WHERE e.manager_id = :manager_id
       AND DATE_FORMAT(f.date, '%Y-%m') = :ym
       AND f.statut <> 'REFUSE'
     GROUP BY c.id, c.libelle
     ORDER BY total DESC, c.libelle ASC"
);
$stmt->execute(['manager_id' => $managerId, 'ym' => $targetYm]);
$parCategorie = $stmt->fetchAll();

$totalMois = 0.0;
$nbFraisMois = 0;
$maxCategorie = 0.0;
foreach ($parCategorie as $cat) {
    $totalMois += (float) $cat['total'];
    $nbFraisMois += (int) $cat['nb'];
    $maxCategorie = max($maxCategorie, (float) $cat['total']);
}

// 6. Les 6 frais en attente les plus anciens (ordre de traitement)
$stmt = $pdo->prepare(
    'SELECT f.id, f.date, f.montant, m.destination, c.libelle AS categorie,
            e.prenom, e.nom,
            DATEDIFF(CURDATE(), f.date) AS jours,
            (SELECT COUNT(*) FROM justificatif j WHERE j.frais_id = f.id) AS nb_justificatifs '
    . SQL_FRAIS_EQUIPE . "
     INNER JOIN categorie_frais c ON f.categorie_id = c.id
     WHERE e.manager_id = :manager_id AND f.statut = 'EN_ATTENTE'
     ORDER BY f.date ASC, f.id ASC
     LIMIT 6"
);
$stmt->execute(['manager_id' => $managerId]);
$aValider = $stmt->fetchAll();

// 7. Mon équipe : charge de travail par employé
$stmt = $pdo->prepare(
    "SELECT e.id, e.prenom, e.nom, e.statut,
            COUNT(f.id) AS nb_frais,
            COALESCE(SUM(CASE WHEN f.statut = 'EN_ATTENTE' THEN 1 ELSE 0 END), 0) AS nb_attente,
            COALESCE(SUM(CASE WHEN f.statut <> 'REFUSE' THEN f.montant ELSE 0 END), 0) AS total
     FROM utilisateur e
     LEFT JOIN mission m ON m.employe_id = e.id
     LEFT JOIN frais f ON f.mission_id = m.id
     WHERE e.manager_id = :manager_id
     GROUP BY e.id, e.prenom, e.nom, e.statut
     ORDER BY nb_attente DESC, e.prenom ASC, e.nom ASC"
);
$stmt->execute(['manager_id' => $managerId]);
$equipe = $stmt->fetchAll();

// 8. Mes 5 dernières décisions
$stmt = $pdo->prepare(
    'SELECT v.date_validation, v.approuve, f.id AS frais_id, f.montant,
            e.prenom, e.nom, c.libelle AS categorie
     FROM validation v
     INNER JOIN frais f ON v.frais_id = f.id
     INNER JOIN mission m ON f.mission_id = m.id
     INNER JOIN utilisateur e ON m.employe_id = e.id
     INNER JOIN categorie_frais c ON f.categorie_id = c.id
     WHERE v.manager_id = :manager_id
     ORDER BY v.date_validation DESC, v.id DESC
     LIMIT 5'
);
$stmt->execute(['manager_id' => $managerId]);
$decisions = $stmt->fetchAll();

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
    $m = (int) (explode('-', $ym)[1] ?? date('n'));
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
    return $ts === false ? $dateStr : date('d', $ts) . ' ' . moisCourtFr((int) date('n', $ts));
}

function libelleAnciennete(int $jours): string
{
    if ($jours <= 0) {
        return "Aujourd'hui";
    }
    return $jours === 1 ? 'Il y a 1 jour' : "Il y a {$jours} jours";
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
                <h1>Bonjour, <?= e($prenomManager) ?></h1>
                <p>Voici l'activité de votre équipe et les frais qui attendent votre décision.</p>
            </div>
            <div class="topbar-actions">
                <a href="frais_equipe.php" class="btn btn-primary">
                    Frais à valider (<?= $parStatut['EN_ATTENTE']['nb'] ?>)
                </a>
            </div>
        </header>

        <div class="container">
            <!-- Indicateurs -->
            <section class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Frais à valider</div>
                    <div class="kpi-value"><?= $parStatut['EN_ATTENTE']['nb'] ?></div>
                    <div class="kpi-sub"><?= e(formatMontant($parStatut['EN_ATTENTE']['total'], 0)) ?> en attente de décision</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Sans justificatif</div>
                    <div class="kpi-value" style="<?= $sansJustificatif > 0 ? 'color: #b45309;' : '' ?>"><?= $sansJustificatif ?></div>
                    <div class="kpi-sub">
                        <?php if ($sansJustificatif > 0): ?>
                            Frais en attente à vérifier
                        <?php elseif ($parStatut['EN_ATTENTE']['nb'] > 0): ?>
                            Tous les frais en attente ont un justificatif
                        <?php else: ?>
                            Aucun frais en attente
                        <?php endif; ?>
                    </div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Dépenses · <?= e(moisCompletFr($targetYm)) ?></div>
                    <div class="kpi-value"><?= e(formatMontant($totalMois, 0)) ?></div>
                    <div class="kpi-sub"><?= $nbFraisMois ?> frais (hors refusés)</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Taux d'approbation</div>
                    <div class="kpi-value"><?= $tauxApprobation === null ? '—' : $tauxApprobation . ' %' ?></div>
                    <div class="kpi-sub">
                        <?php if ($tauxApprobation === null): ?>
                            Aucune décision pour le moment
                        <?php else: ?>
                            <?= $approuves ?> approuvés · <?= $parStatut['REFUSE']['nb'] ?> refusés
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <div class="dashboard-grid">
                <!-- Colonne gauche -->
                <div class="dashboard-left">
                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Frais à valider</h2>
                            <a href="frais_equipe.php" class="section-link">Tout voir</a>
                        </div>

                        <div class="table-card">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employé</th>
                                        <th>Date</th>
                                        <th>Catégorie</th>
                                        <th>Montant</th>
                                        <th>Justif.</th>
                                        <th>Ancienneté</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($aValider)): ?>
                                        <tr>
                                            <td colspan="7" class="empty-state">Aucun frais en attente : tout est à jour.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($aValider as $f): ?>
                                            <?php $jours = (int) $f['jours']; ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e((string) $f['prenom'] . ' ' . (string) $f['nom']) ?></strong><br>
                                                    <span style="color: var(--text-muted); font-size: 12px;"><?= e((string) $f['destination']) ?></span>
                                                </td>
                                                <td><?= e(formatDateCourteFr((string) $f['date'])) ?></td>
                                                <td><?= e((string) $f['categorie']) ?></td>
                                                <td><strong><?= e(formatMontant((float) $f['montant'])) ?></strong></td>
                                                <td>
                                                    <?php if ((int) $f['nb_justificatifs'] > 0): ?>
                                                        <?= (int) $f['nb_justificatifs'] ?>
                                                    <?php else: ?>
                                                        <span class="badge badge-attente">Aucun</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="<?= $jours >= 14 ? 'color: #b91c1c; font-weight: 600;' : '' ?>">
                                                    <?= e(libelleAnciennete($jours)) ?>
                                                </td>
                                                <td>
                                                    <a href="detail_frais.php?id=<?= (int) $f['id'] ?>" class="section-link">Examiner</a>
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
                            <h2 class="section-title">Dépenses par catégorie · <?= e(moisCompletFr($targetYm)) ?></h2>
                        </div>

                        <?php if (empty($parCategorie)): ?>
                            <div class="empty-state">Aucune dépense enregistrée sur cette période.</div>
                        <?php else: ?>
                            <div class="category-list">
                                <?php foreach ($parCategorie as $index => $cat): ?>
                                    <?php
                                    $total = (float) $cat['total'];
                                    $pct = $maxCategorie > 0 ? max(8, (int) round($total / $maxCategorie * 100)) : 0;
                                    $barClass = $index === 2 ? 'is-teal' : ($index >= 3 ? 'is-muted' : '');
                                    ?>
                                    <div class="category-row">
                                        <span class="category-name"><?= e((string) $cat['libelle']) ?></span>
                                        <div class="progress-track">
                                            <div class="progress-fill <?= $barClass ?>" style="width: <?= $pct ?>%;"></div>
                                        </div>
                                        <span class="category-amount"><?= e(formatMontant($total, 0)) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Colonne droite -->
                <div class="dashboard-left">
                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Mon équipe</h2>
                        </div>

                        <?php if (empty($equipe)): ?>
                            <div class="card empty-state">Aucun employé n'est rattaché à votre équipe pour le moment.</div>
                        <?php else: ?>
                            <div class="missions-stack">
                                <?php foreach ($equipe as $emp): ?>
                                    <a href="frais_equipe.php?statut=TOUS&amp;employe_id=<?= (int) $emp['id'] ?>"
                                       style="text-decoration: none; color: inherit; display: block;">
                                        <div class="mission-item-card">
                                            <div class="mission-item-top">
                                                <div class="mission-icon-box">
                                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <circle cx="12" cy="8" r="4"/>
                                                        <path d="M4 20c1.5-4 5-6 8-6s6.5 2 8 6"/>
                                                    </svg>
                                                </div>
                                                <div>
                                                    <div class="mission-city"><?= e((string) $emp['prenom'] . ' ' . (string) $emp['nom']) ?></div>
                                                    <div class="mission-dates">
                                                        <?php if ((int) $emp['nb_attente'] > 0): ?>
                                                            <?= (int) $emp['nb_attente'] ?> frais en attente
                                                        <?php else: ?>
                                                            Rien en attente
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="mission-item-footer">
                                                <span class="mission-count"><?= (int) $emp['nb_frais'] ?> frais au total</span>
                                                <span class="mission-total"><?= e(formatMontant((float) $emp['total'], 0)) ?></span>
                                            </div>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Mes dernières décisions</h2>
                        </div>

                        <div class="table-card">
                            <table>
                                <tbody>
                                    <?php if (empty($decisions)): ?>
                                        <tr><td class="empty-state">Aucune décision pour le moment.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($decisions as $d): ?>
                                            <tr>
                                                <td>
                                                    <a href="detail_frais.php?id=<?= (int) $d['frais_id'] ?>" class="section-link">
                                                        <?= e((string) $d['prenom'] . ' ' . (string) $d['nom']) ?>
                                                    </a><br>
                                                    <span style="color: var(--text-muted); font-size: 12px;">
                                                        <?= e((string) $d['categorie']) ?> · <?= e(formatDateCourteFr((string) $d['date_validation'])) ?>
                                                    </span>
                                                </td>
                                                <td><strong><?= e(formatMontant((float) $d['montant'], 0)) ?></strong></td>
                                                <td>
                                                    <?php if ((int) $d['approuve'] === 1): ?>
                                                        <span class="badge badge-valide">• Validé</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-refuse">• Refusé</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
