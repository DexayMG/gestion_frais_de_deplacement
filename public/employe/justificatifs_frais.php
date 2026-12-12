<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_employe.php';
require_once __DIR__ . '/../../app/config/db.php';

const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5 Mo
const ALLOWED_MIMES = [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
];

$employeId = (int) ($_SESSION['user']['id'] ?? 0);
$fraisId   = filter_input(INPUT_GET, 'frais_id', FILTER_VALIDATE_INT)
          ?: filter_input(INPUT_POST, 'frais_id', FILTER_VALIDATE_INT);

if (!$fraisId) {
    header('Location: mes_frais.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// Charger le frais et vérifier qu'il appartient bien à l'employé connecté
$stmtFrais = $pdo->prepare(
    "SELECT
        f.id,
        f.date,
        f.montant,
        f.description,
        f.statut,
        c.libelle AS categorie,
        m.destination AS mission_destination,
        m.date_debut,
        m.date_fin
     FROM frais f
     JOIN mission m ON f.mission_id = m.id
     JOIN categorie_frais c ON f.categorie_id = c.id
     WHERE f.id = :frais_id
       AND m.employe_id = :employe_id
     LIMIT 1"
);
$stmtFrais->execute([
    'frais_id'   => $fraisId,
    'employe_id' => $employeId,
]);
$frais = $stmtFrais->fetch();

if (!$frais) {
    http_response_code(404);
    exit('Frais introuvable ou accès non autorisé.');
}

$estModifiable = ($frais['statut'] === 'EN_ATTENTE');
$errors = [];
$success = '';

$storageDir = __DIR__ . '/../../storage/justificatifs';
if (!is_dir($storageDir)) {
    mkdir($storageDir, 0775, true);
}

// Traitement des actions POST (Upload ou Suppression)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPost = (string) ($_POST['csrf'] ?? '');
    $action   = (string) ($_POST['action'] ?? 'upload');

    if (!hash_equals($_SESSION['csrf'], $csrfPost)) {
        $errors[] = 'Session expirée. Veuillez recharger la page et réessayer.';
    } elseif (!$estModifiable) {
        $errors[] = 'Impossible de modifier les justificatifs : ce frais a déjà été traité (' . $frais['statut'] . ').';
    } elseif ($action === 'delete') {
        $justifId = filter_input(INPUT_POST, 'justificatif_id', FILTER_VALIDATE_INT);
        if ($justifId) {
            $stmtDelSel = $pdo->prepare(
                'SELECT id, chemin FROM justificatif WHERE id = :id AND frais_id = :frais_id LIMIT 1'
            );
            $stmtDelSel->execute(['id' => $justifId, 'frais_id' => $fraisId]);
            $justif = $stmtDelSel->fetch();

            if ($justif) {
                $fullPath = __DIR__ . '/../../' . ltrim((string) $justif['chemin'], '/');
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
                $pdo->prepare('DELETE FROM justificatif WHERE id = :id')->execute(['id' => $justifId]);
                $success = 'Justificatif supprimé avec succès.';
            }
        }
    } elseif ($action === 'upload') {
        if (empty($_FILES['justificatifs']) || !is_array($_FILES['justificatifs']['name'])) {
            $errors[] = 'Veuillez sélectionner au moins un fichier (PDF, JPG ou PNG).';
        } else {
            $files = $_FILES['justificatifs'];
            $count = count($files['name']);
            $uploadedCount = 0;

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $stmtInsert = $pdo->prepare(
                'INSERT INTO justificatif (nom_fichier, chemin, frais_id) VALUES (:nom_fichier, :chemin, :frais_id)'
            );

            for ($i = 0; $i < $count; $i++) {
                $errCode = (int) $files['error'][$i];
                if ($errCode === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                $origName = basename((string) $files['name'][$i]);

                if ($errCode !== UPLOAD_ERR_OK) {
                    $errors[] = "Erreur lors de l'envoi du fichier « {$origName} » (code {$errCode}).";
                    continue;
                }

                $tmpPath = (string) $files['tmp_name'][$i];
                $size    = (int) $files['size'][$i];

                if ($size <= 0 || $size > MAX_FILE_SIZE) {
                    $errors[] = "Le fichier « {$origName} » dépasse la taille maximale autorisée de 5 Mo.";
                    continue;
                }

                $mimeType = (string) $finfo->file($tmpPath);
                if (!isset(ALLOWED_MIMES[$mimeType])) {
                    $errors[] = "Format invalide pour « {$origName} ». Seuls les fichiers PDF, JPG et PNG sont acceptés.";
                    continue;
                }

                $ext           = ALLOWED_MIMES[$mimeType];
                $generatedName = date('Ymd_His') . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
                $relativePath  = 'storage/justificatifs/' . $generatedName;
                $destination   = $storageDir . '/' . $generatedName;

                if (!move_uploaded_file($tmpPath, $destination)) {
                    $errors[] = "Impossible d'enregistrer le fichier « {$origName} » sur le serveur.";
                    continue;
                }

                $stmtInsert->execute([
                    'nom_fichier' => mb_substr($origName, 0, 255),
                    'chemin'      => $relativePath,
                    'frais_id'    => $fraisId,
                ]);
                $uploadedCount++;
            }

            if ($uploadedCount === 0 && empty($errors)) {
                $errors[] = 'Aucun fichier valide sélectionné.';
            } elseif ($uploadedCount > 0) {
                $success = $uploadedCount === 1
                    ? '1 justificatif ajouté avec succès.'
                    : "{$uploadedCount} justificatifs ajoutés avec succès.";
            }
        }
    }
}

// Charger la liste à jour des justificatifs liés à ce frais
$stmtList = $pdo->prepare(
    'SELECT id, nom_fichier, chemin, date_upload FROM justificatif WHERE frais_id = :frais_id ORDER BY date_upload DESC, id DESC'
);
$stmtList->execute(['frais_id' => $fraisId]);
$justificatifs = $stmtList->fetchAll();

function formatSize(string $relativePath): string
{
    $fullPath = __DIR__ . '/../../' . ltrim($relativePath, '/');
    if (!is_file($fullPath)) {
        return '—';
    }
    $bytes = filesize($fullPath);
    if ($bytes === false) {
        return '—';
    }
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', ' ') . ' Mo';
    }
    return max(1, (int) round($bytes / 1024)) . ' Ko';
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Justificatifs du frais #<?= (int) $frais['id'] ?> — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
    <style>
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1.2fr;
            gap: 24px;
            align-items: start;
        }
        @media (max-width: 960px) {
            .grid-2 { grid-template-columns: 1fr; }
        }
        .card-box {
            background: #fff;
            border: 1px solid var(--border-color, #e2e8f0);
            border-radius: 12px;
            padding: 22px 24px;
            margin-bottom: 20px;
        }
        .card-title {
            font-size: 16px;
            font-weight: 700;
            margin: 0 0 16px 0;
            color: var(--text-dark, #0f172a);
        }
        .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-bottom: 16px;
        }
        .meta-label {
            font-size: 12px;
            color: var(--text-muted, #64748b);
            margin-bottom: 3px;
        }
        .meta-val {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-dark, #0f172a);
        }
        .upload-zone {
            border: 2px dashed #cbd5e1;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            background: #f8fafc;
            margin-bottom: 16px;
        }
        .justif-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 14px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            margin-bottom: 10px;
            background: #fff;
        }
        .justif-info {
            min-width: 0;
            flex: 1;
        }
        .justif-name {
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .justif-sub {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }
        .justif-actions {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .alert-box {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 14px;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .alert-success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        .alert-warn {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Frais #<?= (int) $frais['id'] ?> · <?= htmlspecialchars((string) $frais['categorie'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p>Gestion des pièces justificatives (PDF, JPG, PNG — 5 Mo max par fichier).</p>
            </div>
            <a href="mes_frais.php" class="btn btn-secondary">← Retour à mes frais</a>
        </header>

        <div class="container">
            <?php if (!empty($errors)): ?>
                <div class="alert-box alert-error" role="alert">
                    <ul style="margin: 0; padding-left: 18px;">
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert-box alert-success" role="status">
                    <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <div class="grid-2">
                <!-- Colonne gauche : Détails du frais -->
                <div class="card-box">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                        <h2 class="card-title" style="margin: 0;">Détails de la dépense</h2>
                        <span style="font-size: 20px; font-weight: 700; color: #0f172a;">
                            <?= number_format((float) $frais['montant'], 2, ',', ' ') ?> DH
                        </span>
                    </div>

                    <div class="meta-grid">
                        <div>
                            <div class="meta-label">Mission</div>
                            <div class="meta-val"><?= htmlspecialchars((string) $frais['mission_destination'], ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <div>
                            <div class="meta-label">Date de la dépense</div>
                            <div class="meta-val"><?= date('d/m/Y', strtotime((string) $frais['date'])) ?></div>
                        </div>
                        <div>
                            <div class="meta-label">Catégorie</div>
                            <div class="meta-val"><?= htmlspecialchars((string) $frais['categorie'], ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <div>
                            <div class="meta-label">Statut</div>
                            <div class="meta-val"><?= htmlspecialchars((string) $frais['statut'], ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                    <div>
                        <div class="meta-label">Description</div>
                        <p style="margin: 4px 0 0 0; font-size: 14px; color: #334155;">
                            <?= htmlspecialchars((string) ($frais['description'] ?: 'Aucune description.'), ENT_QUOTES, 'UTF-8') ?>
                        </p>
                    </div>
                </div>

                <!-- Colonne droite : Upload + Liste des justificatifs -->
                <div class="card-box">
                    <h2 class="card-title">Justificatifs (<?= count($justificatifs) ?>)</h2>

                    <?php if ($estModifiable): ?>
                        <form method="post" action="justificatifs_frais.php?frais_id=<?= (int) $frais['id'] ?>" enctype="multipart/form-data" style="margin-bottom: 20px;">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="upload">
                            <input type="hidden" name="frais_id" value="<?= (int) $frais['id'] ?>">

                            <div class="upload-zone">
                                <label for="justificatifs" style="display: block; font-weight: 600; margin-bottom: 8px; cursor: pointer;">
                                    Sélectionner une ou plusieurs factures (PDF, JPG, PNG)
                                </label>
                                <input type="file" id="justificatifs" name="justificatifs[]" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple required>
                                <div style="font-size: 12px; color: #64748b; margin-top: 8px;">
                                    Taille maximale : 5 Mo par fichier. Plusieurs fichiers autorisés.
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary" style="width: 100%;">Joindre les justificatifs</button>
                        </form>
                    <?php else: ?>
                        <div class="alert-box alert-warn">
                            Ce frais n'est plus modifiable (statut : <strong><?= htmlspecialchars((string) $frais['statut'], ENT_QUOTES, 'UTF-8') ?></strong>). L'ajout ou la suppression de justificatifs est verrouillé.
                        </div>
                    <?php endif; ?>

                    <?php if (empty($justificatifs)): ?>
                        <p style="text-align: center; color: #64748b; font-size: 14px; padding: 16px 0;">
                            Aucun justificatif joint à ce frais pour le moment.
                        </p>
                    <?php else: ?>
                        <?php foreach ($justificatifs as $j): ?>
                            <div class="justif-item">
                                <div class="justif-info">
                                    <div class="justif-name" title="<?= htmlspecialchars((string) $j['nom_fichier'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) $j['nom_fichier'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <div class="justif-sub">
                                        <?= formatSize((string) $j['chemin']) ?> · Ajouté le <?= date('d/m/Y à H:i', strtotime((string) $j['date_upload'])) ?>
                                    </div>
                                </div>
                                <div class="justif-actions">
                                    <a href="../telecharger_justificatif.php?id=<?= (int) $j['id'] ?>" target="_blank" class="btn btn-secondary" style="padding: 6px 10px; font-size: 13px;">
                                        Ouvrir
                                    </a>
                                    <?php if ($estModifiable): ?>
                                        <form method="post" action="justificatifs_frais.php?frais_id=<?= (int) $frais['id'] ?>" onsubmit="return confirm('Supprimer ce justificatif ?');" style="margin: 0;">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="frais_id" value="<?= (int) $frais['id'] ?>">
                                            <input type="hidden" name="justificatif_id" value="<?= (int) $j['id'] ?>">
                                            <button type="submit" class="btn btn-secondary" style="padding: 6px 10px; font-size: 13px; color: #b91c1c;">
                                                Supprimer
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
