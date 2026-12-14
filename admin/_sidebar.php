
<?php

$activePage = $activePage ?? 'dashboard';

$sidebarUser = current_user();
$sidebarUserId = (int) ($sidebarUser['id'] ?? 0);

$unreadMessages = 0;
$unreadContactMessages = 0;
$unreadNotifications = 0;

if ($sidebarUserId > 0) {

    // Messages non lus de l'administrateur
    $stmt = auth_db()->prepare("
        SELECT COUNT(*)
        FROM messages
        WHERE receiver_id = ?
          AND is_read = 0
    ");

    $stmt->execute([$sidebarUserId]);
    $unreadMessages = (int) $stmt->fetchColumn();

    // Nouveaux messages envoyés depuis le formulaire public Contact
    $stmt = auth_db()->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'");
    $unreadContactMessages = (int) $stmt->fetchColumn();

    // Notifications non lues de l'administrateur
    $stmt = auth_db()->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ?
          AND is_read = 0
    ");

    $stmt->execute([$sidebarUserId]);
    $unreadNotifications = (int) $stmt->fetchColumn();
}

$adminMenu = [

    [
        'title' => 'Vue générale',
        'items' => [
            [
                'label' => 'Tableau de bord',
                'url' => 'admin/dashboard.php',
                'key' => 'dashboard'
            ],
        ]
    ],

    [
        'title' => 'Gestion pédagogique',
        'items' => [
            [
                'label' => 'Tous les cours',
                'url' => 'admin/courses/index.php',
                'key' => 'courses'
            ],
            [
                'label' => 'Cours en attente',
                'url' => 'admin/courses/pending.php',
                'key' => 'pending_courses'
            ],
            [
                'label' => 'Catégories',
                'url' => 'admin/courses/categories.php',
                'key' => 'categories'
            ],
            [
                'label' => 'Inscriptions',
                'url' => 'admin/enrollments/index.php',
                'key' => 'enrollments'
            ],
        ]
    ],

    [
        'title' => 'Utilisateurs',
        'items' => [
            [
                'label' => 'Tous les utilisateurs',
                'url' => 'admin/users/index.php',
                'key' => 'users'
            ],
            [
                'label' => 'Ajouter un utilisateur',
                'url' => 'admin/users/add.php',
                'key' => 'users_add'
            ],
            [
                'label' => 'Rôles et permissions',
                'url' => 'admin/users/roles.php',
                'key' => 'roles'
            ],
            [
                'label' => 'Demandes enseignants',
                'url' => 'admin/users/teacher_requests.php',
                'key' => 'teacher_requests'
            ],
        ]
    ],

    [
        'title' => 'Communication',
        'items' => [
            [
                'label' => 'Annonces',
                'url' => 'admin/announcements/index.php',
                'key' => 'announcements'
            ],
            [
                'label' => 'Messages',
                'url' => 'admin/messages/index.php',
                'key' => 'messages'
            ],
            [
                'label' => 'Messages du site',
                'url' => 'admin/contact_messages/index.php',
                'key' => 'contact_messages'
            ],
            [
                'label' => 'Notifications',
                'url' => 'admin/notifications/index.php',
                'key' => 'notifications'
            ],
        ]
    ],

    [
        'title' => 'Administration',
        'items' => [
            [
                'label' => 'Évaluations',
                'url' => 'admin/assessments/assignments.php',
                'key' => 'assessments'
            ],
            [
                'label' => 'Rapports',
                'url' => 'admin/reports/index.php',
                'key' => 'reports'
            ],
            [
                'label' => 'Journal d’activité',
                'url' => 'admin/logs/index.php',
                'key' => 'logs'
            ],
            [
                'label' => 'Paramètres',
                'url' => 'admin/settings/general.php',
                'key' => 'settings'
            ],
            [
    'label' => 'Sécurité et accès',
    'url' => 'admin/settings/security.php',
    'key' => 'settings_security'
],
        ]
    ],
];

?>

<aside class="admin-sidebar">

    <a href="<?= e(url('admin/dashboard.php')) ?>" class="admin-brand">
        <span class="brand-mark">E</span>

        <span>
            <strong><?= e(site_setting('site_name', APP_NAME)) ?></strong>
            <small>Administration</small>
        </span>
    </a>

    <div class="sidebar-profile">

        <div class="sidebar-profile-avatar">
            <?= e(strtoupper(substr($admin['first_name'] ?? 'A', 0, 1))) ?>
        </div>

        <div>
            <strong>
                <?= e($admin['first_name'] ?? 'Administrateur') ?>
            </strong>
            <span>Administrateur</span>
        </div>

    </div>

    <nav class="admin-navigation">

        <?php foreach ($adminMenu as $section): ?>

            <div class="sidebar-section">

                <p class="sidebar-section-title">
                    <?= e($section['title']) ?>
                </p>

                <?php foreach ($section['items'] as $item): ?>

                    <a
                        href="<?= e(url($item['url'])) ?>"
                        class="sidebar-link <?= $activePage === $item['key'] ? 'active' : '' ?>"
                    >

                        <span><?= e($item['label']) ?></span>

                        <?php if ($item['key'] === 'messages' && $unreadMessages > 0): ?>
                            <span class="message-unread-badge">
                                <?= $unreadMessages > 99 ? '99+' : $unreadMessages ?>
                            </span>
                        <?php endif; ?>

                        <?php if ($item['key'] === 'contact_messages' && $unreadContactMessages > 0): ?>
                            <span class="message-unread-badge">
                                <?= $unreadContactMessages > 99 ? '99+' : $unreadContactMessages ?>
                            </span>
                        <?php endif; ?>

                        <?php if ($item['key'] === 'notifications' && $unreadNotifications > 0): ?>
                            <span class="admin-notification-badge">
                                <?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?>
                            </span>
                        <?php endif; ?>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endforeach; ?>

    </nav>

    <div class="sidebar-bottom">
        <a href="<?= e(url('auth/logout.php')) ?>" class="sidebar-logout">
            Se déconnecter
        </a>
    </div>

</aside>
