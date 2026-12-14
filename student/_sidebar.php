
<?php

$activePage = $activePage ?? '';

/*
|--------------------------------------------------------------------------
| Récupérer les informations de l'étudiant connecté
|--------------------------------------------------------------------------
*/

$sidebarUser = current_user();

$student = [];

if ($sidebarUser && !empty($sidebarUser['id'])) {

    $stmt = auth_db()->prepare("
        SELECT
            id,
            first_name,
            last_name,
            profile_photo
        FROM users
        WHERE id = ?
          AND role = 'student'
        LIMIT 1
    ");

    $stmt->execute([(int) $sidebarUser['id']]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

$studentName = trim(
    ($student['first_name'] ?? '') . ' ' .
    ($student['last_name'] ?? '')
);

if ($studentName === '') {
    $studentName = 'Étudiant';
}

$studentInitial = strtoupper(
    substr($student['first_name'] ?? 'E', 0, 1)
);

$studentPhoto = $student['profile_photo'] ?? '';


/*
|--------------------------------------------------------------------------
| Nombre de messages non lus
|--------------------------------------------------------------------------
*/

$unreadMessages = 0;

if (!empty($sidebarUser['id'])) {

    $stmt = auth_db()->prepare("
        SELECT COUNT(*)
        FROM messages
        WHERE receiver_id = ?
          AND is_read = 0
    ");

    $stmt->execute([(int) $sidebarUser['id']]);

    $unreadMessages = (int) $stmt->fetchColumn();
}


/*
|--------------------------------------------------------------------------
| Nombre de nouvelles annonces non consultées
|--------------------------------------------------------------------------
*/

$unreadAnnouncements = 0;

if (!empty($sidebarUser['id'])) {

    $stmt = auth_db()->prepare("
        SELECT COUNT(DISTINCT ca.id)
        FROM course_announcements ca

        INNER JOIN enrollments e
            ON e.course_id = ca.course_id
           AND e.student_id = ?
           AND e.status IN ('active', 'completed')

        LEFT JOIN student_announcement_reads sar
            ON sar.announcement_id = ca.id
           AND sar.student_id = ?

        WHERE sar.announcement_id IS NULL
    ");

    $stmt->execute([
        (int) $sidebarUser['id'],
        (int) $sidebarUser['id']
    ]);

    $unreadAnnouncements = (int) $stmt->fetchColumn();
}


/*
|--------------------------------------------------------------------------
| Nombre de notifications non lues
|--------------------------------------------------------------------------
*/

$unreadNotifications = 0;

if (!empty($sidebarUser['id'])) {

    $stmt = auth_db()->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ?
          AND is_read = 0
    ");

    $stmt->execute([(int) $sidebarUser['id']]);

    $unreadNotifications = (int) $stmt->fetchColumn();
}

?>

<aside class="teacher-sidebar">

    <!-- Logo fixe -->

    <div class="teacher-sidebar-brand">

        <a href="<?= e(url('student/dashboard.php')) ?>">

            <span class="teacher-brand-icon">E</span>

            <span>EDUVENTA</span>

        </a>

        <small>Espace étudiant</small>

    </div>


    <!-- Navigation défilante -->

    <nav class="teacher-navigation">

        <p class="teacher-nav-label">PRINCIPAL</p>


        <a
            href="<?= e(url('student/dashboard.php')) ?>"
            class="<?= $activePage === 'dashboard' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">⌂</span>

            <span>Tableau de bord</span>

        </a>


        <a
            href="<?= e(url('student/profile.php')) ?>"
            class="<?= $activePage === 'profile' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">◉</span>

            <span>Mon profil</span>

        </a>


        <p class="teacher-nav-label">APPRENTISSAGE</p>


        <a
            href="<?= e(url('student/courses/index.php')) ?>"
            class="<?= $activePage === 'courses' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">▤</span>

            <span>Mes formations</span>

        </a>


        <a
            href="<?= e(url('student/assignments/index.php')) ?>"
            class="<?= $activePage === 'assignments' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">☷</span>

            <span>Mes devoirs</span>

        </a>


        <a
            href="<?= e(url('student/quizzes/index.php')) ?>"
            class="<?= $activePage === 'quizzes' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">✓</span>

            <span>Quiz et évaluations</span>

        </a>


        <a
            href="<?= e(url('student/progress/index.php')) ?>"
            class="<?= $activePage === 'progress' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">▥</span>

            <span>Ma progression</span>

        </a>


        <a
            href="<?= e(url('student/certificates/index.php')) ?>"
            class="<?= $activePage === 'certificates' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">♧</span>

            <span>Mes certificats</span>

        </a>


        <a
            href="<?= e(url('student/ai/index.php')) ?>"
            class="<?= $activePage === 'ai' ? 'active' : '' ?>"
        >
            <span class="teacher-nav-icon"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
            <span>EDUVENTA AI</span>
            <span class="ai-sidebar-tag">AI</span>
        </a>


        <p class="teacher-nav-label">COMMUNICATION</p>


        <!-- Annonces avec compteur -->

        <a
            href="<?= e(url('student/announcements/index.php')) ?>"
            class="<?= $activePage === 'announcements' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">◈</span>

            <span>Annonces</span>

            <?php if ($unreadAnnouncements > 0): ?>

                <span class="message-unread-badge">
                    <?= $unreadAnnouncements > 99
                        ? '99+'
                        : $unreadAnnouncements ?>
                </span>

            <?php endif; ?>

        </a>


        <!-- Notifications avec compteur -->

        <a
            href="<?= e(url('student/notifications/index.php')) ?>"
            class="<?= $activePage === 'notifications' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">♧</span>

            <span>Notifications</span>

            <?php if ($unreadNotifications > 0): ?>

                <span class="message-unread-badge">
                    <?= $unreadNotifications > 99
                        ? '99+'
                        : $unreadNotifications ?>
                </span>

            <?php endif; ?>

        </a>


        <!-- Messages avec compteur -->

        <a
            href="<?= e(url('student/messages/index.php')) ?>"
            class="<?= $activePage === 'messages' ? 'active' : '' ?>"
        >

            <span class="teacher-nav-icon">✉</span>

            <span>Messages</span>

            <?php if ($unreadMessages > 0): ?>

                <span class="message-unread-badge">
                    <?= $unreadMessages > 99
                        ? '99+'
                        : $unreadMessages ?>
                </span>

            <?php endif; ?>

        </a>

    </nav>


    <!-- Footer fixe -->

    <div class="teacher-sidebar-footer">

        <div class="teacher-sidebar-profile">

            <div class="teacher-avatar teacher-sidebar-avatar">

                <?php if ($studentPhoto !== ''): ?>

                    <img
                        src="<?= e(url($studentPhoto)) ?>"
                        alt="Photo de profil"
                    >

                <?php else: ?>

                    <?= e($studentInitial) ?>

                <?php endif; ?>

            </div>


            <div class="teacher-sidebar-profile-info">

                <strong><?= e($studentName) ?></strong>

                <span>Étudiant</span>

            </div>

        </div>


        <a
            href="<?= e(url('auth/logout.php')) ?>"
            class="teacher-sidebar-logout"
        >

            <span class="teacher-logout-icon"></span>

            <span>Se déconnecter</span>

        </a>

    </div>

</aside>
