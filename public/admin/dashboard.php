<?php

declare(strict_types=1);

// Tableau de bord ADMINISTRATEUR : vue globale de l'application
// (utilisateurs, circulation des frais, points d'attention).

require_once __DIR__ . '/../../app/includes/auth_admin.php';

$prenomAdmin = (string) ($currentUser['prenom'] ?? 'Administrateur');

// 1. Utilisateurs par rôle (comptes actifs) et comptes inactifs
$utilisateurs = ['EMPLOYE' => 0, 'MANAGER' => 0, 'ADMIN' => 0];
$nbInactifs = 0;
foreach ($pdo->query('SELECT role, statut, COUNT(*) AS nb FROM utilisateur GROUP BY role, statut')->fetchAll() as $row) {
    if ($row['statut'] === 'ACTIF') {
        $utilisateurs[(string) $row['role']] = (int) $row['nb'];
    } else {
        $nbInactifs += (int) $row['nb'];
    }
}
$totalActifs = array_sum($utilisateurs);

// 2. Frais de toute l'application par statut
$parStatut = [
    'EN_ATTENTE' => ['nb' => 0, 'total' => 0.0],
    'VALIDE'     => ['nb' => 0, 'total' => 0.0],
    'REFUSE'     => ['nb' => 0, 'total' => 0.0],
    'REMBOURSE'  => ['nb' => 0, 'total' => 0.0],
];
$stmt = $pdo->query('SELECT statut, COUNT(*) AS nb, COALESCE(SUM(montant), 0) AS total FROM frais GROUP BY statut');
foreach ($stmt->fetchAll() as $row) {
    $statut = (string) $row['statut'];
    if (isset($parStatut[$statut])) {
        $parStatut[$statut] = ['nb' => (int) $row['nb'], 'total' => (float) $row['total']];
    }
}

// 3. Mois affiché : mois courant, sinon le dernier mois ayant des frais
$targetYm = date('Y-m');
$stmt = $pdo->prepare("SELECT COUNT(*) FROM frais WHERE DATE_FORMAT(date, '%Y-%m') = :ym");
$stmt->execute(['ym' => $targetYm]);
if ((int) $stmt->fetchColumn() === 0) {
    $dernierMois = $pdo->query("SELECT DATE_FORMAT(MAX(date), '%Y-%m') FROM frais")->fetchColumn();
    if (is_string($dernierMois) && $dernierMois !== '') {
        $targetYm = $dernierMois;
    }
}

// 4. Dépenses du mois (hors frais refusés) par catégorie
$stmt = $pdo->prepare(
    "SELECT c.libelle, COALESCE(SUM(f.montant), 0) AS total, COUNT(*) AS nb
     FROM frais f
     INNER JOIN categorie_frais c ON f.categorie_id = c.id
     WHERE DATE_FORMAT(f.date, '%Y-%m') = :ym AND f.statut <> 'REFUSE'
     GROUP BY c.id, c.libelle
     ORDER BY total DESC, c.libelle ASC"
);
$stmt->execute(['ym' => $targetYm]);
$parCategorie = $stmt->fetchAll();

$totalMois = 0.0;
$nbFraisMois = 0;
$maxCategorie = 0.0;
foreach ($parCategorie as $cat) {
    $totalMois += (float) $cat['total'];
    $nbFraisMois += (int) $cat['nb'];
    $maxCategorie = max($maxCategorie, (float) $cat['total']);
}

// 5. Évolution : les 6 derniers mois ayant des frais (hors refusés), du plus ancien au plus récent
$evolution = $pdo->query(
    "SELECT DATE_FORMAT(date, '%Y-%m') AS ym, COALESCE(SUM(montant), 0) AS total
     FROM frais
     WHERE statut <> 'REFUSE'
     GROUP BY ym
     ORDER BY ym DESC
     LIMIT 6"
)->fetchAll();
$evolution = array_reverse($evolution);
$maxEvolution = 0.0;
foreach ($evolution as $mois) {
    $maxEvolution = max($maxEvolution, (float) $mois['total']);
}

// 6. Points d'attention
$employesSansManager = (int) $pdo->query(
    "SELECT COUNT(*) FROM utilisateur WHERE role = 'EMPLOYE' AND statut = 'ACTIF' AND manager_id IS NULL"
)->fetchColumn();

$managersSansEquipe = (int) $pdo->query(
    "SELECT COUNT(*) FROM utilisateur mg
     WHERE mg.role = 'MANAGER' AND mg.statut = 'ACTIF'
       AND NOT EXISTS (SELECT 1 FROM utilisateur e WHERE e.manager_id = mg.id)"
)->fetchColumn();

$fraisEnRetard = (int) $pdo->query(
    "SELECT COUNT(*) FROM frais WHERE statut = 'EN_ATTENTE' AND date < (CURDATE() - INTERVAL 30 DAY)"
)->fetchColumn();

