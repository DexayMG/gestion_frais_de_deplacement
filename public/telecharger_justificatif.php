<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/includes/auth.php';

$user = require_auth(null, 'index.php');

$userId = (int) $user['id'];
$role = (string) $user['role'];

if (!in_array($role, ['EMPLOYE', 'MANAGER'], true)) {
    http_response_code(403);
    exit('Accès refusé.');
}

$justificatifId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$justificatifId || $justificatifId <= 0) {
    http_response_code(400);
    exit('Identifiant invalide.');
}

// Vérification des droits directement en base de données.
$sql = '
    SELECT j.id, j.nom_fichier, j.chemin
    FROM justificatif j
    INNER JOIN frais f ON j.frais_id = f.id
    INNER JOIN mission m ON f.mission_id = m.id
    INNER JOIN utilisateur e ON m.employe_id = e.id
    WHERE j.id = :justificatif_id
      AND (
          (:role_employe = "EMPLOYE" AND m.employe_id = :employe_id)
          OR
          (:role_manager = "MANAGER" AND e.manager_id = :manager_id)
      )
    LIMIT 1
';

$stmt = $pdo->prepare($sql);
$stmt->execute([
    'justificatif_id' => $justificatifId,
    'role_employe' => $role,
    'employe_id' => $userId,
    'role_manager' => $role,
    'manager_id' => $userId,
]);

$justificatif = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$justificatif) {
    http_response_code(404);
    exit('Justificatif introuvable ou accès refusé.');
}

// Racine du projet et dossier de stockage (hors du dossier public).
$projectRoot = realpath(__DIR__ . '/..');
$storageRoot = realpath(__DIR__ . '/../storage/justificatifs');

if ($projectRoot === false || $storageRoot === false) {
    http_response_code(404);
    exit('Stockage indisponible.');
}

$cheminEnregistre = (string) $justificatif['chemin'];

// Ne jamais accepter un chemin absolu ou une remontée de dossier.
if (
    $cheminEnregistre === '' ||
    str_contains($cheminEnregistre, '..') ||
    str_contains($cheminEnregistre, '\\') ||
    str_starts_with($cheminEnregistre, '/')
) {
    http_response_code(404);
    exit('Fichier introuvable.');
}

// CORRECTION : le chemin enregistré en base est relatif à la RACINE DU PROJET
// (ex. "storage/justificatifs/20261212_xxx.pdf"). Avant, il était ajouté au
// dossier de stockage, ce qui doublait le préfixe : storage/justificatifs/storage/justificatifs/...
// Si la valeur en base ne contient que le nom du fichier, on ajoute le préfixe.
$prefixe = 'storage/justificatifs/';

if (!str_starts_with($cheminEnregistre, $prefixe)) {
    $cheminEnregistre = $prefixe . $cheminEnregistre;
}

$fichier = realpath($projectRoot . DIRECTORY_SEPARATOR . $cheminEnregistre);

// Le fichier doit exister ET rester à l'intérieur du dossier de stockage.
if (
    $fichier === false ||
    !str_starts_with($fichier, $storageRoot . DIRECTORY_SEPARATOR) ||
    !is_file($fichier) ||
    !is_readable($fichier)
) {
    http_response_code(404);
    exit('Fichier introuvable.');
}

// Conserver le nom original, sans caractères de contrôle.
$nomOriginal = basename(
    str_replace('\\', '/', (string) $justificatif['nom_fichier'])
);

$nomOriginal = preg_replace('/[\x00-\x1F\x7F]/', '', $nomOriginal);
$nomOriginal = $nomOriginal ?: 'justificatif';

$nomAscii = preg_replace('/[^\x20-\x7E]/', '_', $nomOriginal);
$nomAscii = str_replace(['"', '\\'], '_', $nomAscii);

// Évite qu'un affichage parasite (avertissement, espace) ne s'ajoute au fichier téléchargé.
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header(
    'Content-Disposition: attachment; filename="' .
    $nomAscii .
    '"; filename*=UTF-8\'\'' .
    rawurlencode($nomOriginal)
);
header('Content-Length: ' . filesize($fichier));
header('Cache-Control: private, no-store');

readfile($fichier);
exit;
