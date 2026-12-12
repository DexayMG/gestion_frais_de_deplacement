<?php

declare(strict_types=1);

// US-21 : refuser un frais avec un commentaire obligatoire

require_once __DIR__ . '/../../app/includes/auth_manager.php';
require_once __DIR__ . '/../../app/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: frais_equipe.php');
    exit;
}

csrf_verifier();

$managerId = (int) $currentUser['id'];

$idBrut = (string) ($_POST['frais_id'] ?? '');
if (!ctype_digit($idBrut)) {
    refuser('Frais invalide.');
}
$fraisId = (int) $idBrut;

$commentaire = trim((string) ($_POST['commentaire'] ?? ''));

// Revient au détail avec un message d'erreur et la saisie conservée
function retour_detail(int $fraisId, string $message, string $commentaire): never
{
    $_SESSION['detail_flash'] = ['type' => 'error', 'message' => $message, 'commentaire' => $commentaire];
    header('Location: detail_frais.php?id=' . $fraisId);
    exit;
}

if ($commentaire === '') {
    retour_detail($fraisId, 'Commentaire obligatoire : expliquez votre refus à l\'employé.', '');
}
if (mb_strlen($commentaire) > 500) {
    retour_detail($fraisId, 'Le commentaire ne doit pas dépasser 500 caractères.', $commentaire);
}

try {
    $pdo->beginTransaction();

    // On verrouille le frais et on vérifie, dans la même requête, qu'il est dans MON équipe
    $stmt = $pdo->prepare(
        'SELECT f.statut
           FROM frais f
           INNER JOIN mission m ON f.mission_id = m.id
           INNER JOIN utilisateur e ON m.employe_id = e.id
          WHERE f.id = :id AND e.manager_id = :manager_id
            FOR UPDATE'
    );
    $stmt->execute(['id' => $fraisId, 'manager_id' => $managerId]);
    $frais = $stmt->fetch();

    if (!$frais) {
        $pdo->rollBack();
        refuser('Ce frais n\'existe pas ou n\'appartient pas à votre équipe.');
    }

    if ($frais['statut'] !== 'EN_ATTENTE') {
        $pdo->rollBack();
        retour_detail($fraisId, 'Ce frais a déjà été traité : il ne peut plus être refusé.', $commentaire);
    }

    // Décision enregistrée (approuve = 0) puis statut du frais mis à jour
    $pdo->prepare(
        'INSERT INTO validation (commentaire, approuve, frais_id, manager_id)
         VALUES (:commentaire, 0, :frais_id, :manager_id)'
    )->execute(['commentaire' => $commentaire, 'frais_id' => $fraisId, 'manager_id' => $managerId]);

    $pdo->prepare("UPDATE frais SET statut = 'REFUSE' WHERE id = :id")->execute(['id' => $fraisId]);

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    retour_detail($fraisId, 'Le refus n\'a pas pu être enregistré. Réessayez.', $commentaire);
}

$_SESSION['equipe_flash'] = ['type' => 'success', 'message' => 'Frais refusé. L\'employé verra votre commentaire.'];
header('Location: frais_equipe.php');
exit;
