<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];

$statuts = [
    'EN_ATTENTE' => 'En attente',
    'VALIDE'     => 'Validé',
    'REFUSE'     => 'Refusé',
    'REMBOURSE'  => 'Remboursé',
];

function estDateValide(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function formatDateFr(string $date): string
{
    $ts = strtotime($date);
    return $ts === false ? $date : date('d/m/Y', $ts);
}

function classeBadge(string $statut): string
{
    return match ($statut) {
        'EN_ATTENTE' => 'badge-attente',
        'VALIDE'     => 'badge-valide',
        'REFUSE'     => 'badge-refuse',
        'REMBOURSE'  => 'badge-rembourse',
        default      => 'badge-employe',
    };
}

// Mes missions (pour le filtre)
$stmtMissions = $pdo->prepare(
    'SELECT id, destination, date_debut FROM mission
     WHERE employe_id = :employe_id ORDER BY date_debut DESC'
);
$stmtMissions->execute(['employe_id' => $employeId]);
$missions = $stmtMissions->fetchAll();

// Filtres reçus dans l'adresse (GET)
$filtreStatut  = (string) ($_GET['statut'] ?? '');
$filtreMission = (int) ($_GET['mission_id'] ?? 0);
$filtreDu      = (string) ($_GET['du'] ?? '');
$filtreAu      = (string) ($_GET['au'] ?? '');

// Requête : toujours limitée à MES frais, puis filtres facultatifs
$sql = 'SELECT f.id, f.`date`, f.montant, f.statut,
               m.destination, c.libelle AS categorie,
               v.commentaire AS commentaire_manager,
               (SELECT COUNT(*) FROM justificatif j WHERE j.frais_id = f.id) AS nb_justificatifs
        FROM frais f
        INNER JOIN mission m ON f.mission_id = m.id
        INNER JOIN categorie_frais c ON f.categorie_id = c.id
        LEFT JOIN validation v ON v.frais_id = f.id
        WHERE m.employe_id = :employe_id';

$params = ['employe_id' => $employeId];

if (isset($statuts[$filtreStatut])) {
    $sql .= ' AND f.statut = :statut';
    $params['statut'] = $filtreStatut;
} else {
    $filtreStatut = '';
}

if ($filtreMission > 0) {
    $sql .= ' AND f.mission_id = :mission_id';
    $params['mission_id'] = $filtreMission;
}

if (estDateValide($filtreDu)) {
    $sql .= ' AND f.`date` >= :du';
    $params['du'] = $filtreDu;
} else {
    $filtreDu = '';
}

if (estDateValide($filtreAu)) {
    $sql .= ' AND f.`date` <= :au';
    $params['au'] = $filtreAu;
} else {
    $filtreAu = '';
}

$sql .= ' ORDER BY f.`date` DESC, f.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$fraisListe = $stmt->fetchAll();

$total = 0.0;
foreach ($fraisListe as $f) {
    $total += (float) $f['montant'];
}

$totauxStatuts = [
    'EN_ATTENTE' => 0.0,
    'VALIDE' => 0.0,
    'REMBOURSE' => 0.0,
];

foreach ($fraisListe as $f) {
    $statut = (string) $f['statut'];

    if (array_key_exists($statut, $totauxStatuts)) {
        $totauxStatuts[$statut] += (float) $f['montant'];
    }
}

?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes frais — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Mes frais</h1>
                <p>Historique de toutes vos déclarations.</p>
            </div>
            <div class="topbar-actions">
                <a href="declarer_frais.php" class="btn btn-primary">Déclarer un frais</a>
            </div>
        </header>

        <div class="container">
           
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 20px;">

    <div class="card">
        <p>En attente</p>
        <h2><?= e(number_format($totauxStatuts['EN_ATTENTE'], 2, ',', ' ')) ?> DH</h2>
    </div>

    <div class="card">
        <p>Validé</p>
        <h2><?= e(number_format($totauxStatuts['VALIDE'], 2, ',', ' ')) ?> DH</h2>
    </div>

    <div class="card">
        <p>Remboursé</p>
        <h2><?= e(number_format($totauxStatuts['REMBOURSE'], 2, ',', ' ')) ?> DH</h2>
    </div>

</div>

            <!-- Filtres -->
            <form method="get" action="" class="card card-compact" style="margin-bottom: 20px;">
                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px;">
                    <div class="form-group">
                        <label for="statut">Statut</label>
                        <select id="statut" name="statut" class="form-control">
                            <option value="">Tous</option>
                            <?php foreach ($statuts as $code => $libelle): ?>
                                <option value="<?= e($code) ?>" <?= $code === $filtreStatut ? 'selected' : '' ?>>
                                    <?= e($libelle) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="mission_id">Mission</label>
                        <select id="mission_id" name="mission_id" class="form-control">
                            <option value="0">Toutes</option>
                            <?php foreach ($missions as $m): ?>
                                <option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === $filtreMission ? 'selected' : '' ?>>
                                    <?= e($m['destination'] . ' (' . formatDateFr($m['date_debut']) . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="du">Du</label>
                        <input type="date" id="du" name="du" class="form-control" value="<?= e($filtreDu) ?>">
                    </div>
                    <div class="form-group">
                        <label for="au">Au</label>
                        <input type="date" id="au" name="au" class="form-control" value="<?= e($filtreAu) ?>">
                    </div>
                </div>
                <div class="form-actions">
                    <a href="mes_frais.php" class="btn btn-secondary">Réinitialiser</a>
                    <button type="submit" class="btn btn-primary">Filtrer</button>
                </div>
            </form>

            <!-- Liste -->
            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Mission</th>
                            <th>Catégorie</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($fraisListe)): ?>
                            <tr>
                                <td colspan="6" class="empty-state">Aucun frais.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($fraisListe as $f): ?>
                                <tr>
                                    <td><strong><?= e(formatDateFr((string) $f['date'])) ?></strong></td>
                                    <td><?= e((string) $f['destination']) ?></td>
                                    <td><?= e((string) $f['categorie']) ?></td>
                                    <td><strong><?= e(number_format((float) $f['montant'], 2, ',', ' ')) ?> DH</strong></td>
                                    <td>
                                        <span class="badge <?= e(classeBadge((string) $f['statut'])) ?>">
                                            <?= e($statuts[$f['statut']] ?? (string) $f['statut']) ?>
                                        </span>

                                
<?php if ($f['statut'] === 'REFUSE' && !empty($f['commentaire_manager'])): ?>
    <div style="margin-top: 6px; font-size: 12px; color: #b91c1c;">
        <strong>Motif du refus :</strong>
        <?= e((string) $f['commentaire_manager']) ?>
    </div>
<?php endif; ?>

                                    </td>
                                    <td>
                                        <a href="justificatifs_frais.php?frais_id=<?= (int) $f['id'] ?>" class="section-link">
                                            Justificatifs (<?= (int) $f['nb_justificatifs'] ?>)
                                        </a>
                                        <?php if ($f['statut'] === 'EN_ATTENTE'): ?>
                                            &nbsp;·&nbsp;
                                            <a href="modifier_frais.php?id=<?= (int) $f['id'] ?>" class="section-link">Modifier</a>
                                            &nbsp;·&nbsp;
                                            <a href="supprimer_frais.php?id=<?= (int) $f['id'] ?>" class="section-link" style="color: #b91c1c;">Supprimer</a>
                                        <?php else: ?>
                                            &nbsp;·&nbsp;
                                            <a href="detail_frais.php?id=<?= (int) $f['id'] ?>" class="section-link">Voir le détail</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr>
                                <td colspan="3"><strong>Total</strong></td>
                                <td colspan="3"><strong><?= e(number_format($total, 2, ',', ' ')) ?> DH</strong></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</body>
</html>