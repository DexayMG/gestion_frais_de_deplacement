<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];
$fraisId   = (int) ($_GET['id'] ?? 0);

// 1. Charger le frais : il doit m'appartenir (via sa mission)
$stmtFrais = $pdo->prepare(
    'SELECT f.id, f.montant, f.`date`, f.description, f.statut, f.mission_id, f.categorie_id
     FROM frais f
     INNER JOIN mission m ON f.mission_id = m.id
     WHERE f.id = :id AND m.employe_id = :employe_id'
);
$stmtFrais->execute(['id' => $fraisId, 'employe_id' => $employeId]);
$frais = $stmtFrais->fetch();

if (!$frais) {
    refuser('Frais introuvable.');
}

$modifiable = $frais['statut'] === 'EN_ATTENTE';

// 2. Listes déroulantes
$stmtMissions = $pdo->prepare(
    'SELECT id, destination, date_debut, date_fin
     FROM mission WHERE employe_id = :employe_id ORDER BY date_debut DESC'
);
$stmtMissions->execute(['employe_id' => $employeId]);
$missions = $stmtMissions->fetchAll();

$categories = $pdo->query('SELECT id, libelle FROM categorie_frais ORDER BY libelle')->fetchAll();

// 3. Saisie : pré-remplie avec les valeurs actuelles
$erreurs = [];
$saisie = [
    'mission_id'   => (string) $frais['mission_id'],
    'categorie_id' => (string) $frais['categorie_id'],
    'montant'      => (string) $frais['montant'],
    'date'         => (string) $frais['date'],
    'description'  => (string) ($frais['description'] ?? ''),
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();

    // Contrôle serveur : même si quelqu'un envoie le formulaire à la main
    if (!$modifiable) {
        refuser('Ce frais a déjà été traité : il ne peut plus être modifié.');
    }

    foreach ($saisie as $champ => $valeur) {
        $saisie[$champ] = trim((string) ($_POST[$champ] ?? ''));
    }

    // Mêmes validations que la déclaration (US-11)
    $mesMissionIds = array_map('intval', array_column($missions, 'id'));
    if (!in_array((int) $saisie['mission_id'], $mesMissionIds, true)) {
        $erreurs[] = 'Veuillez choisir une de vos missions.';
    }

    $categorieIds = array_map('intval', array_column($categories, 'id'));
    if (!in_array((int) $saisie['categorie_id'], $categorieIds, true)) {
        $erreurs[] = 'Veuillez choisir une catégorie.';
    }

    $montantTexte = str_replace(',', '.', $saisie['montant']);
    if (!is_numeric($montantTexte) || (float) $montantTexte <= 0) {
        $erreurs[] = 'Le montant doit être un nombre supérieur à 0.';
    } elseif ((float) $montantTexte > 99999999.99) {
        $erreurs[] = 'Le montant est trop élevé.';
    }

    if (!estDateValide($saisie['date'])) {
        $erreurs[] = 'La date est invalide.';
    }

    if (mb_strlen($saisie['description']) > 255) {
        $erreurs[] = 'La description ne doit pas dépasser 255 caractères.';
    }

    if (empty($erreurs)) {
        try {
            // "AND statut = 'EN_ATTENTE'" : double sécurité, au cas où le manager
            // aurait validé le frais pendant que l'employé le modifiait
            $stmt = $pdo->prepare(
                "UPDATE frais
                 SET montant = :montant, `date` = :date, description = :description,
                     mission_id = :mission_id, categorie_id = :categorie_id
                 WHERE id = :id AND statut = 'EN_ATTENTE'"
            );
            $stmt->execute([
                'montant'      => number_format((float) $montantTexte, 2, '.', ''),
                'date'         => $saisie['date'],
                'description'  => $saisie['description'] === '' ? null : $saisie['description'],
                'mission_id'   => (int) $saisie['mission_id'],
                'categorie_id' => (int) $saisie['categorie_id'],
                'id'           => $fraisId,
            ]);

            if ($stmt->rowCount() === 0) {
                $erreurs[] = 'Ce frais ne peut plus être modifié.';
            } else {
                header('Location: modifier_frais.php?id=' . $fraisId . '&modifie=1');
                exit;
            }
        } catch (PDOException $e) {
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement.";
        }
    }
}

$succes = isset($_GET['modifie']) && $modifiable;
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier un frais — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Modifier un frais</h1>
                <p>Seuls les frais en attente de validation peuvent être modifiés.</p>
            </div>
        </header>

        <div class="container">
            <div style="max-width: 640px;">

                <?php if ($succes): ?>
                    <div class="alert alert-success">Frais modifié avec succès.</div>
                <?php endif; ?>

                <?php if (!empty($erreurs)): ?>
                    <div class="alert alert-error">
                        <ul style="margin-left: 18px;">
                            <?php foreach ($erreurs as $erreur): ?>
                                <li><?= e($erreur) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if (!$modifiable): ?>
                    <div class="alert alert-error">
                        Ce frais a déjà été traité (statut : <?= e($frais['statut']) ?>) : il ne peut plus être modifié.
                    </div>
                <?php else: ?>
                    <div class="card">
                        <form method="post" action="">
                            <?= csrf_champ() ?>

                            <div class="form-group">
                                <label for="mission_id">Mission</label>
                                <select id="mission_id" name="mission_id" class="form-control" required>
                                    <?php foreach ($missions as $m): ?>
                                        <option value="<?= (int) $m['id'] ?>"
                                            <?= (string) $m['id'] === $saisie['mission_id'] ? 'selected' : '' ?>>
                                            <?= e($m['destination'] . ' (' . formatDateFr($m['date_debut']) . ' – ' . formatDateFr($m['date_fin']) . ')') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="categorie_id">Catégorie</label>
                                    <select id="categorie_id" name="categorie_id" class="form-control" required>
                                        <?php foreach ($categories as $c): ?>
                                            <option value="<?= (int) $c['id'] ?>"
                                                <?= (string) $c['id'] === $saisie['categorie_id'] ? 'selected' : '' ?>>
                                                <?= e($c['libelle']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="montant">Montant (DH)</label>
                                    <input type="number" id="montant" name="montant" class="form-control"
                                           step="0.01" min="0.01" required
                                           value="<?= e($saisie['montant']) ?>">
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="date">Date de la dépense</label>
                                <input type="date" id="date" name="date" class="form-control" required
                                       value="<?= e($saisie['date']) ?>">
                            </div>

                            <div class="form-group">
                                <label for="description">Description (facultatif)</label>
                                <textarea id="description" name="description" class="form-control"
                                          rows="3" maxlength="255"><?= e($saisie['description']) ?></textarea>
                            </div>

                            <div class="form-actions">
                                <a href="dashboard.php" class="btn btn-secondary">Retour</a>
                                <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>