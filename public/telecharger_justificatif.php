<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/db.php';
start_session();

if (empty($_SESSION['user']['id'])) {
    http_response_code(403);
    exit('Accès refusé.');
}

$justifId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$justifId) {
    http_response_code(400);
    exit('Identifiant invalide.');
}

$userId = (int) $_SESSION['user']['id'];
$role   = (string) ($_SESSION['user']['role'] ?? '');

$stmt = $pdo->prepare(
    "SELECT
        j.nom_fichier,
        j.chemin,
        m.employe_id,
        u.manager_id
     FROM justificatif j
     INNER JOIN frais f ON j.frais_id = f.id
     INNER JOIN mission m ON f.mission_id = m.id
     INNER JOIN utilisateur u ON m.employe_id = u.id
     WHERE j.id = :id
     LIMIT 1"
);
$stmt->execute(['id' => $justifId]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    exit('Justificatif introuvable.');
}

$autorise = ($role === 'ADMIN')
    || ($role === 'EMPLOYE' && (int) $doc['employe_id'] === $userId)
    || ($role === 'MANAGER' && (int) $doc['manager_id'] === $userId);

if (!$autorise) {
    http_response_code(403);
    exit("Vous n'êtes pas autorisé à consulter ce justificatif.");
}

$fullPath = __DIR__ . '/../' . ltrim((string) $doc['chemin'], '/');
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Fichier introuvable sur le serveur.');
}

$finfo    = new finfo(FILEINFO_MIME_TYPE);
$mimeType = (string) $finfo->file($fullPath);
$safeName = str_replace(['"', "\r", "\n"], '', (string) $doc['nom_fichier']);

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($fullPath));
header('Content-Disposition: inline; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');

readfile($fullPath);
exit;
