
<?php

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();

$student = current_user();
$studentId = (int) $student['id'];

$pageTitle = 'Tableau de bord';
$activePage = 'dashboard';
$aiCsrfToken = auth_csrf_token();

/*
|--------------------------------------------------------------------------
| Informations de l'étudiant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, first_name, last_name, email, profile_photo
    FROM users
    WHERE id = ? AND role = 'student'
    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    auth_redirect('auth/logout.php');
}

$studentName = trim(
    $student['first_name'] . ' ' . $student['last_name']
);

$studentInitial = strtoupper(
    substr($student['first_name'], 0, 1)
);

/*
|--------------------------------------------------------------------------
| Statistiques des inscriptions
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_courses,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END)
            AS active_courses,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END)
            AS completed_courses
    FROM enrollments
    WHERE student_id = ?
      AND status IN ('active', 'completed')
");

$stmt->execute([$studentId]);

$enrollmentStats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalCourses = (int) ($enrollmentStats['total_courses'] ?? 0);
$activeCourses = (int) ($enrollmentStats['active_courses'] ?? 0);
$completedCourses = (int) ($enrollmentStats['completed_courses'] ?? 0);

/*
|--------------------------------------------------------------------------
| Progression globale
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(l.id) AS total_lessons,
        SUM(
            CASE
                WHEN lp.is_completed = 1 THEN 1
                ELSE 0
            END
        ) AS completed_lessons
    FROM enrollments e
    INNER JOIN course_sections cs
        ON cs.course_id = e.course_id
    INNER JOIN lessons l
        ON l.section_id = cs.id
    LEFT JOIN lesson_progress lp
        ON lp.lesson_id = l.id
       AND lp.enrollment_id = e.id
    WHERE e.student_id = ?
      AND e.status IN ('active', 'completed')
      AND l.status = 'published'
");

$stmt->execute([$studentId]);

$progressStats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalLessons = (int) ($progressStats['total_lessons'] ?? 0);
$completedLessons = (int) ($progressStats['completed_lessons'] ?? 0);

$overallProgress = $totalLessons > 0
    ? (int) round(($completedLessons / $totalLessons) * 100)
    : 0;

/*
|--------------------------------------------------------------------------
| Devoirs à venir
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        a.id,
        a.title,
        a.due_at,
        a.max_score,
        c.title AS course_title
    FROM assignments a
    INNER JOIN courses c
        ON c.id = a.course_id
    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
    WHERE a.status = 'published'
      AND (
          a.due_at IS NULL
          OR a.due_at >= NOW()
      )
    ORDER BY
        CASE
            WHEN a.due_at IS NULL THEN 1
            ELSE 0
        END,
        a.due_at ASC
    LIMIT 5
");

$stmt->execute([$studentId]);

$upcomingAssignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Quiz disponibles
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        q.id,
        q.title,
        q.description,
        q.duration_minutes,
        q.max_attempts,
        c.title AS course_title,
        (
            SELECT COUNT(*)
            FROM quiz_attempts qa
            WHERE qa.quiz_id = q.id
              AND qa.student_id = ?
        ) AS attempts_count
    FROM quizzes q
    INNER JOIN courses c
        ON c.id = q.course_id
    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
    WHERE q.status = 'published'
    ORDER BY q.created_at DESC
    LIMIT 5
");

$stmt->execute([$studentId, $studentId]);

$availableQuizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Dernières annonces
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        ca.id,
        ca.title,
        ca.content,
        ca.created_at,
        c.title AS course_title,
        u.first_name,
        u.last_name
    FROM course_announcements ca
    INNER JOIN courses c
        ON c.id = ca.course_id
    INNER JOIN users u
        ON u.id = ca.author_id
    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
    ORDER BY ca.created_at DESC
    LIMIT 4
");

$stmt->execute([$studentId]);

$recentAnnouncements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Messages non lus
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM messages
    WHERE receiver_id = ?
      AND is_read = 0
");

$stmt->execute([$studentId]);

$unreadMessages = (int) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| Dernières formations suivies
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        c.id,
        c.title,
        c.short_description,
        c.cover_image,
        c.level,
        e.id AS enrollment_id,
        e.status AS enrollment_status,
        e.enrolled_at,

        (
            SELECT COUNT(*)
            FROM lessons l
            INNER JOIN course_sections cs
                ON cs.id = l.section_id
            WHERE cs.course_id = c.id
              AND l.status = 'published'
        ) AS total_lessons,

        (
            SELECT COUNT(*)
            FROM lesson_progress lp
            INNER JOIN lessons l
                ON l.id = lp.lesson_id
            INNER JOIN course_sections cs
                ON cs.id = l.section_id
            WHERE cs.course_id = c.id
              AND lp.enrollment_id = e.id
              AND lp.is_completed = 1
              AND l.status = 'published'
        ) AS completed_lessons

    FROM enrollments e
    INNER JOIN courses c
        ON c.id = e.course_id
    WHERE e.student_id = ?
      AND e.status IN ('active', 'completed')
    ORDER BY e.enrolled_at DESC
    LIMIT 4
");

$stmt->execute([$studentId]);

$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Niveaux des formations
|--------------------------------------------------------------------------
*/

