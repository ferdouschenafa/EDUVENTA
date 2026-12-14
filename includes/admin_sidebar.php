<?php
$sidebarRole = 'admin';
$sidebarItems = [
    ['label' => 'Vue générale', 'icon' => '▦', 'path' => 'admin/dashboard.php'],
    ['label' => 'Utilisateurs', 'icon' => '♙', 'path' => 'admin/users/index.php'],
    ['label' => 'Cours', 'icon' => '▤', 'path' => 'admin/courses/index.php'],
    ['label' => 'Inscriptions', 'icon' => '＋', 'path' => 'admin/enrollments/index.php'],
    ['label' => 'Évaluations', 'icon' => '✓', 'path' => 'admin/assessments/assignments.php'],
    ['label' => 'Rapports', 'icon' => '▥', 'path' => 'admin/reports/index.php'],
    ['label' => 'Annonces', 'icon' => '◉', 'path' => 'admin/announcements/index.php'],
    ['label' => 'Messages', 'icon' => '✉', 'path' => 'admin/messages/index.php'],
    ['label' => 'Paramètres', 'icon' => '⚙', 'path' => 'admin/settings/general.php'],
];
require ROOT_PATH . '/includes/sidebar_template.php';
