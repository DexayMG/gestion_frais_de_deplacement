<?php

declare(strict_types=1);

// Détail de mon frais : l'employé voit le statut et, en cas de refus, le commentaire du manager (US-21)

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../app/config/db.php';

$employeId = (int) $currentUser['id'];
$fraisId   = (int) ($_GET['id'] ?? 0);

$statuts = [
    'EN_ATTENTE' => 'En attente',
    'VALIDE'     => 'Validé',
    'REFUSE'     => 'Refusé',
    'REMBOURSE'  => 'Remboursé',
];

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

// Le frais doit appartenir à l'une de MES missions
$stmt = $pdo->prepare(
    'SELECT f.id, f.`date`, f.montant, f.description, f.statut,
            m.destination, c.libelle AS categorie
       FROM frais f
       INNER JOIN mission m ON f.mission_id = m.id
       INNER JOIN categorie_frais c ON f.categorie_id = c.id
      WHERE f.id = :id AND m.employe_id = :employe_id'
);
$stmt->execute(['id' => $fraisId, 'employe_id' => $employeId]);
$frais = $stmt->fetch();

if (!$frais) {
    refuser('Ce frais n\'existe pas ou ne vous appartient pas.');
}

$stmtJ = $pdo->prepare('SELECT id, nom_fichier, date_upload FROM justificatif WHERE frais_id = :id ORDER BY date_upload');
$stmtJ->execute(['id' => $fraisId]);
$justificatifs = $stmtJ->fetchAll();

$stmtV = $pdo->prepare(
    'SELECT v.approuve, v.commentaire, v.date_validation, u.prenom, u.nom
       FROM validation v
       INNER JOIN utilisateur u ON v.manager_id = u.id
      WHERE v.frais_id = :id'
);
$stmtV->execute(['id' => $fraisId]);
$decision = $stmtV->fetch();
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détail du frais — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Détail du frais</h1>
                <p><?= e((string) $frais['destination']) ?> · <?= e((string) $frais['categorie']) ?></p>
            </div>
            <div class="topbar-actions">
                <a href="mes_frais.php" class="btn btn-secondary">Retour à mes frais</a>
            </div>
        </header>

        <div class="container">
            <?php if ($decision && (int) $decision['approuve'] === 0): ?>
                <div class="alert alert-error">
                    <strong>Frais refusé</strong>
                    le <?= e(formatDateFr((string) $decision['date_validation'])) ?>
                    par <?= e($decision['prenom'] . ' ' . $decision['nom']) ?>.
                    <br>
                    Motif : <?= e((string) $decision['commentaire']) ?>
                </div>
            <?php endif; ?>

            <div class="card" style="margin-bottom: 20px;">
                <h2 class="card-title">Informations</h2>
                <div style="display: grid; grid-template-columns: 180px 1fr; gap: 10px 16px;">
                    <span style="color: var(--text-muted);">Mission</span>
                    <span><?= e((string) $frais['destination']) ?></span>

                    <span style="color: var(--text-muted);">Catégorie</span>
                    <span><?= e((string) $frais['categorie']) ?></span>

                    <span style="color: var(--text-muted);">Date du frais</span>
                    <span><?= e(formatDateFr((string) $frais['date'])) ?></span>

                    <span style="color: var(--text-muted);">Montant</span>
                    <strong><?= e(number_format((float) $frais['montant'], 2, ',', ' ')) ?> DH</strong>

                    <span style="color: var(--text-muted);">Description</span>
                    <span><?= e((string) ($frais['description'] ?? '')) !== '' ? e((string) $frais['description']) : '—' ?></span>

                    <span style="color: var(--text-muted);">Statut</span>
                    <span>
                        <span class="badge <?= e(classeBadge((string) $frais['statut'])) ?>">
                            <?= e($statuts[$frais['statut']] ?? (string) $frais['statut']) ?>
                        </span>
                    </span>
                </div>
            </div>

            <div class="card">
                <h2 class="card-title">Justificatifs (<?= count($justificatifs) ?>)</h2>
                <?php if (empty($justificatifs)): ?>
                    <p class="empty-state">Aucun justificatif joint.</p>
                <?php else: ?>
                    <ul style="margin-left: 18px;">
                        <?php foreach ($justificatifs as $j): ?>
                            <li>
                                <?= e((string) $j['nom_fichier']) ?>
                                <a href="../telecharger_justificatif.php?id=<?= (int) $j['id'] ?>"
   class="btn btn-secondary"
   style="margin-left: 10px;">
    Télécharger
</a>
                                <span style="color: var(--text-muted);">· ajouté le <?= e(formatDateFr((string) $j['date_upload'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
