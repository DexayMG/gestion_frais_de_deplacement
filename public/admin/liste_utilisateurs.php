<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/includes/auth_admin.php';
require_once __DIR__ . '/../../app/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Compteurs par rôle pour les onglets de filtre
$stmtCounts = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN role = 'EMPLOYE' THEN 1 ELSE 0 END) AS employes,
        SUM(CASE WHEN role = 'MANAGER' THEN 1 ELSE 0 END) AS managers,
        SUM(CASE WHEN role = 'ADMIN' THEN 1 ELSE 0 END) AS admins
     FROM utilisateur"
);
$counts = $stmtCounts->fetch();

$filtreRole = $_GET['role'] ?? 'ALL';
$rolesValides = ['ALL', 'EMPLOYE', 'MANAGER', 'ADMIN'];
if (!in_array($filtreRole, $rolesValides, true)) {
    $filtreRole = 'ALL';
}

$recherche = trim($_GET['q'] ?? '');

// Requête principale avec auto-jointure pour récupérer le nom du manager
$sql = "SELECT
            u.id,
            u.prenom,
            u.nom,
            u.email,
            u.role,
            u.statut,
            u.derniere_connexion,
            m.prenom AS manager_prenom,
            m.nom AS manager_nom
        FROM utilisateur u
        LEFT JOIN utilisateur m ON u.manager_id = m.id
        WHERE 1=1";

$params = [];

if ($filtreRole !== 'ALL') {
    $sql .= " AND u.role = :role";
    $params['role'] = $filtreRole;
}

if ($recherche !== '') {
    $sql .= " AND (
                u.prenom LIKE :q_prenom
                OR u.nom LIKE :q_nom
                OR u.email LIKE :q_email
              )";
    $like = '%' . $recherche . '%';
    $params['q_prenom'] = $like;
    $params['q_nom'] = $like;
    $params['q_email'] = $like;
}

$sql .= " ORDER BY u.id DESC";

$stmtUsers = $pdo->prepare($sql);
$stmtUsers->execute($params);
$utilisateurs = $stmtUsers->fetchAll();

function formatRoleLabel(string $role): string
{
    return match ($role) {
        'EMPLOYE' => 'Employé',
        'MANAGER' => 'Manager',
        'ADMIN'   => 'Administrateur',
        default   => $role,
    };
}

function formatRoleBadgeClass(string $role): string
{
    return match ($role) {
        'EMPLOYE' => 'badge-employe',
        'MANAGER' => 'badge-manager',
        'ADMIN'   => 'badge-admin',
        default   => 'badge-employe',
    };
}

