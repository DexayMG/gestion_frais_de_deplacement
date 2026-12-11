<?php
// core/securite.php : couche de sécurité transverse (TS-04)
//
// En haut de CHAQUE page protégée :
//     require_once __DIR__ . '/../core/securite.php';
//     exiger_role('EMPLOYE');                 // ou 'MANAGER', 'ADMIN', plusieurs possibles
//
// Dans chaque formulaire qui modifie des données : afficher csrf_champ() à l'intérieur du <form>.
// Dans le traitement du formulaire :
//     csrf_verifier();
//
// Pour afficher une valeur dans le HTML : l'envelopper avec la fonction e().
//
// Clés de session (à communiquer à toute l'équipe) :
//     $_SESSION['user_id']  entier
//     $_SESSION['role']     'ADMIN' | 'MANAGER' | 'EMPLOYE'
//     $_SESSION['nom']      "Prénom Nom"

require_once __DIR__ . '/db.php';

// ---------- Session ----------

function demarrer_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']),
        ]);
        session_start();
    }
}

function utilisateur_id(): ?int
{
    demarrer_session();
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function utilisateur_role(): ?string
{
    demarrer_session();
    return $_SESSION['role'] ?? null;
}

function connecter_utilisateur(array $u): void
{
    demarrer_session();
    session_regenerate_id(true); // empêche la fixation de session
    $_SESSION['user_id'] = (int) $u['id'];
    $_SESSION['role']    = $u['role'];
    $_SESSION['nom']     = $u['prenom'] . ' ' . $u['nom'];
}

function deconnecter_utilisateur(): void
{
    demarrer_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---------- Mots de passe ----------

function hacher_mot_de_passe(string $mdp): string
{
    return password_hash($mdp, PASSWORD_DEFAULT);
}

function verifier_mot_de_passe(string $mdp, string $hash): bool
{
    return password_verify($mdp, $hash);
}

// Renvoie l'utilisateur si les identifiants sont bons, sinon null.
// Le message d'erreur affiché doit rester GÉNÉRIQUE (ne pas dire si c'est l'e-mail ou le mot de passe).
function authentifier(string $email, string $mdp): ?array
{
    $stmt = db()->prepare('SELECT * FROM utilisateur WHERE email = ?');
    $stmt->execute([trim($email)]);
    $u = $stmt->fetch();
    if (!$u || !verifier_mot_de_passe($mdp, $u['mot_de_passe'])) {
        return null;
    }
    if (isset($u['actif']) && (int) $u['actif'] !== 1) { // compte désactivé (colonne ajoutée pour US-05)
        return null;
    }
    return $u;
}

// ---------- Contrôle d'accès ----------

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function rediriger(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function refuser(string $message = 'Accès refusé.'): void
{
    http_response_code(403);
    echo '<h1>403</h1><p>' . e($message) . '</p>';
    exit;
}

function exiger_connexion(string $pageLogin = 'login.php'): void
{
    if (utilisateur_id() === null) {
        rediriger($pageLogin);
    }
}

function exiger_role(string ...$roles): void
{
    exiger_connexion();
    if (!in_array(utilisateur_role(), $roles, true)) {
        refuser();
    }
}

// Renvoie [employe_id, manager_id] pour une mission, ou null si elle n'existe pas.
function proprietaire_mission(int $missionId): ?array
{
    $stmt = db()->prepare(
        'SELECT m.employe_id, u.manager_id
           FROM mission m JOIN utilisateur u ON u.id = m.employe_id
          WHERE m.id = ?'
    );
    $stmt->execute([$missionId]);
    return $stmt->fetch() ?: null;
}

// Lecture : l'employé propriétaire OU son manager.
function peut_voir_mission(int $missionId): bool
{
    $r = proprietaire_mission($missionId);
    if (!$r) {
        return false;
    }
    $uid = utilisateur_id();
    return match (utilisateur_role()) {
        'EMPLOYE' => (int) $r['employe_id'] === $uid,
        'MANAGER' => (int) $r['manager_id'] === $uid,
        default   => false,
    };
}

// Modification / suppression : seulement l'employé propriétaire.
function est_proprietaire_mission(int $missionId): bool
{
    $r = proprietaire_mission($missionId);
    return $r && utilisateur_role() === 'EMPLOYE' && (int) $r['employe_id'] === utilisateur_id();
}

function mission_du_frais(int $fraisId): ?int
{
    $stmt = db()->prepare('SELECT mission_id FROM frais WHERE id = ?');
    $stmt->execute([$fraisId]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

function peut_voir_frais(int $fraisId): bool
{
    $m = mission_du_frais($fraisId);
    return $m !== null && peut_voir_mission($m);
}

function est_proprietaire_frais(int $fraisId): bool
{
    $m = mission_du_frais($fraisId);
    return $m !== null && est_proprietaire_mission($m);
}

// Raccourcis : arrêtent le traitement avec un 403 si le droit manque.
function exiger_voir_mission(int $id): void       { exiger_connexion(); if (!peut_voir_mission($id))       refuser(); }
function exiger_proprietaire_mission(int $id): void { exiger_connexion(); if (!est_proprietaire_mission($id)) refuser(); }
function exiger_voir_frais(int $id): void         { exiger_connexion(); if (!peut_voir_frais($id))         refuser(); }
function exiger_proprietaire_frais(int $id): void { exiger_connexion(); if (!est_proprietaire_frais($id))  refuser(); }

// Un manager n'agit que sur les frais de SON équipe.
function exiger_manager_du_frais(int $fraisId): void
{
    exiger_role('MANAGER');
    if (!peut_voir_frais($fraisId)) {
        refuser();
    }
}

// ---------- CSRF ----------

function csrf_token(): string
{
    demarrer_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_champ(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verifier(): void
{
    demarrer_session();
    $envoye = $_POST['csrf'] ?? '';
    if (!is_string($envoye) || !hash_equals($_SESSION['csrf'] ?? '', $envoye)) {
        refuser('Requête invalide (jeton CSRF).');
    }
}