$levelLabels = [
    'beginner' => 'Débutant',
    'intermediate' => 'Intermédiaire',
    'advanced' => 'Avancé',
    'all_levels' => 'Tous niveaux'
];

?>

<?php require __DIR__ . '/_header.php'; ?>

<!-- Bienvenue -->
<section class="student-hero">

    <div class="student-hero-content">

        <span class="student-hero-label">
            <i class="fa-solid fa-graduation-cap"></i>
            Votre espace d'apprentissage
        </span>

        <h1>
            Bonjour <?= e($student['first_name']) ?> !
        </h1>

        <p>
            Continuez votre apprentissage, progressez à votre rythme
            et atteignez vos objectifs.
        </p>

        <a href="<?= e(url('student/courses/index.php')) ?>"
           class="btn btn-primary">

            <i class="fa-solid fa-book-open"></i>
            Découvrir mes formations

        </a>

    </div>

    <div class="student-hero-decoration">
        <i class="fa-solid fa-graduation-cap"></i>
    </div>

</section>

<!-- Statistiques -->
<section class="student-stats-grid">

    <article class="student-stat-card">

        <div class="student-stat-icon purple">
            <i class="fa-solid fa-book-open"></i>
        </div>

        <div>
            <span>Mes formations</span>
            <strong><?= $totalCourses ?></strong>
            <small><?= $activeCourses ?> en cours</small>
        </div>

    </article>

    <article class="student-stat-card">

        <div class="student-stat-icon green">
            <i class="fa-solid fa-circle-check"></i>
        </div>

        <div>
            <span>Formations terminées</span>
            <strong><?= $completedCourses ?></strong>
            <small>Formations complétées</small>
        </div>

    </article>

    <article class="student-stat-card">

        <div class="student-stat-icon blue">
            <i class="fa-solid fa-list-check"></i>
        </div>

        <div>
            <span>Leçons terminées</span>
            <strong><?= $completedLessons ?></strong>
            <small>Sur <?= $totalLessons ?> leçons</small>
        </div>

    </article>

    <article class="student-stat-card">

        <div class="student-stat-icon orange">
            <i class="fa-solid fa-chart-line"></i>
        </div>

        <div>
            <span>Progression globale</span>
            <strong><?= $overallProgress ?>%</strong>
            <small>Sur vos formations</small>
        </div>

    </article>

</section>

<!-- Progression générale -->
<section class="student-dashboard-panel student-overall-progress">

    <div class="student-section-heading">

        <div>
            <h2>Ma progression</h2>
            <p>
                Votre avancement dans l'ensemble de vos formations.
            </p>
        </div>

        <strong><?= $overallProgress ?>%</strong>

    </div>

    <div class="learning-progress student-progress-large">
        <span style="width: <?= $overallProgress ?>%"></span>
    </div>

    <div class="student-progress-caption">

        <span><?= $completedLessons ?> leçons terminées</span>

        <span>
            <?= max(0, $totalLessons - $completedLessons) ?>
            restantes
        </span>

    </div>

</section>

