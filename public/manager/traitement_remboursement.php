<?php

declare(strict_types=1);

// US-22 : marquer un frais validé comme remboursé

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

try {
    $pdo->beginTransaction();

    // Vérifier que le frais appartient à l'équipe du manager
    // et verrouiller la ligne pendant le traitement.
    $stmt = $pdo->prepare(
        'SELECT f.statut
           FROM frais f
           INNER JOIN mission m ON f.mission_id = m.id
           INNER JOIN utilisateur e ON m.employe_id = e.id
          WHERE f.id = :id AND e.manager_id = :manager_id
          FOR UPDATE'
    );

    $stmt->execute([
        'id' => $fraisId,
        'manager_id' => $managerId
    ]);

    $frais = $stmt->fetch();

    if (!$frais) {
        $pdo->rollBack();
        refuser('Ce frais n\'existe pas ou n\'appartient pas à votre équipe.');
    }

    // Seuls les frais validés peuvent devenir remboursés.
    if ($frais['statut'] !== 'VALIDE') {
        $pdo->rollBack();

        $_SESSION['detail_flash'] = [
            'type' => 'error',
            'message' => 'Seul un frais validé peut être marqué comme remboursé.'
        ];

        header('Location: detail_frais.php?id=' . $fraisId);
        exit;
    }

    // Mise à jour du statut.
    $stmt = $pdo->prepare(
        "UPDATE frais
            SET statut = 'REMBOURSE'
          WHERE id = :id AND statut = 'VALIDE'"
    );

    $stmt->execute(['id' => $fraisId]);

    $pdo->commit();

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['detail_flash'] = [
        'type' => 'error',
        'message' => 'Le remboursement n\'a pas pu être enregistré. Réessayez.'
    ];

    header('Location: detail_frais.php?id=' . $fraisId);
    exit;
}

// Confirmation
$_SESSION['equipe_flash'] = [
    'type' => 'success',
    'message' => 'Le frais a été marqué comme remboursé avec succès.'
];

header('Location: frais_equipe.php');
exit;
