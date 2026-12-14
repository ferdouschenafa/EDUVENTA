
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Résultats des quiz';
$activePage = 'quizzes';

$quizId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$quizId) {
    auth_redirect('student/quizzes/index.php');
}

/*
|--------------------------------------------------------------------------
| Vérifier que le quiz appartient à une formation suivie
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        q.id,
        q.title,
        q.description,
        q.passing_score,
        q.max_attempts,
        c.title AS course_title
    FROM quizzes q
    INNER JOIN courses c
        ON c.id = q.course_id
    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
    WHERE q.id = ?
    LIMIT 1
");

$stmt->execute([$studentId, $quizId]);

$quiz = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    auth_flash('error', 'Quiz introuvable ou accès non autorisé.');
    auth_redirect('student/quizzes/index.php');
}

/*
|--------------------------------------------------------------------------
| Historique des tentatives
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM quiz_attempts
    WHERE quiz_id = ?
      AND student_id = ?
    ORDER BY started_at DESC
");

$stmt->execute([$quizId, $studentId]);

$attempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$totalAttempts = count($attempts);
$gradedAttempts = 0;
$bestScore = null;

foreach ($attempts as $attempt) {

    if ($attempt['status'] === 'graded') {

        $gradedAttempts++;

        if ($attempt['score'] !== null) {

            $score = (float) $attempt['score'];

            if ($bestScore === null || $score > $bestScore) {
                $bestScore = $score;
            }
        }
    }
}

$statusLabels = [
    'in_progress' => 'En cours',
    'submitted' => 'Envoyé',
    'graded' => 'Corrigé'
];

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Résultats du quiz</h2>
        <p><?= e($quiz['course_title']) ?></p>
    </div>

    <a
        href="<?= e(url('student/quizzes/index.php')) ?>"
        class="teacher-btn teacher-btn-secondary"
    >
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux quiz
    </a>

</div>

<section class="student-quiz-result-hero">

    <div>
        <span>Quiz</span>
        <h1><?= e($quiz['title']) ?></h1>
        <p><?= e($quiz['description'] ?? '') ?></p>
    </div>

</section>

<section class="student-stats-grid">

    <article class="student-stat-card">

        <div class="student-stat-icon purple">
            <i class="fa-solid fa-repeat"></i>
        </div>

        <div>
            <span>Tentatives utilisées</span>
            <strong><?= $totalAttempts ?></strong>
            <small>Sur <?= (int) $quiz['max_attempts'] ?></small>
        </div>

    </article>

    <article class="student-stat-card">

        <div class="student-stat-icon green">
            <i class="fa-solid fa-check-circle"></i>
        </div>

        <div>
            <span>Quiz corrigés</span>
            <strong><?= $gradedAttempts ?></strong>
            <small>Résultats disponibles</small>
        </div>

    </article>

    <article class="student-stat-card">

        <div class="student-stat-icon blue">
            <i class="fa-solid fa-star"></i>
        </div>

        <div>
            <span>Meilleure note</span>

            <strong>
                <?= $bestScore !== null ? e($bestScore) : '—' ?>
            </strong>

            <small>Points obtenus</small>
        </div>

    </article>

    <article class="student-stat-card">

        <div class="student-stat-icon orange">
            <i class="fa-solid fa-flag-checkered"></i>
        </div>

        <div>
            <span>Note de réussite</span>
            <strong><?= e($quiz['passing_score']) ?></strong>
            <small>Points nécessaires</small>
        </div>

    </article>

</section>

<section class="teacher-panel student-results-panel">

    <div class="teacher-panel-header">

        <div>
            <h2>Historique de mes tentatives</h2>
            <p>Consultez les résultats de chaque participation.</p>
        </div>

    </div>

    <?php if (!$attempts): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-chart-column"></i>

            <h3>Aucune tentative</h3>

            <p>Vous n'avez pas encore passé ce quiz.</p>

            <a
                href="<?= e(url('student/quizzes/take.php?id=' . $quizId)) ?>"
                class="teacher-btn teacher-btn-primary"
            >
                Commencer le quiz
            </a>

        </div>

    <?php else: ?>

        <div class="student-results-list">

            <?php foreach ($attempts as $index => $attempt): ?>

                <?php

                $status = $attempt['status'];

                $isPassed = $status === 'graded'
                    && $attempt['score'] !== null
                    && (float) $attempt['score'] >= (float) $quiz['passing_score'];

                ?>

                <article class="student-result-card">

                    <div class="student-result-number">
                        <?= $index + 1 ?>
                    </div>

                    <div class="student-result-content">

                        <h3>Tentative n°<?= count($attempts) - $index ?></h3>

                        <p>
                            Commencée le
                            <?= e(date(
                                'd/m/Y à H:i',
                                strtotime($attempt['started_at'])
                            )) ?>
                        </p>

                        <?php if ($attempt['submitted_at']): ?>

                            <small>
                                Envoyée le
                                <?= e(date(
                                    'd/m/Y à H:i',
                                    strtotime($attempt['submitted_at'])
                                )) ?>
                            </small>

                        <?php endif; ?>

                    </div>

                    <div class="student-result-score">

                        <?php if ($status === 'graded'): ?>

                            <strong>
                                <?= e($attempt['score'] ?? 0) ?>
                            </strong>

                            <span>points</span>

                        <?php elseif ($status === 'submitted'): ?>

                            <strong>En attente</strong>
                            <span>Correction manuelle</span>

                        <?php else: ?>

                            <strong>En cours</strong>
                            <span>Tentative non terminée</span>

                        <?php endif; ?>

                    </div>

                    <div class="student-result-status">

                        <?php if ($status === 'graded'): ?>

                            <span class="<?= $isPassed ? 'passed' : 'failed' ?>">

                                <i class="fa-solid <?= $isPassed ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>

                                <?= $isPassed ? 'Réussi' : 'Non réussi' ?>

                            </span>

                        <?php else: ?>

                            <span class="pending">
                                <?= e($statusLabels[$status] ?? $status) ?>
                            </span>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<?php

$lastAttempt = $attempts[0] ?? null;

if (
    $lastAttempt &&
    $lastAttempt['status'] === 'in_progress'
):

?>

    <div class="student-result-next-action">

        <p>Vous avez une tentative en cours.</p>

        <a
            href="<?= e(url('student/quizzes/take.php?id=' . $quizId)) ?>"
            class="teacher-btn teacher-btn-primary"
        >
            Reprendre le quiz
            <i class="fa-solid fa-arrow-right"></i>
        </a>

    </div>

<?php elseif ($totalAttempts < (int) $quiz['max_attempts']): ?>

    <div class="student-result-next-action">

        <p>Vous pouvez encore effectuer une tentative.</p>

        <a
            href="<?= e(url('student/quizzes/take.php?id=' . $quizId)) ?>"
            class="teacher-btn teacher-btn-primary"
        >
            Recommencer le quiz
            <i class="fa-solid fa-arrow-right"></i>
        </a>

    </div>

<?php endif; ?>

<?php require __DIR__ . '/../_footer.php'; ?>
