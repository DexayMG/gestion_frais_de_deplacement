<?php

declare(strict_types=1);

// US-18 : traitement des actions sur les catégories (ajouter, renommer, supprimer)

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: categories.php');
    exit;
}

csrf_verifier();

// Enregistre le message et revient à la liste
function retour(string $type, string $message): never
{
    $_SESSION['categories_flash'] = ['type' => $type, 'message' => $message];
    header('Location: categories.php');
    exit;
}

// Nettoie le libellé : espaces en trop retirés, longueur contrôlée
function libelle_valide(): string
{
    $libelle = trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['libelle'] ?? '')));
    $longueur = mb_strlen($libelle);
    if ($longueur < 2 || $longueur > 100) {
        retour('error', 'Le nom de la catégorie doit contenir entre 2 et 100 caractères.');
    }
    return $libelle;
}

// Vérifie qu'un autre enregistrement n'a pas déjà ce nom (la base ignore majuscules et accents)
function libelle_deja_pris(PDO $pdo, string $libelle, int $exclureId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM categorie_frais WHERE libelle = :libelle AND id <> :id LIMIT 1');
    $stmt->execute(['libelle' => $libelle, 'id' => $exclureId]);
    return (bool) $stmt->fetch();
}

// Lit l'identifiant envoyé et vérifie que la catégorie existe
function categorie_existante(PDO $pdo): int
{
    $idBrut = (string) ($_POST['id'] ?? '');
    if (!ctype_digit($idBrut)) {
        retour('error', 'Catégorie invalide.');
    }
    $id = (int) $idBrut;
    $stmt = $pdo->prepare('SELECT id FROM categorie_frais WHERE id = :id');
    $stmt->execute(['id' => $id]);
    if (!$stmt->fetch()) {
        retour('error', 'Cette catégorie n\'existe plus.');
    }
    return $id;
}

$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'ajouter') {
        $libelle = libelle_valide();
        if (libelle_deja_pris($pdo, $libelle, 0)) {
            retour('error', 'Une catégorie portant ce nom existe déjà.');
        }
        $pdo->prepare('INSERT INTO categorie_frais (libelle) VALUES (:libelle)')
            ->execute(['libelle' => $libelle]);
        retour('success', 'Catégorie « ' . $libelle . ' » ajoutée.');
    }

    if ($action === 'renommer') {
        $id = categorie_existante($pdo);
        $libelle = libelle_valide();
        if (libelle_deja_pris($pdo, $libelle, $id)) {
            retour('error', 'Une autre catégorie porte déjà ce nom.');
        }
        $pdo->prepare('UPDATE categorie_frais SET libelle = :libelle WHERE id = :id')
            ->execute(['libelle' => $libelle, 'id' => $id]);
        retour('success', 'Catégorie renommée en « ' . $libelle . ' ».');
    }

    if ($action === 'supprimer') {
        $id = categorie_existante($pdo);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM frais WHERE categorie_id = :id');
        $stmt->execute(['id' => $id]);
        $nbFrais = (int) $stmt->fetchColumn();
        if ($nbFrais > 0) {
            retour('error', 'Suppression impossible : cette catégorie est utilisée par ' . $nbFrais . ' frais.');
        }
        $pdo->prepare('DELETE FROM categorie_frais WHERE id = :id')->execute(['id' => $id]);
        retour('success', 'Catégorie supprimée.');
    }

    retour('error', 'Action inconnue.');
} catch (PDOException $e) {
    // Sécurité supplémentaire : doublon ou clé étrangère détectés par la base elle-même
    retour('error', 'Opération refusée par la base de données (nom déjà pris ou catégorie utilisée).');
}
