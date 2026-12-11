<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];

$erreurs = [];
$saisie = [
    'destination' => '',
    'date_debut'  => '',
    'date_fin'    => '',
    'objectif'    => '',
];

function estDateValide(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 0. Vérifier le jeton CSRF (bloque avec une erreur 403 s'il est absent ou faux)
    csrf_verifier();

    // 1. Récupérer la saisie
    foreach ($saisie as $champ => $valeur) {
        $saisie[$champ] = trim((string) ($_POST[$champ] ?? ''));
    }

    // 2. Vérifier les données
    if ($saisie['destination'] === '') {
        $erreurs[] = 'La destination est obligatoire.';
    } elseif (mb_strlen($saisie['destination']) > 150) {
        $erreurs[] = 'La destination ne doit pas dépasser 150 caractères.';
    }

    $debutOk = estDateValide($saisie['date_debut']);
    $finOk   = estDateValide($saisie['date_fin']);
    if (!$debutOk) {
        $erreurs[] = 'La date de début est invalide.';
    }
    if (!$finOk) {
        $erreurs[] = 'La date de fin est invalide.';
    }
    if ($debutOk && $finOk && $saisie['date_fin'] < $saisie['date_debut']) {
        $erreurs[] = 'La date de fin doit être égale ou postérieure à la date de début.';
    }

    if ($saisie['objectif'] === '') {
        $erreurs[] = "L'objectif est obligatoire.";
    } elseif (mb_strlen($saisie['objectif']) > 255) {
        $erreurs[] = "L'objectif ne doit pas dépasser 255 caractères.";
    }

    // 3. Enregistrer si tout est correct
    if (empty($erreurs)) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO mission (destination, date_debut, date_fin, objectif, employe_id)
                 VALUES (:destination, :date_debut, :date_fin, :objectif, :employe_id)'
            );
            $stmt->execute([
                'destination' => $saisie['destination'],
                'date_debut'  => $saisie['date_debut'],
                'date_fin'    => $saisie['date_fin'],
                'objectif'    => $saisie['objectif'],
                'employe_id'  => $employeId,
            ]);
            header('Location: creer_mission.php?creee=1');
            exit;
        } catch (PDOException $e) {
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement.";
        }
    }
}

$succes = isset($_GET['creee']);
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouvelle mission — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Nouvelle mission</h1>
                <p>Renseignez les informations de votre déplacement.</p>
            </div>
        </header>

        <div class="container">
            <div style="max-width: 640px;">

                <?php if ($succes): ?>
                    <div class="alert alert-success">
                        Mission créée avec succès. Elle apparaît dans votre
                        <a href="dashboard.php">tableau de bord</a>.
                    </div>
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

                <div class="card">
                    <form method="post" action="">
                        <?= csrf_champ() ?>

                        <div class="form-group">
                            <label for="destination">Destination</label>
                            <input type="text" id="destination" name="destination"
                                   class="form-control" maxlength="150" required
                                   value="<?= e($saisie['destination']) ?>">
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="date_debut">Date de début</label>
                                <input type="date" id="date_debut" name="date_debut"
                                       class="form-control" required
                                       value="<?= e($saisie['date_debut']) ?>">
                            </div>
                            <div class="form-group">
                                <label for="date_fin">Date de fin</label>
                                <input type="date" id="date_fin" name="date_fin"
                                       class="form-control" required
                                       value="<?= e($saisie['date_fin']) ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="objectif">Objectif</label>
                            <textarea id="objectif" name="objectif" class="form-control"
                                      rows="4" maxlength="255" required><?= e($saisie['objectif']) ?></textarea>
                        </div>

                        <div class="form-actions">
                            <a href="dashboard.php" class="btn btn-secondary">Annuler</a>
                            <button type="submit" class="btn btn-primary">Créer la mission</button>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    </main>
</body>
</html>