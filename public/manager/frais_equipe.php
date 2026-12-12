<?php

declare(strict_types=1);

// US-19 : le manager consulte les frais de SON équipe (par défaut : ceux en attente)

require_once __DIR__ . '/../../app/includes/auth_manager.php';
require_once __DIR__ . '/../../app/config/db.php';

$managerId = (int) $currentUser['id'];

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

// Message de la dernière décision (affiché une seule fois)
$flash = $_SESSION['equipe_flash'] ?? null;
unset($_SESSION['equipe_flash']);

// Les employés que j'encadre (pour le filtre)
$stmtEquipe = $pdo->prepare(
    'SELECT id, prenom, nom FROM utilisateur WHERE manager_id = :manager_id ORDER BY prenom, nom'
);
$stmtEquipe->execute(['manager_id' => $managerId]);
$equipe = $stmtEquipe->fetchAll();
$idsEquipe = array_map('intval', array_column($equipe, 'id'));

// Filtres : par défaut on affiche les frais EN_ATTENTE
$filtreStatut = isset($_GET['statut']) ? (string) $_GET['statut'] : 'EN_ATTENTE';
if ($filtreStatut !== 'TOUS' && !isset($statuts[$filtreStatut])) {
    $filtreStatut = 'EN_ATTENTE';
}
$filtreEmploye = (int) ($_GET['employe_id'] ?? 0);
if ($filtreEmploye > 0 && !in_array($filtreEmploye, $idsEquipe, true)) {
    $filtreEmploye = 0;
}
$filtreDu = (string) ($_GET['du'] ?? '');
$filtreAu = (string) ($_GET['au'] ?? '');

// Requête : TOUJOURS limitée aux employés que j'encadre
$sql = 'SELECT f.id, f.`date`, f.montant, f.statut,
               m.destination, c.libelle AS categorie,
               e.prenom, e.nom,
               (SELECT COUNT(*) FROM justificatif j WHERE j.frais_id = f.id) AS nb_justificatifs
          FROM frais f
          INNER JOIN mission m ON f.mission_id = m.id
          INNER JOIN utilisateur e ON m.employe_id = e.id
          INNER JOIN categorie_frais c ON f.categorie_id = c.id
         WHERE e.manager_id = :manager_id';
$params = ['manager_id' => $managerId];

if ($filtreStatut !== 'TOUS') {
    $sql .= ' AND f.statut = :statut';
    $params['statut'] = $filtreStatut;
}
if ($filtreEmploye > 0) {
    $sql .= ' AND e.id = :employe_id';
    $params['employe_id'] = $filtreEmploye;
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
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Frais de l'équipe — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Frais de l'équipe</h1>
                <p><?= count($fraisListe) ?> frais affichés · seuls les employés que vous encadrez sont concernés.</p>
            </div>
        </header>

        <div class="container">
            <?php if ($flash !== null): ?>
                <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= e((string) $flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if (empty($equipe)): ?>
                <div class="card">
                    <p class="empty-state">Aucun employé n'est rattaché à votre compte pour le moment. Contactez l'administrateur.</p>
                </div>
            <?php else: ?>

            <!-- Filtres -->
            <form method="get" action="" class="card card-compact" style="margin-bottom: 20px;">
                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px;">
                    <div class="form-group">
                        <label for="employe_id">Employé</label>
                        <select id="employe_id" name="employe_id" class="form-control">
                            <option value="0">Toute l'équipe</option>
                            <?php foreach ($equipe as $emp): ?>
                                <option value="<?= (int) $emp['id'] ?>" <?= (int) $emp['id'] === $filtreEmploye ? 'selected' : '' ?>>
                                    <?= e($emp['prenom'] . ' ' . $emp['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="statut">Statut</label>
                        <select id="statut" name="statut" class="form-control">
                            <option value="TOUS" <?= $filtreStatut === 'TOUS' ? 'selected' : '' ?>>Tous</option>
                            <?php foreach ($statuts as $code => $libelle): ?>
                                <option value="<?= e($code) ?>" <?= $code === $filtreStatut ? 'selected' : '' ?>>
                                    <?= e($libelle) ?>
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
                    <a href="frais_equipe.php" class="btn btn-secondary">Réinitialiser</a>
                    <button type="submit" class="btn btn-primary">Filtrer</button>
                </div>
            </form>

            <!-- Liste -->
            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Employé</th>
                            <th>Date</th>
                            <th>Mission</th>
                            <th>Catégorie</th>
                            <th>Montant</th>
                            <th>Justificatifs</th>
                            <th>Statut</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($fraisListe)): ?>
                            <tr>
                                <td colspan="8" class="empty-state">Aucun frais ne correspond à ces filtres.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($fraisListe as $f): ?>
                                <tr>
                                    <td><strong><?= e($f['prenom'] . ' ' . $f['nom']) ?></strong></td>
                                    <td><?= e(formatDateFr((string) $f['date'])) ?></td>
                                    <td><?= e((string) $f['destination']) ?></td>
                                    <td><?= e((string) $f['categorie']) ?></td>
                                    <td><strong><?= e(number_format((float) $f['montant'], 2, ',', ' ')) ?> DH</strong></td>
                                    <td><?= (int) $f['nb_justificatifs'] ?></td>
                                    <td>
                                        <span class="badge <?= e(classeBadge((string) $f['statut'])) ?>">
                                            <?= e($statuts[$f['statut']] ?? (string) $f['statut']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="detail_frais.php?id=<?= (int) $f['id'] ?>" class="section-link">
                                            <?= $f['statut'] === 'EN_ATTENTE' ? 'Examiner' : 'Voir' ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr>
                                <td colspan="4"><strong>Total</strong></td>
                                <td colspan="4"><strong><?= e(number_format($total, 2, ',', ' ')) ?> DH</strong></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php endif; ?>
        </div>
    </main>
</body>
</html>
