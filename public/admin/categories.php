<?php

declare(strict_types=1);

// US-18 : gestion des catégories de frais (administrateur uniquement)

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

// Message de la dernière action (succès ou erreur), affiché une seule fois
$flash = $_SESSION['categories_flash'] ?? null;
unset($_SESSION['categories_flash']);

// Chaque catégorie avec le nombre de frais qui l'utilisent
$categories = $pdo->query(
    'SELECT c.id, c.libelle, COUNT(f.id) AS nb_frais
       FROM categorie_frais c
       LEFT JOIN frais f ON f.categorie_id = c.id
      GROUP BY c.id, c.libelle
      ORDER BY c.libelle ASC'
)->fetchAll();
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catégories de frais — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Catégories de frais</h1>
                <p><?= count($categories) ?> catégories · une catégorie utilisée par des frais ne peut pas être supprimée.</p>
            </div>
        </header>

        <div class="container">
            <?php if ($flash !== null): ?>
                <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= e((string) $flash['message']) ?>
                </div>
            <?php endif; ?>

            <div class="card" style="margin-bottom: 20px;">
                <h2 class="card-title">Ajouter une catégorie</h2>
                <form action="traitement_categorie.php" method="post" style="display: flex; gap: 12px;">
                    <?= csrf_champ() ?>
                    <input type="hidden" name="action" value="ajouter">
                    <input type="text" name="libelle" class="form-control" maxlength="100"
                           placeholder="Ex. Péage et parking" required>
                    <button type="submit" class="btn btn-primary">Ajouter</button>
                </form>
            </div>

            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Catégorie</th>
                            <th>Frais associés</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($categories)): ?>
                            <tr>
                                <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 28px;">
                                    Aucune catégorie. Ajoutez-en une ci-dessus.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($categories as $cat): ?>
                                <?php $nb = (int) $cat['nb_frais']; ?>
                                <tr>
                                    <td>
                                        <form action="traitement_categorie.php" method="post" style="display: flex; gap: 8px;">
                                            <?= csrf_champ() ?>
                                            <input type="hidden" name="action" value="renommer">
                                            <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                            <input type="text" name="libelle" class="form-control" maxlength="100"
                                                   value="<?= e((string) $cat['libelle']) ?>" required>
                                            <button type="submit" class="btn btn-secondary">Renommer</button>
                                        </form>
                                    </td>
                                    <td style="color: var(--text-muted);">
                                        <?= $nb ?> frais
                                    </td>
                                    <td>
                                        <form action="traitement_categorie.php" method="post"
                                              onsubmit="return confirm('Supprimer cette catégorie ?');">
                                            <?= csrf_champ() ?>
                                            <input type="hidden" name="action" value="supprimer">
                                            <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                            <button type="submit" class="btn btn-secondary"
                                                    style="color: #b91c1c;"
                                                    <?= $nb > 0 ? 'disabled title="Utilisée par ' . $nb . ' frais"' : '' ?>>
                                                Supprimer
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</body>
</html>
