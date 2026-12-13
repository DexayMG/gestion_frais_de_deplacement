<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];
$missionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$missionId || $missionId <= 0) {
    refuser('Mission introuvable.');
}

/**
 * Charge une mission uniquement si elle appartient à l'employé connecté.
 * Retourne null si elle n'existe pas ou si l'accès est interdit.
 */
function chargerMissionProprietaire(int $missionId, int $employeId): ?array
{
    global $pdo;

    $stmt = $pdo->prepare(
        'SELECT id, destination, date_debut, date_fin, objectif
         FROM mission
         WHERE id = :id AND employe_id = :employe_id'
    );
    $stmt->execute([
        'id'          => $missionId,
        'employe_id'  => $employeId,
    ]);
    $mission = $stmt->fetch();

    return $mission === false ? null : $mission;
}

function estDateValide(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

$erreurs = [];
$saisie = [
    'destination' => '',
    'date_debut'  => '',
    'date_fin'    => '',
    'objectif'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // 1. Chargement : droits revérifiés (l'employé doit être le propriétaire).
    $mission = chargerMissionProprietaire($missionId, $employeId);

    if ($mission === null) {
        refuser('Mission introuvable ou accès interdit.');
    }

    // 2. Saisie : pré-remplie avec les données actuelles de la mission.
    $saisie = [
        'destination' => (string) $mission['destination'],
        'date_debut'  => (string) $mission['date_debut'],
        'date_fin'    => (string) $mission['date_fin'],
        'objectif'    => (string) $mission['objectif'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 3. Jeton CSRF (bloque avec une erreur 403 s'il est absent ou faux)
    csrf_verifier();

    // 4. Droits revérifiés à l'enregistrement : la mission doit toujours
    //    exister et appartenir à l'employé connecté.
    $stmt = $pdo->prepare('SELECT employe_id FROM mission WHERE id = :id');
    $stmt->execute(['id' => $missionId]);
    $ownerId = $stmt->fetchColumn();

    if ($ownerId === false) {
        // La mission a été supprimée entre le chargement du formulaire et
        // l'enregistrement : on affiche l'erreur avec la saisie conservée.
        $erreurs[] = 'Cette mission a été supprimée. Votre saisie a été conservée.';
        $pouvoirModifier = false;
    } elseif ((int) $ownerId !== $employeId) {
        // Une mission d'un autre employé : on ne renvoie aucune de ses données.
        refuser('Mission introuvable ou accès interdit.');
    } else {
        $pouvoirModifier = true;
    }

    // 5. Récupérer la saisie (elle remplace les valeurs chargées, pour conserver
    //    ce que l'utilisateur a saisi en cas d'erreur de validation)
    foreach ($saisie as $champ => $valeur) {
        $saisie[$champ] = trim((string) ($_POST[$champ] ?? ''));
    }

    // 6. Validation, identique à celle de la création (US-07)
    if ($pouvoirModifier) {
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
    }

    // 7. Enregistrer si tout est correct
    if ($pouvoirModifier && empty($erreurs)) {
        try {
            $stmt = $pdo->prepare(
                'UPDATE mission
                 SET destination = :destination,
                     date_debut  = :date_debut,
                     date_fin    = :date_fin,
                     objectif    = :objectif
                 WHERE id = :id AND employe_id = :employe_id'
            );
            $stmt->execute([
                'destination' => $saisie['destination'],
                'date_debut'  => $saisie['date_debut'],
                'date_fin'    => $saisie['date_fin'],
                'objectif'    => $saisie['objectif'],
                'id'          => $missionId,
                'employe_id'  => $employeId,
            ]);

            if ($stmt->rowCount() === 0) {
                // Un UPDATE qui ne modifie rien renvoie 0 ligne modifiée : on
                // vérifie donc que la mission existe toujours avant de conclure.
                $verification = $pdo->prepare(
                    'SELECT id FROM mission WHERE id = :id AND employe_id = :employe_id'
                );
                $verification->execute([
                    'id'          => $missionId,
                    'employe_id'  => $employeId,
                ]);

                if ($verification->fetchColumn() === false) {
                    $erreurs[] = 'Cette mission a été supprimée ou n\'est plus modifiable.';
                } else {
                    header('Location: mes_missions.php?modifie=1');
                    exit;
                }
            } else {
                header('Location: mes_missions.php?modifie=1');
                exit;
            }
        } catch (PDOException $e) {
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement.";
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier une mission — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Modifier une mission</h1>
                <p>Corrigez les informations de votre déplacement.</p>
            </div>
        </header>

        <div class="container">
            <div style="max-width: 640px;">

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
                            <a href="mes_missions.php" class="btn btn-secondary">Annuler</a>
                            <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</body>
</html>