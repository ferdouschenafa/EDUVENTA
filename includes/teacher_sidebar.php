<?php
$sidebarRole = 'teacher';
$sidebarItems = [
    ['label' => 'Tableau de bord', 'icon' => '▦', 'path' => 'teacher/dashboard.php'],
    ['label' => 'Mes cours', 'icon' => '▤', 'path' => 'teacher/courses/index.php'],
    ['label' => 'Leçons', 'icon' => '▧', 'path' => 'teacher/lessons/index.php'],
    ['label' => 'Étudiants', 'icon' => '♙', 'path' => 'teacher/students/index.php'],
    ['label' => 'Devoirs', 'icon' => '✓', 'path' => 'teacher/assignments/index.php'],
    ['label' => 'Quiz', 'icon' => '✎', 'path' => 'teacher/quizzes/index.php'],
    ['label' => 'Annonces', 'icon' => '◉', 'path' => 'teacher/announcements/index.php'],
    ['label' => 'Messages', 'icon' => '✉', 'path' => 'teacher/messages/index.php'],
];
require ROOT_PATH . '/includes/sidebar_template.php';