$alertes = [
    [
        'label'  => 'Employés sans manager',
        'detail' => 'Leurs frais ne peuvent être validés par personne',
        'nb'     => $employesSansManager,
        'href'   => 'liste_utilisateurs.php?role=EMPLOYE',
    ],
    [
        'label'  => 'Frais en attente depuis plus de 30 jours',
        'detail' => 'Retard de validation à relancer',
        'nb'     => $fraisEnRetard,
        'href'   => null,
    ],
    [
        'label'  => 'Managers sans équipe',
        'detail' => 'Aucun employé ne leur est rattaché',
        'nb'     => $managersSansEquipe,
        'href'   => 'liste_utilisateurs.php?role=MANAGER',
    ],
    [
        'label'  => 'Comptes désactivés',
        'detail' => 'Utilisateurs inactifs',
        'nb'     => $nbInactifs,
        'href'   => 'liste_utilisateurs.php',
    ],
];

// 7. Activité par équipe (manager) : charge et dépenses du mois affiché
$stmt = $pdo->prepare(
    "SELECT mg.id, mg.prenom, mg.nom,
            COUNT(DISTINCT e.id) AS nb_employes,
            COALESCE(SUM(CASE WHEN f.statut = 'EN_ATTENTE' THEN 1 ELSE 0 END), 0) AS nb_attente,
            COALESCE(SUM(CASE WHEN f.statut <> 'REFUSE' AND DATE_FORMAT(f.date, '%Y-%m') = :ym THEN f.montant ELSE 0 END), 0) AS total_mois
     FROM utilisateur mg
     LEFT JOIN utilisateur e ON e.manager_id = mg.id
     LEFT JOIN mission m ON m.employe_id = e.id
     LEFT JOIN frais f ON f.mission_id = m.id
     WHERE mg.role = 'MANAGER' AND mg.statut = 'ACTIF'
     GROUP BY mg.id, mg.prenom, mg.nom
     ORDER BY nb_attente DESC, total_mois DESC, mg.prenom ASC
     LIMIT 5"
);
$stmt->execute(['ym' => $targetYm]);
$equipes = $stmt->fetchAll();

// 8. Dernières connexions
$connexions = $pdo->query(
    'SELECT prenom, nom, role, derniere_connexion
     FROM utilisateur
     WHERE derniere_connexion IS NOT NULL
     ORDER BY derniere_connexion DESC
     LIMIT 5'
)->fetchAll();

