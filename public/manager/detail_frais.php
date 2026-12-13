<?php

declare(strict_types=1);

// Détail d'un frais de mon équipe : point d'arrivée de US-19, porte les décisions
// (US-20 valider, US-21 refuser, US-22 rembourser).

require_once __DIR__ . '/../../app/includes/auth_manager.php';
require_once __DIR__ . '/../../app/config/db.php';

$managerId = (int) $currentUser['id'];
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

// Le frais doit appartenir à un employé que j'encadre (sinon : même réponse que s'il n'existait pas)
$stmt = $pdo->prepare(
    'SELECT f.id, f.`date`, f.montant, f.description, f.statut,
            m.destination, m.date_debut, m.date_fin,
            c.libelle AS categorie,
            e.prenom, e.nom
       FROM frais f
       INNER JOIN mission m ON f.mission_id = m.id
       INNER JOIN utilisateur e ON m.employe_id = e.id
       INNER JOIN categorie_frais c ON f.categorie_id = c.id
      WHERE f.id = :id AND e.manager_id = :manager_id'
);
$stmt->execute(['id' => $fraisId, 'manager_id' => $managerId]);
$frais = $stmt->fetch();

if (!$frais) {
    refuser('Ce frais n\'existe pas ou n\'appartient pas à votre équipe.');
}

// Justificatifs joints
$stmtJ = $pdo->prepare('SELECT id, nom_fichier, date_upload FROM justificatif WHERE frais_id = :id ORDER BY date_upload');
$stmtJ->execute(['id' => $fraisId]);
$justificatifs = $stmtJ->fetchAll();

// Décision déjà enregistrée, s'il y en a une
$stmtV = $pdo->prepare(
    'SELECT v.approuve, v.commentaire, v.date_validation, u.prenom, u.nom
       FROM validation v
       INNER JOIN utilisateur u ON v.manager_id = u.id
      WHERE v.frais_id = :id'
);
$stmtV->execute(['id' => $fraisId]);
$decision = $stmtV->fetch();

// Erreur éventuelle de la dernière tentative de refus (saisie conservée)
$flash = $_SESSION['detail_flash'] ?? null;
unset($_SESSION['detail_flash']);
$commentaireSaisi = $flash['commentaire'] ?? '';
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
                <p>Frais de <?= e($frais['prenom'] . ' ' . $frais['nom']) ?> · <?= e((string) $frais['destination']) ?></p>
            </div>
            <div class="topbar-actions">
                <a href="frais_equipe.php" class="btn btn-secondary">Retour à la liste</a>
            </div>
        </header>

        <div class="container">
            <?php if ($flash !== null && !empty($flash['message'])): ?>
                <div class="alert <?= ($flash['type'] ?? '') === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= e((string) $flash['message']) ?>
                </div>
            <?php endif; ?>

            <div class="card" style="margin-bottom: 20px;">
                <h2 class="card-title">Informations</h2>
                <div style="display: grid; grid-template-columns: 180px 1fr; gap: 10px 16px;">
                    <span style="color: var(--text-muted);">Employé</span>
                    <strong><?= e($frais['prenom'] . ' ' . $frais['nom']) ?></strong>

                    <span style="color: var(--text-muted);">Mission</span>
                    <span>
                        <?= e((string) $frais['destination']) ?>
                        (<?= e(formatDateFr((string) $frais['date_debut'])) ?> – <?= e(formatDateFr((string) $frais['date_fin'])) ?>)
                    </span>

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

            <div class="card" style="margin-bottom: 20px;">
                <h2 class="card-title">Justificatifs (<?= count($justificatifs) ?>)</h2>
                <?php if (empty($justificatifs)): ?>
                    <p class="empty-state">Aucun justificatif joint à ce frais.</p>
                <?php else: ?>
                    <ul style="margin-left: 18px;">
                        <?php foreach ($justificatifs as $j): ?>
                            <?php /* Le lien de téléchargement sera ajouté avec US-17 */ ?>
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

            <?php if ($frais['statut'] === 'EN_ATTENTE'): ?>
                            <div class="card">
                                <h2 class="card-title">Décision</h2>

                                <p style="color: var(--text-muted); margin-bottom: 16px;">
                                    Validation possible uniquement si le frais a au moins un justificatif.
                                </p>

                                <form action="traitement_validation.php" method="post" style="margin-bottom: 24px;">
                                    <?= csrf_champ() ?>
                                    <input type="hidden" name="frais_id" value="<?= (int) $frais['id'] ?>">
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary"
                                                onclick="return confirm('Valider ce frais et autoriser son remboursement ?');">
                                            Valider ce frais
                                        </button>
                                    </div>
                                </form>

                                <form action="traitement_refus.php" method="post">
                                    <?= csrf_champ() ?>
                                    <input type="hidden" name="frais_id" value="<?= (int) $frais['id'] ?>">
                                    <div class="form-group">
                                        <label for="commentaire">Motif du refus * (visible par l'employé)</label>
                                        <textarea id="commentaire" name="commentaire" class="form-control" rows="4"
                                                  maxlength="500" required
                                                  placeholder="Ex. Facture illisible, merci de la joindre à nouveau."><?= e((string) $commentaireSaisi) ?></textarea>
                                    </div>
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-secondary" style="color: #b91c1c;"
                                                onclick="return confirm('Refuser ce frais ?');">Refuser ce frais</button>
                                    </div>
                                </form>
                            </div>
                        <?php else: ?>
                <div class="card">
                    <h2 class="card-title">Décision</h2>
                    <?php if ($decision): ?>
                        <p>
                            <strong><?= (int) $decision['approuve'] === 1 ? 'Validé' : 'Refusé' ?></strong>
                            le <?= e(formatDateFr((string) $decision['date_validation'])) ?>
                            par <?= e($decision['prenom'] . ' ' . $decision['nom']) ?>.
                        </p>
                        <?php if (!empty($decision['commentaire'])): ?>
                            <p style="margin-top: 8px;">Commentaire : <?= e((string) $decision['commentaire']) ?></p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="empty-state">Aucune décision enregistrée.</p>
                    <?php endif; ?>

<?php if ($frais['statut'] === 'VALIDE'): ?>
    <form action="traitement_remboursement.php" method="post"
          style="margin-top: 20px;">
        <?= csrf_champ() ?>

        <input type="hidden" name="frais_id"
               value="<?= (int) $frais['id'] ?>">

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"
                    onclick="return confirm('Confirmer que ce frais a bien été remboursé ?');">
                Marquer comme remboursé
            </button>
        </div>
    </form>
<?php endif; ?>

                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
