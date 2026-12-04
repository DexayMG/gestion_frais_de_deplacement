
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

$missionId = filter_input(
    INPUT_POST,
    'mission_id',
    FILTER_VALIDATE_INT
);

if (!$missionId || $missionId <= 0) {
    http_response_code(400);
    exit('Identifiant de mission invalide.');
}

try {
    $stmt = $pdo->prepare(
        "DELETE FROM mission WHERE id = ?"
    );

    $stmt->execute([$missionId]);

    if ($stmt->rowCount() > 0) {
        $_SESSION['message'] = 'Mission supprimée avec succès.';
    } else {
        $_SESSION['message'] = 'Mission introuvable.';
    }

} catch (PDOException $e) {
    $_SESSION['message'] =
        'Suppression impossible : vérifiez les frais associés.';
}

header('Location: index.php');
exit;