function formatMontant(float $montant, int $decimals = 2): string
{
    return number_format($montant, $decimals, ',', ' ') . ' DH';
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

function moisAbregeFr(string $ym): string
{
    $m = (int) (explode('-', $ym)[1] ?? date('n'));
    $mois = [
        1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.',
        5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août',
        9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.',
    ];
    return ($mois[$m] ?? '') . ' ' . substr($ym, 0, 4);
}

function formatDateHeureFr(string $dt): string
{
    $ts = strtotime($dt);
    return $ts === false ? $dt : date('d/m/Y H:i', $ts);
}

function classeBadgeRole(string $role): string
{
    return match ($role) {
        'ADMIN'   => 'badge-admin',
        'MANAGER' => 'badge-manager',
        default   => 'badge-employe',
    };
}

function libelleRole(string $role): string
{
    return match ($role) {
        'ADMIN'   => 'Administrateur',
        'MANAGER' => 'Manager',
        default   => 'Employé',
    };
}

$libellesStatut = [
    'EN_ATTENTE' => ['class' => 'badge-attente', 'label' => '• En attente'],
    'VALIDE'     => ['class' => 'badge-valide', 'label' => '• Validé (à rembourser)'],
    'REFUSE'     => ['class' => 'badge-refuse', 'label' => '• Refusé'],
    'REMBOURSE'  => ['class' => 'badge-rembourse', 'label' => '• Remboursé'],
];
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Administrateur — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Bonjour, <?= e($prenomAdmin) ?></h1>
                <p>Vue d'ensemble de l'application : utilisateurs, frais et points d'attention.</p>
            </div>
            <div class="topbar-actions">
                <a href="rapports.php" class="btn btn-secondary">Rapports</a>
                <a href="creer_utilisateur.php" class="btn btn-primary">Créer un utilisateur</a>
            </div>
        </header>

        <div class="container">
            <!-- Indicateurs -->
            <section class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Utilisateurs actifs</div>
                    <div class="kpi-value"><?= $totalActifs ?></div>
                    <div class="kpi-sub">
                        <?= $utilisateurs['EMPLOYE'] ?> employés · <?= $utilisateurs['MANAGER'] ?> managers · <?= $utilisateurs['ADMIN'] ?> admin
                    </div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Frais en attente</div>
                    <div class="kpi-value"><?= $parStatut['EN_ATTENTE']['nb'] ?></div>
                    <div class="kpi-sub"><?= e(formatMontant($parStatut['EN_ATTENTE']['total'], 0)) ?> à valider</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Validés, à rembourser</div>
                    <div class="kpi-value"><?= $parStatut['VALIDE']['nb'] ?></div>
                    <div class="kpi-sub"><?= e(formatMontant($parStatut['VALIDE']['total'], 0)) ?> à verser</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Dépenses · <?= e(moisCompletFr($targetYm)) ?></div>
                    <div class="kpi-value"><?= e(formatMontant($totalMois, 0)) ?></div>
                    <div class="kpi-sub"><?= $nbFraisMois ?> frais (hors refusés)</div>
                </div>
            </section>

            <div class="dashboard-grid">
                <!-- Colonne gauche -->
                <div class="dashboard-left">
                    <div class="card card-compact">
                        <div class="section-header" style="margin-bottom: 16px;">
                            <h2 class="section-title">Évolution des dépenses</h2>
                            <a href="rapports.php" class="section-link">Rapports</a>
                        </div>

                        <?php if (empty($evolution)): ?>
                            <div class="empty-state">Aucune dépense enregistrée pour le moment.</div>
                        <?php else: ?>
                            <div class="category-list">
                                <?php foreach ($evolution as $mois): ?>
                                    <?php
                                    $total = (float) $mois['total'];
                                    $pct = $maxEvolution > 0 ? max(6, (int) round($total / $maxEvolution * 100)) : 0;
                                    $estMoisAffiche = $mois['ym'] === $targetYm;
                                    ?>
                                    <div class="category-row">
                                        <span class="category-name"><?= e(moisAbregeFr((string) $mois['ym'])) ?></span>
                                        <div class="progress-track">
                                            <div class="progress-fill <?= $estMoisAffiche ? '' : 'is-muted' ?>" style="width: <?= $pct ?>%;"></div>
                                        </div>
                                        <span class="category-amount"><?= e(formatMontant($total, 0)) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card card-compact">
                        <div class="section-header" style="margin-bottom: 16px;">
                            <h2 class="section-title">Dépenses par catégorie · <?= e(moisCompletFr($targetYm)) ?></h2>
                            <a href="categories.php" class="section-link">Gérer</a>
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

                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Frais par statut</h2>
                        </div>
                        <div class="table-card">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Statut</th>
                                        <th>Nombre de frais</th>
                                        <th>Montant</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($libellesStatut as $code => $info): ?>
                                        <tr>
                                            <td><span class="badge <?= e($info['class']) ?>"><?= e($info['label']) ?></span></td>
                                            <td><?= $parStatut[$code]['nb'] ?></td>
                                            <td><strong><?= e(formatMontant($parStatut[$code]['total'])) ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Colonne droite -->
                <div class="dashboard-left">
                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Points d'attention</h2>
                        </div>
                        <div class="table-card">
                            <table>
                                <tbody>
                                    <?php foreach ($alertes as $a): ?>
                                        <tr>
                                            <td>
                                                <?php if ($a['href'] !== null && $a['nb'] > 0): ?>
                                                    <a href="<?= e($a['href']) ?>" class="section-link"><?= e($a['label']) ?></a>
                                                <?php else: ?>
                                                    <strong><?= e($a['label']) ?></strong>
                                                <?php endif; ?><br>
                                                <span style="color: var(--text-muted); font-size: 12px;"><?= e($a['detail']) ?></span>
                                            </td>
                                            <td>
                                                <?php if ($a['nb'] > 0): ?>
                                                    <span class="badge badge-attente"><?= (int) $a['nb'] ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-valide">• OK</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Activité par équipe</h2>
                            <a href="liste_utilisateurs.php?role=MANAGER" class="section-link">Managers</a>
                        </div>
                        <div class="table-card">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Manager</th>
                                        <th>En attente</th>
                                        <th><?= e(moisCompletFr($targetYm)) ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($equipes)): ?>
                                        <tr><td colspan="3" class="empty-state">Aucun manager actif.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($equipes as $eq): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e((string) $eq['prenom'] . ' ' . (string) $eq['nom']) ?></strong><br>
                                                    <span style="color: var(--text-muted); font-size: 12px;"><?= (int) $eq['nb_employes'] ?> employé(s)</span>
                                                </td>
                                                <td><?= (int) $eq['nb_attente'] ?></td>
                                                <td><strong><?= e(formatMontant((float) $eq['total_mois'], 0)) ?></strong></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <div class="section-header">
                            <h2 class="section-title">Dernières connexions</h2>
                        </div>
                        <div class="table-card">
                            <table>
                                <tbody>
                                    <?php if (empty($connexions)): ?>
                                        <tr><td class="empty-state">Aucune connexion enregistrée.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($connexions as $c): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e((string) $c['prenom'] . ' ' . (string) $c['nom']) ?></strong><br>
                                                    <span style="color: var(--text-muted); font-size: 12px;"><?= e(formatDateHeureFr((string) $c['derniere_connexion'])) ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge <?= e(classeBadgeRole((string) $c['role'])) ?>"><?= e(libelleRole((string) $c['role'])) ?></span>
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
