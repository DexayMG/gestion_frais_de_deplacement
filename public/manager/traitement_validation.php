<?php

declare(strict_types=1);

// US-20 : valider un frais de son équipe (au moins un justificatif requis)

require_once __DIR__ . '/../../app/includes/auth_manager.php';
require_once __DIR__ . '/../../app/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: frais_equipe.php');
    exit;
}

csrf_verifier();

$managerId = (int) $currentUser['id'];

$idBrut = (string) ($_POST['frais_id'] ?? '');
if (!ctype_digit($idBrut) || (int) $idBrut <= 0) {
    refuser('Frais invalide.');
}
$fraisId = (int) $idBrut;

/**
 * Retour au détail avec un message d'erreur.
 */
function retour_detail(int $fraisId, string $message): never
{
    $_SESSION['detail_flash'] = ['type' => 'error', 'message' => $message];
    header('Location: detail_frais.php?id=' . $fraisId);
    exit;
}

try {
    $pdo->beginTransaction();

    // Verrouiller le frais et vérifier qu'il appartient à MON équipe.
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
        retour_detail($fraisId, 'Ce frais a déjà été traité : il ne peut plus être validé.');
    }

    // Un frais ne peut être validé que s'il a au moins un justificatif.
    $stmtJ = $pdo->prepare('SELECT COUNT(*) FROM justificatif WHERE frais_id = :id');
    $stmtJ->execute(['id' => $fraisId]);
    if ((int) $stmtJ->fetchColumn() === 0) {
        $pdo->rollBack();
        retour_detail($fraisId, 'Validation refusée : justificatif manquant. Ajoutez au moins un justificatif avant de valider.');
    }

    // Décision enregistrée (approuve = 1, date_validation = CURRENT_TIMESTAMP par défaut).
    $pdo->prepare(
        'INSERT INTO validation (commentaire, approuve, frais_id, manager_id)
         VALUES (NULL, 1, :frais_id, :manager_id)'
    )->execute(['frais_id' => $fraisId, 'manager_id' => $managerId]);

    // Le statut ne passe à VALIDE que s'il était toujours EN_ATTENTE.
    $stmtUpdate = $pdo->prepare(
        "UPDATE frais SET statut = 'VALIDE' WHERE id = :id AND statut = 'EN_ATTENTE'"
    );
    $stmtUpdate->execute(['id' => $fraisId]);

    if ($stmtUpdate->rowCount() === 0) {
        $pdo->rollBack();
        retour_detail($fraisId, 'Ce frais a déjà été traité : il ne peut plus être validé.');
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    retour_detail($fraisId, 'La validation n\'a pas pu être enregistrée. Réessayez.');
}

$_SESSION['equipe_flash'] = [
    'type' => 'success',
    'message' => 'Frais validé. Le statut est maintenant VALIDE.'
];
header('Location: frais_equipe.php');
exit;