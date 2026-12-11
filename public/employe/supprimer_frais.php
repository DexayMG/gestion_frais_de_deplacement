<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];

// Après une suppression réussie : on affiche seulement le message
if (isset($_GET['supprime'])) {
    $frais = null;
} else {
    $fraisId = (int) ($_GET['id'] ?? 0);

    // 1. Charger le frais : il doit m'appartenir
    $stmtFrais = $pdo->prepare(
        'SELECT f.id, f.montant, f.`date`, f.description, f.statut,
                m.destination, c.libelle AS categorie
         FROM frais f
         INNER JOIN mission m ON f.mission_id = m.id
         INNER JOIN categorie_frais c ON f.categorie_id = c.id
         WHERE f.id = :id AND m.employe_id = :employe_id'
    );
    $stmtFrais->execute(['id' => $fraisId, 'employe_id' => $employeId]);
    $frais = $stmtFrais->fetch();

    if (!$frais) {
        refuser('Frais introuvable.');
    }
}

$supprimable = $frais !== null && $frais['statut'] === 'EN_ATTENTE';
$erreur = '';

// 2. Suppression (uniquement après clic sur le bouton de confirmation)
if ($frais !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();

    if (!$supprimable) {
        refuser('Ce frais a déjà été traité : il ne peut plus être supprimé.');
    }

    try {
        // Chemins des fichiers justificatifs, à effacer du disque après
        $stmtJ = $pdo->prepare('SELECT chemin FROM justificatif WHERE frais_id = :id');
        $stmtJ->execute(['id' => (int) $frais['id']]);
        $chemins = $stmtJ->fetchAll(PDO::FETCH_COLUMN);

        // Les lignes "justificatif" partent avec le frais (ON DELETE CASCADE)
        $stmt = $pdo->prepare("DELETE FROM frais WHERE id = :id AND statut = 'EN_ATTENTE'");
        $stmt->execute(['id' => (int) $frais['id']]);

        if ($stmt->rowCount() === 0) {
            $erreur = 'Ce frais ne peut plus être supprimé.';
        } else {
            foreach ($chemins as $chemin) {
                if (is_string($chemin) && is_file($chemin)) {
                    unlink($chemin);
                }
            }
            header('Location: supprimer_frais.php?supprime=1');
            exit;
        }
    } catch (PDOException $e) {
        // Le trigger trg_frais_delete refuse aussi la suppression si le frais n'est pas EN_ATTENTE
        $erreur = 'Suppression impossible.';
    }
}

function formatDateFr(string $date): string
{
    $ts = strtotime($date);
    return $ts === false ? $date : date('d/m/Y', $ts);
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supprimer un frais — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Supprimer un frais</h1>
                <p>Seuls les frais en attente de validation peuvent être supprimés.</p>
            </div>
        </header>

        <div class="container">
            <div style="max-width: 640px;">

                <?php if ($frais === null): ?>
                    <div class="alert alert-success">Frais supprimé.</div>
                    <a href="dashboard.php" class="btn btn-secondary">Retour au tableau de bord</a>

                <?php elseif (!$supprimable): ?>
                    <div class="alert alert-error">
                        Ce frais a déjà été traité (statut : <?= e($frais['statut']) ?>) : il ne peut plus être supprimé.
                    </div>
                    <a href="dashboard.php" class="btn btn-secondary">Retour</a>

                <?php else: ?>
                    <?php if ($erreur !== ''): ?>
                        <div class="alert alert-error"><?= e($erreur) ?></div>
                    <?php endif; ?>

                    <div class="card">
                        <h2 class="card-title">Voulez-vous vraiment supprimer ce frais ?</h2>
                        <p style="margin-bottom: 6px;"><strong>Mission :</strong> <?= e($frais['destination']) ?></p>
                        <p style="margin-bottom: 6px;"><strong>Catégorie :</strong> <?= e($frais['categorie']) ?></p>
                        <p style="margin-bottom: 6px;"><strong>Montant :</strong> <?= e(number_format((float) $frais['montant'], 2, ',', ' ')) ?> DH</p>
                        <p style="margin-bottom: 6px;"><strong>Date :</strong> <?= e(formatDateFr((string) $frais['date'])) ?></p>
                        <p style="margin-bottom: 20px;">Ses justificatifs seront aussi supprimés. Cette action est définitive.</p>

                        <form method="post" action="">
                            <?= csrf_champ() ?>
                            <div class="form-actions">
                                <a href="dashboard.php" class="btn btn-secondary">Annuler</a>
                                <button type="submit" class="btn btn-primary" style="background-color: #b91c1c;">
                                    Supprimer définitivement
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>