<!-- Mes formations -->
<section class="student-dashboard-section">

    <div class="student-section-heading">

        <div>
            <h2>Reprendre mon apprentissage</h2>
            <p>
                Retrouvez rapidement les formations auxquelles
                vous êtes inscrit.
            </p>
        </div>

        <a href="<?= e(url('student/courses/index.php')) ?>"
           class="student-view-all">

            Voir tout
            <i class="fa-solid fa-arrow-right"></i>

        </a>

    </div>

    <?php if (!$myCourses): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-book-open"></i>

            <h3>Vous n'avez pas encore de formation</h3>

            <p>
                Découvrez le catalogue et inscrivez-vous
                à une formation.
            </p>

            <a href="<?= e(url('student/courses/index.php')) ?>"
               class="btn btn-primary">

                Découvrir les formations

            </a>

        </div>

    <?php else: ?>

        <div class="student-course-grid">

            <?php foreach ($myCourses as $course): ?>

                <?php

                $courseTotal = (int) $course['total_lessons'];
                $courseCompleted = (int) $course['completed_lessons'];

                $courseProgress = $courseTotal > 0
                    ? (int) round(
                        ($courseCompleted / $courseTotal) * 100
                    )
                    : 0;

                ?>

                <article class="student-course-card">

                    <a href="<?= e(url(
                        'student/courses/details.php?id=' .
                        (int) $course['id']
                    )) ?>"
                       class="student-course-image">

                        <?php if (!empty($course['cover_image'])): ?>

                            <img
                                src="<?= e(url($course['cover_image'])) ?>"
                                alt="<?= e($course['title']) ?>"
                            >

                        <?php else: ?>

                            <div class="student-course-placeholder">
                                <i class="fa-solid fa-book-open"></i>
                            </div>

                        <?php endif; ?>

                    </a>

                    <div class="student-course-body">

                        <div class="student-course-meta">

                            <span>
                                <?= e(
                                    $levelLabels[$course['level']]
                                    ?? $course['level']
                                ) ?>
                            </span>

                            <?php if (
                                $course['enrollment_status'] === 'completed'
                            ): ?>

                                <span class="student-course-completed">
                                    Terminée
                                </span>

                            <?php endif; ?>

                        </div>

                        <h3><?= e($course['title']) ?></h3>

                        <p>
                            <?= e(
                                $course['short_description']
                                ?: 'Continuez cette formation pour développer vos compétences.'
                            ) ?>
                        </p>

                        <div class="student-course-progress-info">

                            <span>Progression</span>

                            <strong><?= $courseProgress ?>%</strong>

                        </div>

                        <div class="learning-progress">
                            <span style="width: <?= $courseProgress ?>%"></span>
                        </div>

                        <a href="<?= e(url(
                            'student/courses/details.php?id=' .
                            (int) $course['id']
                        )) ?>"
                           class="student-course-action">

                            Voir la formation

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<!-- Devoirs et quiz -->
<div class="student-dashboard-columns">

    <!-- Devoirs -->
    <section class="student-dashboard-panel">

        <div class="student-section-heading">

            <div>
                <h2>Devoirs à venir</h2>
                <p>Les prochaines échéances de vos formations.</p>
            </div>

            <a href="<?= e(url('student/assignments/index.php')) ?>"
               class="student-view-all">

                Tout voir

            </a>

        </div>

        <?php if (!$upcomingAssignments): ?>

            <div class="student-small-empty">

                <i class="fa-regular fa-calendar-check"></i>

                <p>Aucun devoir à venir.</p>

            </div>

        <?php else: ?>

            <div class="student-dashboard-list">

                <?php foreach ($upcomingAssignments as $assignment): ?>

                    <a href="<?= e(url(
                        'student/assignments/details.php?id=' .
                        (int) $assignment['id']
                    )) ?>"
                       class="student-dashboard-list-item">

                        <span class="student-list-icon assignment">
                            <i class="fa-solid fa-file-lines"></i>
                        </span>

                        <span class="student-list-content">

                            <strong>
                                <?= e($assignment['title']) ?>
                            </strong>

                            <small>
                                <?= e($assignment['course_title']) ?>
                            </small>

                            <small>

                                <?php if ($assignment['due_at']): ?>

                                    Échéance :
                                    <?= e(date(
                                        'd/m/Y à H:i',
                                        strtotime($assignment['due_at'])
                                    )) ?>

                                <?php else: ?>

                                    Sans date limite

                                <?php endif; ?>

                            </small>

                        </span>

                        <i class="fa-solid fa-chevron-right student-list-arrow"></i>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <!-- Quiz -->
    <section class="student-dashboard-panel">

        <div class="student-section-heading">

            <div>
                <h2>Quiz disponibles</h2>
                <p>Testez vos connaissances.</p>
            </div>

            <a href="<?= e(url('student/quizzes/index.php')) ?>"
               class="student-view-all">

                Tout voir

            </a>

        </div>

        <?php if (!$availableQuizzes): ?>

            <div class="student-small-empty">

                <i class="fa-solid fa-clipboard-question"></i>

                <p>Aucun quiz disponible pour le moment.</p>

            </div>

        <?php else: ?>

            <div class="student-dashboard-list">

                <?php foreach ($availableQuizzes as $quiz): ?>

                    <a href="<?= e(url(
                        'student/quizzes/take.php?id=' .
                        (int) $quiz['id']
                    )) ?>"
                       class="student-dashboard-list-item">

                        <span class="student-list-icon quiz">
                            <i class="fa-solid fa-clipboard-question"></i>
                        </span>

                        <span class="student-list-content">

                            <strong><?= e($quiz['title']) ?></strong>

                            <small>
                                <?= e($quiz['course_title']) ?>
                            </small>

                            <small>

                                <?= (int) $quiz['duration_minutes'] ?>
                                minutes

                                ·

                                <?= (int) $quiz['attempts_count'] ?>
                                /
                                <?= (int) $quiz['max_attempts'] ?>
                                tentative(s)

                            </small>

                        </span>

                        <i class="fa-solid fa-chevron-right student-list-arrow"></i>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

