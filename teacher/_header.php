
<?php

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_role('teacher');

$pageTitle = $pageTitle ?? 'Espace enseignant';
$activePage = $activePage ?? 'dashboard';

$pdo = auth_db();
$userSession = current_user();
$teacherId = (int) ($userSession['id'] ?? 0);

/* Récupérer les informations à jour du professeur */
$stmt = $pdo->prepare("
    SELECT id, first_name, last_name, email, profile_photo, specialty
    FROM users
    WHERE id = ? AND role = 'teacher'
    LIMIT 1
");
$stmt->execute([$teacherId]);

$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    auth_redirect('auth/logout.php');
}
// Nombre de notifications non lues
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = :user_id
      AND is_read = 0
");

$stmt->execute([':user_id' => $teacherId]);

$unreadNotifications = (int) $stmt->fetchColumn();
$flash = get_flash();

$teacherName = trim(
    ($teacher['first_name'] ?? '') . ' ' .
    ($teacher['last_name'] ?? '')
);

$teacherInitial = strtoupper(
    substr($teacher['first_name'] ?? 'T', 0, 1)
);

$teacherPhoto = $teacher['profile_photo'] ?? '';

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | EDUVENTA</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/responsive.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/teacher.css')) ?>">
    <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
>
</head>

<body class="teacher-body">

<div class="teacher-layout">

    <?php require __DIR__ . '/_sidebar.php'; ?>

    <div class="teacher-main">

        <header class="teacher-topbar">

            <div class="teacher-topbar-title">
                <p>Espace enseignant</p>
                <h1><?= e($pageTitle) ?></h1>
            </div>

            <div class="teacher-topbar-user">

                <details class="teacher-user-dropdown">

                    <summary class="teacher-user-dropdown-trigger">

                        <span class="teacher-avatar teacher-header-avatar">

                            <?php if ($teacherPhoto !== ''): ?>

                                <img
                                    src="<?= e(url($teacherPhoto)) ?>"
                                    alt="Photo de profil"
                                >

                            <?php else: ?>

                                <?= e($teacherInitial) ?>

                            <?php endif; ?>

                        </span>

                        <span class="teacher-user-info">
                            <strong><?= e($teacherName) ?></strong>
                            <span>Enseignant</span>
                        </span>

                        <span class="teacher-dropdown-arrow">⌄</span>

                    </summary>

                    <div class="teacher-user-dropdown-menu">

                        <div class="teacher-dropdown-profile">

                            <div class="teacher-avatar teacher-dropdown-avatar">

                                <?php if ($teacherPhoto !== ''): ?>

                                    <img
                                        src="<?= e(url($teacherPhoto)) ?>"
                                        alt="Photo de profil"
                                    >

                                <?php else: ?>

                                    <?= e($teacherInitial) ?>

                                <?php endif; ?>

                            </div>

                            <div class="teacher-dropdown-user-details">
                                <strong><?= e($teacherName) ?></strong>
                                <span><?= e($teacher['email']) ?></span>
                            </div>

                        </div>

                        <div class="teacher-dropdown-divider"></div>

                        <a href="<?= e(url('teacher/profile.php')) ?>"
                           class="teacher-dropdown-link">
                            <span>◉</span>
                            <span>Mon profil</span>
                        </a>

                        <?php if (!empty($teacher['specialty'])): ?>
                            <div class="teacher-dropdown-specialty">
                                <small>Spécialité</small>
                                <span><?= e($teacher['specialty']) ?></span>
                            </div>
                        <?php endif; ?>

                    </div>

                </details>

            </div>

        </header>

        <main class="teacher-content">

            <?php if ($flash): ?>
                <div class="teacher-alert teacher-alert-<?= e($flash['type']) ?>">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>
