
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Quiz et évaluations';
$activePage = 'quizzes';

$stmt = $pdo->prepare("
    SELECT
        q.id,
        q.title,
        q.description,
        q.duration_minutes,
        q.passing_score,
        q.max_attempts,
        q.created_at,
        c.title AS course_title,

        (
            SELECT COUNT(*)
            FROM quiz_questions qq
            WHERE qq.quiz_id = q.id
        ) AS questions_count,

        (
            SELECT COUNT(*)
            FROM quiz_attempts qa
            WHERE qa.quiz_id = q.id
              AND qa.student_id = ?
        ) AS attempts_count,

        (
            SELECT qa.status
            FROM quiz_attempts qa
            WHERE qa.quiz_id = q.id
              AND qa.student_id = ?
            ORDER BY qa.started_at DESC
            LIMIT 1
        ) AS last_attempt_status

    FROM quizzes q

    INNER JOIN courses c
        ON c.id = q.course_id

    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')

    WHERE q.status = 'published'

    ORDER BY q.created_at DESC
");

$stmt->execute([$studentId, $studentId, $studentId]);

$quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Quiz et évaluations</h2>
        <p>
            Évaluez vos connaissances et consultez vos résultats.
        </p>
    </div>

</div>

<section class="student-catalog-section">

    <div class="student-section-heading">

        <div>
            <h2>Quiz disponibles</h2>
            <p>Les évaluations de vos formations.</p>
        </div>

        <span class="student-result-count">
            <?= count($quizzes) ?> quiz
        </span>

    </div>

    <?php if (!$quizzes): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-clipboard-question"></i>

            <h3>Aucun quiz disponible</h3>

            <p>
                Les quiz publiés par vos enseignants apparaîtront ici.
            </p>

        </div>

    <?php else: ?>

        <div class="student-quiz-grid">

            <?php foreach ($quizzes as $quiz): ?>

                <?php

                $attempts = (int) $quiz['attempts_count'];
                $maxAttempts = (int) $quiz['max_attempts'];

                $remaining = max(0, $maxAttempts - $attempts);

                $hasActiveAttempt =
                    $quiz['last_attempt_status'] === 'in_progress';

                $canStart = $hasActiveAttempt || $remaining > 0;

                ?>

                <article class="student-quiz-card">

                    <div class="student-quiz-card-icon">
                        <i class="fa-solid fa-clipboard-question"></i>
                    </div>

                    <div class="student-quiz-card-content">

                        <span class="student-quiz-course">
                            <?= e($quiz['course_title']) ?>
                        </span>

                        <h3><?= e($quiz['title']) ?></h3>

                        <p>
                            <?= e(
                                $quiz['description']
                                ?: 'Évaluez vos connaissances avec ce quiz.'
                            ) ?>
                        </p>

                        <div class="student-quiz-meta">

                            <span>
                                <i class="fa-solid fa-circle-question"></i>
                                <?= (int) $quiz['questions_count'] ?> question(s)
                            </span>

                            <span>
                                <i class="fa-solid fa-clock"></i>

                                <?= $quiz['duration_minutes']
                                    ? (int) $quiz['duration_minutes'] . ' min'
                                    : 'Sans limite de temps' ?>

                            </span>

                            <span>
                                <i class="fa-solid fa-repeat"></i>
                                <?= $attempts ?>/<?= $maxAttempts ?> tentative(s)
                            </span>

                        </div>

                        <div class="student-quiz-footer">

                            <span>
                                Réussite :
                                <strong><?= e($quiz['passing_score']) ?> points</strong>
                            </span>

                            <?php if ($canStart): ?>

                                <a
                                    href="<?= e(url('student/quizzes/take.php?id=' . (int) $quiz['id'])) ?>"
                                    class="teacher-btn teacher-btn-primary"
                                >

                                    <?= $hasActiveAttempt ? 'Reprendre le quiz' : 'Commencer' ?>

                                    <i class="fa-solid fa-arrow-right"></i>

                                </a>

                            <?php else: ?>

                                <a
                                    href="<?= e(url('student/quizzes/results.php?id=' . (int) $quiz['id'])) ?>"
                                    class="teacher-btn teacher-btn-secondary"
                                >
                                    Voir mes résultats
                                </a>

                            <?php endif; ?>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