<!-- Annonces -->
<section class="student-dashboard-panel student-announcements-panel">

    <div class="student-section-heading">

        <div>
            <h2>Dernières annonces</h2>
            <p>
                Les informations publiées par vos enseignants.
            </p>
        </div>

        <a href="<?= e(url('student/announcements/index.php')) ?>"
           class="student-view-all">

            Toutes les annonces

        </a>

    </div>

    <?php if (!$recentAnnouncements): ?>

        <div class="student-small-empty">

            <i class="fa-regular fa-bell"></i>

            <p>Aucune annonce pour le moment.</p>

        </div>

    <?php else: ?>

        <div class="student-announcements-list">

            <?php foreach ($recentAnnouncements as $announcement): ?>

                <article class="student-announcement-item">

                    <span class="student-announcement-icon">
                        <i class="fa-solid fa-bullhorn"></i>
                    </span>

                    <div>

                        <h3><?= e($announcement['title']) ?></h3>

                        <p>
                            <?= e(mb_strimwidth(
                                $announcement['content'],
                                0,
                                180,
                                '...'
                            )) ?>
                        </p>

                        <div class="student-announcement-meta">

                            <span>
                                <?= e($announcement['course_title']) ?>
                            </span>

                            <span>
                                <?= e(
                                    $announcement['first_name'] . ' ' .
                                    $announcement['last_name']
                                ) ?>
                            </span>

                            <span>
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($announcement['created_at'])
                                )) ?>
                            </span>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<!-- EDUVENTA AI : assistant flottant du tableau de bord -->
<link rel="stylesheet" href="<?= e(url('assets/css/ai-widget.css')) ?>">

<div class="eduventa-ai-widget" id="eduventaAiWidget"
     data-chat-url="<?= e(url('student/ai/chat.php')) ?>"
     data-conversations-url="<?= e(url('student/ai/conversations.php')) ?>"
     data-csrf="<?= e($aiCsrfToken) ?>">

    <section class="eduventa-ai-window" id="eduventaAiWindow" aria-hidden="true">
        <header class="eduventa-ai-window-header">
            <div class="eduventa-ai-window-brand">
                <span class="eduventa-ai-window-avatar"><i class="fa-solid fa-robot"></i></span>
                <span><strong>EDUVENTA AI</strong><small><i></i> Assistant pédagogique</small></span>
            </div>
            <div class="eduventa-ai-window-actions">
                <a href="<?= e(url('student/ai/index.php')) ?>" title="Ouvrir la page complète" aria-label="Ouvrir la page complète"><i class="fa-solid fa-up-right-from-square"></i></a>
                <button type="button" id="eduventaAiClose" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </header>
        <div class="eduventa-ai-window-messages" id="eduventaAiWidgetMessages">
            <div class="eduventa-ai-welcome"><span><i class="fa-solid fa-sparkles"></i></span><strong>Bonjour ! 👋</strong><p>Je suis EDUVENTA AI. Pose-moi une question sur tes cours, demande une explication ou de l'aide pour réviser.</p></div>
        </div>
        <div class="eduventa-ai-widget-status" id="eduventaAiWidgetStatus" aria-live="polite"></div>
        <form class="eduventa-ai-widget-form" id="eduventaAiWidgetForm">
            <textarea id="eduventaAiWidgetInput" rows="1" maxlength="2000" placeholder="Écris ta question..." aria-label="Ton message" required></textarea>
            <button type="submit" id="eduventaAiWidgetSend" aria-label="Envoyer"><i class="fa-solid fa-paper-plane"></i></button>
        </form>
        <div class="eduventa-ai-widget-footnote">Les réponses peuvent nécessiter une vérification.</div>
    </section>

    <button type="button" class="eduventa-ai-launcher" id="eduventaAiLauncher" aria-expanded="false" aria-controls="eduventaAiWindow">
        <span class="eduventa-ai-launcher-icon"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
        <span>Ask EDUVENTA AI</span>
    </button>
</div>
<script src="<?= e(url('assets/js/ai-widget.js')) ?>"></script>

<?php require __DIR__ . '/_footer.php'; ?>
