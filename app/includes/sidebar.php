<?php

declare(strict_types=1);

$sessionUser = $_SESSION['user'] ?? [];
$prenomRaw = (string) ($sessionUser['prenom'] ?? 'Utilisateur');
$nomRaw = (string) ($sessionUser['nom'] ?? '');
$role = (string) ($sessionUser['role'] ?? 'ADMIN');

$prenomDisplay = $prenomRaw . ($nomRaw !== '' ? ' ' . mb_substr($nomRaw, 0, 1) . '.' : '');
$initiales = strtoupper(mb_substr($prenomRaw, 0, 1) . ($nomRaw !== '' ? mb_substr($nomRaw, 0, 1) : mb_substr($prenomRaw, 1, 1)));

$roleLabel = match ($role) {
    'ADMIN'   => 'Administrateur',
    'MANAGER' => 'Manager',
    'EMPLOYE' => 'Employé',
    default   => $role,
};

$currentScript = basename($_SERVER['PHP_SELF'] ?? '');

$navItems = match ($role) {
    'EMPLOYE' => [
        [
            'label'  => 'Tableau de bord',
            'href'   => 'dashboard.php',
            'active' => $currentScript === 'dashboard.php',
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>',
        ],
        [
            'label'  => 'Mes missions',
            'href'   => 'mes_missions.php',
            'active' => in_array($currentScript, ['mes_missions.php', 'creer_mission.php', 'modifier_mission.php', 'supprimer_mission.php'], true),
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>',
        ],
        [
            'label'  => 'Mes frais',
            'href'   => 'mes_frais.php',
            'active' => in_array($currentScript, ['mes_frais.php', 'declarer_frais.php', 'modifier_frais.php', 'supprimer_frais.php', 'detail_frais.php', 'justificatifs_frais.php'], true),
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/></svg>',
        ],
        [
            'label'  => 'Mon profil',
            'href'   => '#profil',
            'active' => false,
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 5-6 8-6s6.5 2 8 6"/></svg>',
        ],
    ],
    'MANAGER' => [
        [
            'label'  => 'Tableau de bord',
            'href'   => 'dashboard.php',
            'active' => $currentScript === 'dashboard.php',
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>',
        ],
        [
            'label'  => "Frais de l'équipe",
            'href'   => 'frais_equipe.php',
            'active' => in_array($currentScript, ['frais_equipe.php', 'detail_frais.php'], true),
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>',
        ],
        [
            'label'  => 'Rapports',
            'href'   => '#',
            'active' => false,
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/></svg>',
        ],
        [
            'label'  => 'Mon profil',
            'href'   => '#',
            'active' => false,
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 5-6 8-6s6.5 2 8 6"/></svg>',
        ],
    ],
    default => [
        [
            'label'  => 'Tableau de bord',
            'href'   => 'dashboard.php',
            'active' => $currentScript === 'dashboard.php',
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>',
        ],
        [
            'label'  => 'Utilisateurs',
            'href'   => 'liste_utilisateurs.php',
            'active' => in_array($currentScript, ['liste_utilisateurs.php', 'creer_utilisateur.php', 'modifier_utilisateur.php'], true),
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        ],
        [
            'label'  => 'Catégories de frais',
            'href'   => 'categories.php',
            'active' => $currentScript === 'categories.php',
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1"/></svg>',
        ],
        [
            'label'  => 'Statistiques',
            'href' => 'statistiques.php',
            'active' => $currentScript === 'statistiques.php',
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>',
        ],
        [
            'label'  => 'Rapports',
            'href'   => 'rapports.php',
            'active' => $currentScript === 'rapports.php',
            'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>',
        ],
    ],
};

// US-03 : le lien « Mon profil » pointe vers profil.php pour tous les rôles
$aLienProfil = false;
foreach ($navItems as &$itemMenu) {
    if ($itemMenu['label'] === 'Mon profil') {
        $itemMenu['href']   = 'profil.php';
        $itemMenu['active'] = $currentScript === 'profil.php';
        $aLienProfil = true;
    }
}
unset($itemMenu);
if (!$aLienProfil) {
    $navItems[] = [
        'label'  => 'Mon profil',
        'href'   => 'profil.php',
        'active' => $currentScript === 'profil.php',
        'icon'   => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 5-6 8-6s6.5 2 8 6"/></svg>',
    ];
}
?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="brand-logo">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 2L11 13"></path>
                <path d="M22 2L15 22L11 13L2 9L22 2Z"></path>
            </svg>
        </div>
        <span class="brand-name">GestionFrais</span>
    </div>

    <div class="sidebar-section">MENU</div>
    <nav class="sidebar-nav">
        <?php foreach ($navItems as $item): ?>
            <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
               class="nav-item <?= $item['active'] ? 'active' : '' ?>">
                <span class="nav-icon"><?= $item['icon'] ?></span>
                <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="admin-card">
            <div class="admin-avatar"><?= htmlspecialchars($initiales, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="admin-info">
                <div class="admin-name"><?= htmlspecialchars($prenomDisplay, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="admin-role"><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <a href="../logout.php" class="logout-btn" title="Se déconnecter" aria-label="Se déconnecter">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                    <polyline points="16 17 21 12 16 7"/>
                    <line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
            </a>
        </div>
    </div>
</aside>