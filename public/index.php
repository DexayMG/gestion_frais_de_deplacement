<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/db.php';

// "Se souvenir de moi" : le cookie de session dure 30 jours si la case est cochée.
$remember = isset($_POST['remember']);
start_session($remember ? 60 * 60 * 24 * 30 : 0);

require_once __DIR__ . '/../app/includes/auth.php';

if (!empty($_SESSION['user']['role'])) {
    redirect_by_role((string) $_SESSION['user']['role']);
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expirée. Rechargez la page et réessayez.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Saisissez une adresse e-mail valide et votre mot de passe.';
    } else {
        $st = $pdo->prepare(
            'SELECT id, nom, prenom, email, mot_de_passe, role, statut FROM utilisateur WHERE email = :email LIMIT 1'
        );
        $st->execute(['email' => $email]);
        $u = $st->fetch();

        if ($u && password_verify($password, (string) $u['mot_de_passe'])) {
            if (($u['statut'] ?? 'ACTIF') !== 'ACTIF') {
                $error = 'Ce compte est désactivé. Contactez votre administrateur.';
            } else {
                $upd = $pdo->prepare('UPDATE utilisateur SET derniere_connexion = NOW() WHERE id = :id');
                $upd->execute(['id' => $u['id']]);

                session_regenerate_id(true);
                unset($u['mot_de_passe']);
                $_SESSION['user'] = $u;
                unset($_SESSION['csrf']);

                redirect_by_role((string) $u['role']);
            }
        } else {
            $error = 'Adresse e-mail ou mot de passe incorrect.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Connexion – GestionFrais</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/login.css">
</head>
<body>
<main class="split">

  <!-- Left : brand panel -->
  <section class="brand" aria-hidden="false">
    <span class="blob blob-top"></span>
    <span class="blob blob-bottom"></span>

    <div class="brand-inner">
      <div class="logo">
        <span class="logo-mark">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/></svg>
        </span>
        GestionFrais
      </div>

      <h1>Gérez vos frais de déplacement en toute simplicité</h1>
      <p class="lead">Déclarez vos frais, joignez vos justificatifs et suivez leur remboursement, de la saisie jusqu'au paiement.</p>

      <ul class="features">
        <li><i class="tick"></i>Saisie rapide des missions et des frais</li>
        <li><i class="tick"></i>Validation claire par votre manager</li>
        <li><i class="tick"></i>Suivi des remboursements en temps réel</li>
      </ul>

      <div class="mission-card">
        <span class="pin">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#3b5bdb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
        </span>
        <div>
          <strong>Mission – Casablanca</strong>
          <small>12 – 14 novembre 2026</small>
          <span class="badge"><i></i>Remboursé</span>
        </div>
      </div>
    </div>
  </section>

  <!-- Right : form -->
  <section class="panel">
    <form class="login" method="post" action="index.php" novalidate id="loginForm">
      <h2>Connexion</h2>
      <p class="sub">Accédez à votre espace avec vos identifiants.</p>

      <?php if ($error !== ''): ?>
        <div class="alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">

      <label for="email">Adresse e-mail</label>
      <input type="email" id="email" name="email" placeholder="prenom.nom@entreprise.ma"
             value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" autocomplete="username" required autofocus>

      <label for="password">Mot de passe</label>
      <div class="pw">
        <input type="password" id="password" name="password" autocomplete="current-password" required>
        <button type="button" id="togglePw" aria-label="Afficher le mot de passe">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>
      </div>

      <div class="row">
        <label class="check"><input type="checkbox" name="remember" <?= $remember ? 'checked' : '' ?>> Se souvenir de moi</label>
        <a href="#" class="link">Mot de passe oublié ?</a>
      </div>

      <button type="submit" class="btn" id="submitBtn">Se connecter</button>

      <div class="note">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#3b5bdb" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
        <span>Pas encore de compte ? Les comptes sont créés par l'administrateur de votre entreprise.</span>
      </div>
    </form>
  </section>

</main>
<script src="app/login.js"></script>
</body>
</html>
