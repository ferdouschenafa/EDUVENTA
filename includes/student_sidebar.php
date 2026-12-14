<?php
$sidebarRole = 'student';
$sidebarItems = [
    ['label' => 'Tableau de bord', 'icon' => '▦', 'path' => 'student/dashboard.php'],
    ['label' => 'Mes formations', 'icon' => '▤', 'path' => 'student/courses/index.php'],
    ['label' => 'Devoirs', 'icon' => '✓', 'path' => 'student/assignments/index.php'],
    ['label' => 'Quiz', 'icon' => '✎', 'path' => 'student/quizzes/index.php'],
    ['label' => 'Ma progression', 'icon' => '▥', 'path' => 'student/progress/index.php'],
    ['label' => 'Certificats', 'icon' => '◇', 'path' => 'student/certificates/index.php'],
    ['label' => 'Annonces', 'icon' => '◉', 'path' => 'student/announcements/index.php'],
    ['label' => 'Messages', 'icon' => '✉', 'path' => 'student/messages/index.php'],
];
require ROOT_PATH . '/includes/sidebar_template.php';