function formatConnexion(?string $dateStr): string
{
    if ($dateStr === null || $dateStr === '') {
        return 'Jamais';
    }
    $timestamp = strtotime($dateStr);
    if ($timestamp === false) {
        return '—';
    }
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $targetDay = date('Y-m-d', $timestamp);

    if ($targetDay === $today) {
        return "Aujourd'hui";
    }
    if ($targetDay === $yesterday) {
        return 'Hier';
    }
    return date('d/m/Y', $timestamp);
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Utilisateurs — GestionFrais</title>
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
    <style>
        .actions-cell { text-align: right; white-space: nowrap; }
        .btn-icon {
            width: 32px; height: 32px; border-radius: 6px;
            border: 1px solid var(--border-color, #e2e8f0);
            background: #fff; display: inline-flex; align-items: center; justify-content: center;
            cursor: pointer; text-decoration: none; color: var(--text-muted, #64748b);
            transition: 0.15s;
        }
        .btn-icon:hover { background: #f1f5f9; color: var(--text-dark, #0f172a); }
        .btn-icon.delete { color: #dc2626; }
        .btn-icon.delete:hover { background: #fef2f2; border-color: #fecaca; }
        .alert-error {
            background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;
            padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h1>Utilisateurs</h1>
                <p><?= (int) ($counts['total'] ?? 0) ?> comptes · seul l'administrateur peut créer des comptes.</p>
            </div>
            <a href="creer_utilisateur.php" class="btn btn-primary">+ Créer un utilisateur</a>
        </header>

        <div class="container">
            <?php if (isset($_GET['created']) && $_GET['created'] === '1'): ?>
                <div class="alert alert-success">
                    Nouveau compte utilisateur créé avec succès.
                </div>
            <?php endif; ?>

            <?php if (!empty($_SESSION['flash_success'])): ?>
                <div class="alert alert-success">
                    <?= htmlspecialchars($_SESSION['flash_success'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <?php unset($_SESSION['flash_success']); ?>
            <?php endif; ?>

            <?php if (!empty($_SESSION['flash_error'])): ?>
                <div class="alert alert-error">
                    <?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <?php unset($_SESSION['flash_error']); ?>
            <?php endif; ?>

            <div class="table-toolbar">
                <div class="filter-tabs">
                    <?php
                    $tabs = [
                        'ALL'     => 'Tous ' . (int) ($counts['total'] ?? 0),
                        'EMPLOYE' => 'Employés ' . (int) ($counts['employes'] ?? 0),
                        'MANAGER' => 'Managers ' . (int) ($counts['managers'] ?? 0),
                        'ADMIN'   => 'Administrateurs ' . (int) ($counts['admins'] ?? 0),
                    ];
                    foreach ($tabs as $key => $label):
                        $activeClass = ($filtreRole === $key) ? 'active' : '';
                        $url = '?role=' . urlencode($key) . ($recherche !== '' ? '&q=' . urlencode($recherche) : '');
                    ?>
                        <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" class="filter-tab <?= $activeClass ?>">
                            <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <form method="get" action="" style="display: flex; gap: 8px;">
                    <?php if ($filtreRole !== 'ALL'): ?>
                        <input type="hidden" name="role" value="<?= htmlspecialchars($filtreRole, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <input
                        type="text"
                        name="q"
                        class="search-input"
                        placeholder="Rechercher par nom ou e-mail..."
                        value="<?= htmlspecialchars($recherche, ENT_QUOTES, 'UTF-8') ?>"
                    >
                </form>
            </div>

            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Utilisateur</th>
                            <th>Rôle</th>
                            <th>Manager rattaché</th>
                            <th>Statut</th>
                            <th>Dernière connexion</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($utilisateurs)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 28px;">
                                    Aucun utilisateur trouvé.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($utilisateurs as $user): ?>
                                <?php
                                $prenom = (string) $user['prenom'];
                                $nom = (string) $user['nom'];
                                $nomComplet = trim($prenom . ' ' . $nom);
                                $initials = strtoupper(mb_substr($prenom, 0, 1) . mb_substr($nom, 0, 1));
                                $role = (string) $user['role'];
                                $statut = (string) ($user['statut'] ?? 'ACTIF');

                                if ($role === 'EMPLOYE' && !empty($user['manager_nom'])) {
                                    $managerAffiche = trim((string) $user['manager_prenom'] . ' ' . (string) $user['manager_nom']);
                                } else {
                                    $managerAffiche = '—';
                                }
                                ?>
                                <tr>
                                    <td>
                                        <div class="user-cell">
                                            <div class="user-avatar"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                                            <div>
                                                <div style="font-weight: 600;">
                                                    <?= htmlspecialchars($nomComplet, ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <div class="user-email">
                                                    <?= htmlspecialchars((string) $user['email'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= htmlspecialchars(formatRoleBadgeClass($role), ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars(formatRoleLabel($role), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($managerAffiche, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?php if ($statut === 'ACTIF'): ?>
                                            <span class="badge badge-actif">• Actif</span>
                                        <?php else: ?>
                                            <span class="badge badge-inactif">• Inactif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="color: var(--text-muted);">
                                        <?= htmlspecialchars(formatConnexion($user['derniere_connexion'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td class="actions-cell">
                                        <a href="modifier_utilisateur.php?id=<?= (int) $user['id'] ?>" class="btn-icon" title="Modifier">✏️</a>

                                        <form method="post" action="supprimer_utilisateur.php" style="display: inline;" onsubmit="return confirm('Confirmer la suppression définitive de cet utilisateur ?');">
                                            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn-icon delete" title="Supprimer">🗑️</button>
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
