
<?php

$activePage = $activePage ?? '';

$teacherName = trim(
    ($teacher['first_name'] ?? '') . ' ' .
    ($teacher['last_name'] ?? '')
);

$teacherInitial = strtoupper(
    substr($teacher['first_name'] ?? 'T', 0, 1)
);

$teacherPhoto = $teacher['profile_photo'] ?? '';

$sidebarUser = current_user();
$sidebarUserId = (int) ($sidebarUser['id'] ?? 0);

/* Messages non lus */
$unreadMessages = 0;

/* Copies à corriger */
$pendingCorrections = 0;

if ($sidebarUserId > 0) {

    $stmt = auth_db()->prepare("
        SELECT COUNT(*)
        FROM messages
        WHERE receiver_id = ?
          AND is_read = 0
    ");

    $stmt->execute([$sidebarUserId]);
    $unreadMessages = (int) $stmt->fetchColumn();

    $stmt = auth_db()->prepare("
        SELECT COUNT(*)
        FROM assignment_submissions s
        INNER JOIN assignments a ON a.id = s.assignment_id
        INNER JOIN courses c ON c.id = a.course_id
        WHERE a.teacher_id = ?
          AND c.teacher_id = ?
          AND s.status IN ('submitted', 'late')
    ");

    $stmt->execute([$sidebarUserId, $sidebarUserId]);
    $pendingCorrections = (int) $stmt->fetchColumn();
}
?>

<aside class="teacher-sidebar">

    <div class="teacher-sidebar-brand">
        <a href="<?= e(url('teacher/dashboard.php')) ?>">
            <span class="teacher-brand-icon">E</span>
            <span>EDUVENTA</span>
        </a>

        <small>Espace enseignant</small>
    </div>

    <nav class="teacher-navigation">

        <p class="teacher-nav-label">PRINCIPAL</p>

        <a href="<?= e(url('teacher/dashboard.php')) ?>"
           class="<?= $activePage === 'dashboard' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">⌂</span>
            <span>Tableau de bord</span>
        </a>

        <a href="<?= e(url('teacher/profile.php')) ?>"
           class="<?= $activePage === 'profile' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">◉</span>
            <span>Mon profil</span>
        </a>

        <p class="teacher-nav-label">PÉDAGOGIE</p>

        <a href="<?= e(url('teacher/courses/index.php')) ?>"
           class="<?= $activePage === 'courses' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">▤</span>
            <span>Mes cours</span>
        </a>

        <a href="<?= e(url('teacher/lessons/index.php')) ?>"
           class="<?= $activePage === 'lessons' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">▣</span>
            <span>Leçons</span>
        </a>

        <a href="<?= e(url('teacher/students/index.php')) ?>"
           class="<?= $activePage === 'students' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">♧</span>
            <span>Mes étudiants</span>
        </a>

        <p class="teacher-nav-label">ÉVALUATION</p>

        <a href="<?= e(url('teacher/assignments/index.php')) ?>"
           class="<?= $activePage === 'assignments' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">☷</span>
            <span>Devoirs</span>
        </a>

        <a href="<?= e(url('teacher/assignments/to_correct.php')) ?>"
           class="<?= $activePage === 'to_correct' ? 'active' : '' ?>">

            <span class="teacher-nav-icon">✎</span>
            <span>Copies à corriger</span>

            <?php if ($pendingCorrections > 0): ?>
                <span class="teacher-notification-badge">
                    <?= $pendingCorrections > 99 ? '99+' : $pendingCorrections ?>
                </span>
            <?php endif; ?>

        </a>

        <a href="<?= e(url('teacher/quizzes/index.php')) ?>"
           class="<?= $activePage === 'quizzes' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">✓</span>
            <span>Quiz et évaluations</span>
        </a>

        <p class="teacher-nav-label">COMMUNICATION</p>

        <a href="<?= e(url('teacher/announcements/index.php')) ?>"
           class="<?= $activePage === 'announcements' ? 'active' : '' ?>">
            <span class="teacher-nav-icon">◈</span>
            <span>Annonces</span>
        </a>

        <a href="<?= e(url('teacher/notifications/index.php')) ?>"
           class="<?= $activePage === 'notifications' ? 'active' : '' ?>">

            <span class="teacher-nav-icon">♧</span>
            <span>Notifications</span>

            <?php if (!empty($unreadNotifications)): ?>
                <span class="teacher-notification-badge">
                    <?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?>
                </span>
            <?php endif; ?>

        </a>

        <a href="<?= e(url('teacher/messages/index.php')) ?>"
           class="<?= $activePage === 'messages' ? 'active' : '' ?>">

            <span class="teacher-nav-icon">✉</span>
            <span>Messages</span>

            <?php if ($unreadMessages > 0): ?>
                <span class="message-unread-badge">
                    <?= $unreadMessages > 99 ? '99+' : $unreadMessages ?>
                </span>
            <?php endif; ?>

        </a>

    </nav>

    <div class="teacher-sidebar-footer">

        <div class="teacher-sidebar-profile">

            <div class="teacher-avatar teacher-sidebar-avatar">

                <?php if ($teacherPhoto !== ''): ?>

                    <img
                        src="<?= e(url($teacherPhoto)) ?>"
                        alt="Photo de profil"
                    >

                <?php else: ?>

                    <?= e($teacherInitial) ?>

                <?php endif; ?>

            </div>

            <div class="teacher-sidebar-profile-info">
                <strong><?= e($teacherName) ?></strong>
                <span>Enseignant</span>
            </div>

        </div>

        <a href="<?= e(url('auth/logout.php')) ?>"
           class="teacher-sidebar-logout">

            <span class="teacher-logout-icon"></span>
            <span>Se déconnecter</span>

        </a>

    </div>

</aside>
