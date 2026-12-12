<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../core/securite.php';

$employeId = (int) $currentUser['id'];

// Mes missions (pour la liste déroulante)
$stmtMissions = $pdo->prepare(
    'SELECT id, destination, date_debut, date_fin
     FROM mission
     WHERE employe_id = :employe_id
     ORDER BY date_debut DESC'
);
$stmtMissions->execute(['employe_id' => $employeId]);
$missions = $stmtMissions->fetchAll();

// Les catégories de frais
$categories = $pdo->query('SELECT id, libelle FROM categorie_frais ORDER BY libelle')->fetchAll();

$erreurs = [];
$saisie = [
    'mission_id'   => '',
    'categorie_id' => '',
    'montant'      => '',
    'date'         => '',
    'description'  => '',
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

    foreach ($saisie as $champ => $valeur) {
        $saisie[$champ] = trim((string) ($_POST[$champ] ?? ''));
    }

    // Mission : doit être UNE DE MES missions
    $mesMissionIds = array_map('intval', array_column($missions, 'id'));
    if (!in_array((int) $saisie['mission_id'], $mesMissionIds, true)) {
        $erreurs[] = 'Veuillez choisir une de vos missions.';
    }

    // Catégorie : doit exister
    $categorieIds = array_map('intval', array_column($categories, 'id'));
    if (!in_array((int) $saisie['categorie_id'], $categorieIds, true)) {
        $erreurs[] = 'Veuillez choisir une catégorie.';
    }

    // Montant : nombre > 0 (on accepte la virgule)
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

    // Validation des éventuels justificatifs envoyés à la création
    $fichiersValides = [];
    $allowedMimes = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
    ];
    $maxSize = 5 * 1024 * 1024; // 5 Mo

    if (!empty($_FILES['justificatifs']) && is_array($_FILES['justificatifs']['name'])) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $nbFichiers = count($_FILES['justificatifs']['name']);

        for ($i = 0; $i < $nbFichiers; $i++) {
            $err = (int) $_FILES['justificatifs']['error'][$i];
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $origName = basename((string) $_FILES['justificatifs']['name'][$i]);
            if ($err !== UPLOAD_ERR_OK) {
                $erreurs[] = "Erreur lors de l'envoi du fichier « {$origName} ».";
                continue;
            }
            $size = (int) $_FILES['justificatifs']['size'][$i];
            $tmp  = (string) $_FILES['justificatifs']['tmp_name'][$i];
            if ($size <= 0 || $size > $maxSize) {
                $erreurs[] = "Le fichier « {$origName} » dépasse la taille maximale de 5 Mo.";
                continue;
            }
            $mime = (string) $finfo->file($tmp);
            if (!isset($allowedMimes[$mime])) {
                $erreurs[] = "Format invalide pour « {$origName} » (PDF, JPG ou PNG uniquement).";
                continue;
            }
            $fichiersValides[] = [
                'orig_name' => $origName,
                'tmp_name'  => $tmp,
                'ext'       => $allowedMimes[$mime],
            ];
        }
    }

    if (empty($erreurs)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO frais (montant, `date`, description, statut, mission_id, categorie_id)
                 VALUES (:montant, :date, :description, 'EN_ATTENTE', :mission_id, :categorie_id)"
            );
            $stmt->execute([
                'montant'      => number_format((float) $montantTexte, 2, '.', ''),
                'date'         => $saisie['date'],
                'description'  => $saisie['description'] === '' ? null : $saisie['description'],
                'mission_id'   => (int) $saisie['mission_id'],
                'categorie_id' => (int) $saisie['categorie_id'],
            ]);
            $nouveauFraisId = (int) $pdo->lastInsertId();

            if (!empty($fichiersValides)) {
                $storageDir = __DIR__ . '/../../storage/justificatifs';
                if (!is_dir($storageDir)) {
                    mkdir($storageDir, 0775, true);
                }
                $stmtJustif = $pdo->prepare(
                    'INSERT INTO justificatif (nom_fichier, chemin, frais_id)
                     VALUES (:nom_fichier, :chemin, :frais_id)'
                );

                foreach ($fichiersValides as $fv) {
                    $genName = date('Ymd_His') . '_' . bin2hex(random_bytes(12)) . '.' . $fv['ext'];
                    $relPath = 'storage/justificatifs/' . $genName;
                    if (!move_uploaded_file($fv['tmp_name'], $storageDir . '/' . $genName)) {
                        throw new RuntimeException('Échec de sauvegarde du fichier.');
                    }
                    $stmtJustif->execute([
                        'nom_fichier' => mb_substr($fv['orig_name'], 0, 255),
                        'chemin'      => $relPath,
                        'frais_id'    => $nouveauFraisId,
                    ]);
                }
            }

            $pdo->commit();
            header('Location: declarer_frais.php?declare=1');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement.";
        }
    }
}

$succes = isset($_GET['declare']);
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Déclarer un frais — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Déclarer un frais</h1>
                <p>Le frais sera envoyé à votre manager pour validation.</p>
            </div>
        </header>

        <div class="container">
            <div style="max-width: 640px;">

                <?php if ($succes): ?>
                    <div class="alert alert-success">Frais déclaré, en attente de validation.</div>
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

                <?php if (empty($missions)): ?>
                    <div class="alert alert-error">
                        Vous n'avez aucune mission. <a href="creer_mission.php">Créez d'abord une mission</a>.
                    </div>
                <?php else: ?>
                    <div class="card">
                        <form method="post" action="" enctype="multipart/form-data">
                            <?= csrf_champ() ?>

                            <div class="form-group">
                                <label for="mission_id">Mission</label>
                                <select id="mission_id" name="mission_id" class="form-control" required>
                                    <option value="">— Choisir une mission —</option>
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
                                        <option value="">— Choisir —</option>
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

                            <div class="form-group">
                                <label for="justificatifs">Justificatifs (facultatif — PDF, JPG, PNG, 5 Mo max)</label>
                                <input type="file" id="justificatifs" name="justificatifs[]" class="form-control"
                                       accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
                            </div>

                            <div class="form-actions">
                                <a href="dashboard.php" class="btn btn-secondary">Annuler</a>
                                <button type="submit" class="btn btn-primary">Déclarer le frais</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
