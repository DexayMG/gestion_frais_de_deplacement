<?php

declare(strict_types=1);

require_once __DIR__ . '/../core/securite.php';

$erreurs = [];
$saisie = ['nom' => '', 'prenom' => '', 'email' => ''];
$succes = isset($_GET['envoye']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();

    foreach ($saisie as $champ => $valeur) {
        $saisie[$champ] = trim((string) ($_POST[$champ] ?? ''));
    }
    $motDePasse   = (string) ($_POST['mot_de_passe'] ?? '');
    $confirmation = (string) ($_POST['confirmation'] ?? '');

    if ($saisie['nom'] === '' || mb_strlen($saisie['nom']) > 100) {
        $erreurs[] = 'Le nom est obligatoire (100 caractères maximum).';
    }
    if ($saisie['prenom'] === '' || mb_strlen($saisie['prenom']) > 100) {
        $erreurs[] = 'Le prénom est obligatoire (100 caractères maximum).';
    }
    if (!filter_var($saisie['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($saisie['email']) > 150) {
        $erreurs[] = "L'adresse e-mail est invalide.";
    }
    if (mb_strlen($motDePasse) < 8) {
        $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($motDePasse !== $confirmation) {
        $erreurs[] = 'Les deux mots de passe ne correspondent pas.';
    }

    // E-mail unique
    if (empty($erreurs)) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM utilisateur WHERE email = ?');
        $stmt->execute([$saisie['email']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $erreurs[] = 'Cette adresse e-mail est déjà utilisée.';
        }
    }

    // Création du compte : EMPLOYE + INACTIF (l'admin l'activera)
    if (empty($erreurs)) {
        try {
            $stmt = db()->prepare(
                "INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, role, statut)
                 VALUES (?, ?, ?, ?, 'EMPLOYE', 'INACTIF')"
            );
            $stmt->execute([
                $saisie['nom'],
                $saisie['prenom'],
                $saisie['email'],
                hacher_mot_de_passe($motDePasse),
            ]);
            header('Location: inscription.php?envoye=1');
            exit;
        } catch (PDOException $e) {
            $erreurs[] = 'Une erreur est survenue. Réessayez plus tard.';
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demander un compte — GestionFrais</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body style="justify-content: center; align-items: center; padding: 24px;">
    <main style="width: 100%; max-width: 480px;">
        <div class="card">
            <h1 class="card-title" style="font-size: 20px; margin-bottom: 6px;">Demander un compte</h1>
            <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 20px;">
                Votre compte sera activé par un administrateur avant votre première connexion.
            </p>

            <?php if ($succes): ?>
                <div class="alert alert-success">
                    Demande enregistrée. Vous pourrez vous connecter dès qu'un administrateur aura activé votre compte.
                </div>
                <a href="index.php" class="btn btn-secondary">Retour à la connexion</a>
            <?php else: ?>

                <?php if (!empty($erreurs)): ?>
                    <div class="alert alert-error">
                        <ul style="margin-left: 18px;">
                            <?php foreach ($erreurs as $erreur): ?>
                                <li><?= e($erreur) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" action="">
                    <?= csrf_champ() ?>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prenom">Prénom</label>
                            <input type="text" id="prenom" name="prenom" class="form-control"
                                   maxlength="100" required value="<?= e($saisie['prenom']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="nom">Nom</label>
                            <input type="text" id="nom" name="nom" class="form-control"
                                   maxlength="100" required value="<?= e($saisie['nom']) ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email">E-mail</label>
                        <input type="email" id="email" name="email" class="form-control"
                               maxlength="150" required value="<?= e($saisie['email']) ?>">
                    </div>

                    <div class="form-group">
                        <label for="mot_de_passe">Mot de passe (8 caractères minimum)</label>
                        <input type="password" id="mot_de_passe" name="mot_de_passe"
                               class="form-control" minlength="8" required>
                    </div>

                    <div class="form-group">
                        <label for="confirmation">Confirmer le mot de passe</label>
                        <input type="password" id="confirmation" name="confirmation"
                               class="form-control" minlength="8" required>
                    </div>

                    <div class="form-actions">
                        <a href="index.php" class="btn btn-secondary">J'ai déjà un compte</a>
                        <button type="submit" class="btn btn-primary">Envoyer la demande</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>