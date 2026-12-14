
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Ma progression';
$activePage = 'progress';

/*
|--------------------------------------------------------------------------
| Progression par formation
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        e.id AS enrollment_id,
        e.status AS enrollment_status,
        e.enrolled_at,
        e.completed_at,
        c.id AS course_id,
        c.title AS course_title,
        c.cover_image,

        COUNT(l.id) AS total_lessons,

        SUM(
            CASE
                WHEN lp.is_completed = 1 THEN 1
                ELSE 0
            END
        ) AS completed_lessons

    FROM enrollments e

    INNER JOIN courses c
        ON c.id = e.course_id

    LEFT JOIN course_sections cs
        ON cs.course_id = c.id

    LEFT JOIN lessons l
        ON l.section_id = cs.id
       AND l.status = 'published'

    LEFT JOIN lesson_progress lp
        ON lp.lesson_id = l.id
       AND lp.enrollment_id = e.id

    WHERE e.student_id = ?
      AND e.status IN ('active', 'completed')

    GROUP BY
        e.id,
        e.status,
        e.enrolled_at,
        e.completed_at,
        c.id,
        c.title,
        c.cover_image

    ORDER BY e.enrolled_at DESC
");

$stmt->execute([$studentId]);

$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques générales
|--------------------------------------------------------------------------
*/

$totalCourses = count($courses);
$completedCourses = 0;
$totalLessons = 0;
$completedLessons = 0;

foreach ($courses as $course) {

    $totalLessons += (int) $course['total_lessons'];
    $completedLessons += (int) $course['completed_lessons'];

    if ($course['enrollment_status'] === 'completed') {
        $completedCourses++;
    }
}

$activeCourses = $totalCourses - $completedCourses;

$overallProgress = $totalLessons > 0
    ? (int) round(($completedLessons / $totalLessons) * 100)
    : 0;

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Ma progression</h2>
        <p>
            Suivez votre évolution et votre avancement dans chaque formation.
        </p>
    </div>

</div>

<section class="student-stats-grid">

    <article class="student-stat-card">

        <div class="student-stat-icon purple">
            <i class="fa-solid fa-book-open"></i>
        </div>

        <div>
            <span>Formations suivies</span>
            <strong><?= $totalCourses ?></strong>
            <small>Toutes vos inscriptions</small>
        </div>

    </article>

    <article class="student-stat-card">

        <div class="student-stat-icon green">
            <i class="fa-solid fa-circle-check"></i>
        </div>

        <div>
            <span>Formations terminées</span>
            <strong><?= $completedCourses ?></strong>
            <small>Objectifs atteints</small>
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
            <small>Sur toutes vos formations</small>
        </div>

    </article>

</section>

<!-- Progression globale -->
<section class="student-dashboard-panel student-overall-progress">

    <div class="student-section-heading">

        <div>
            <h2>Votre avancement général</h2>
            <p>La progression de l'ensemble de vos formations.</p>
        </div>

        <strong><?= $overallProgress ?>%</strong>

    </div>

    <div class="learning-progress student-progress-large">
        <span style="width: <?= $overallProgress ?>%"></span>
    </div>

    <div class="student-progress-caption">
        <span><?= $completedLessons ?> leçons terminées</span>
        <span><?= max(0, $totalLessons - $completedLessons) ?> restantes</span>
    </div>

</section>

<!-- Progression par formation -->
<section class="student-catalog-section">

    <div class="student-section-heading">

        <div>
            <h2>Progression par formation</h2>
            <p>Consultez votre avancement individuel.</p>
        </div>

    </div>

    <?php if (!$courses): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-chart-line"></i>

            <h3>Aucune progression disponible</h3>

            <p>Inscrivez-vous à une formation pour commencer.</p>

            <a
                href="<?= e(url('student/courses/index.php')) ?>"
                class="teacher-btn teacher-btn-primary"
            >
                Découvrir les formations
            </a>

        </div>

    <?php else: ?>

        <div class="student-progress-course-list">

            <?php foreach ($courses as $course): ?>

                <?php

                $courseTotal = (int) $course['total_lessons'];
                $courseCompleted = (int) $course['completed_lessons'];

                $courseProgress = $courseTotal > 0
                    ? (int) round(
                        ($courseCompleted / $courseTotal) * 100
                    )
                    : 0;

                ?>

                <article class="student-progress-course-card">

                    <div class="student-progress-course-image">

                        <?php if (!empty($course['cover_image'])): ?>

                            <img
                                src="<?= e(url($course['cover_image'])) ?>"
                                alt="<?= e($course['course_title']) ?>"
                            >

                        <?php else: ?>

                            <i class="fa-solid fa-book-open"></i>

                        <?php endif; ?>

                    </div>

                    <div class="student-progress-course-content">

                        <div class="student-progress-course-heading">

                            <h3><?= e($course['course_title']) ?></h3>

                            <span class="<?= $course['enrollment_status'] === 'completed' ? 'completed' : 'active' ?>">

                                <?= $course['enrollment_status'] === 'completed'
                                    ? 'Terminée'
                                    : 'En cours' ?>

                            </span>

                        </div>

                        <div class="student-course-progress-info">

                            <span>
                                <?= $courseCompleted ?> /
                                <?= $courseTotal ?> leçons terminées
                            </span>

                            <strong><?= $courseProgress ?>%</strong>

                        </div>

                        <div class="learning-progress">
                            <span style="width: <?= $courseProgress ?>%"></span>
                        </div>

                        <div class="student-progress-course-footer">

                            <small>
                                Inscription :
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($course['enrolled_at'])
                                )) ?>
                            </small>

                            <a
                                href="<?= e(url('student/courses/learn.php?id=' . (int) $course['course_id'])) ?>"
                                class="student-course-action"
                            >
                                Continuer
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
