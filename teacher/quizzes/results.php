
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Résultats du quiz';
$activePage = 'quizzes';

$quizId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$quizId) {
    auth_flash('error', 'Quiz invalide.');
    auth_redirect('teacher/quizzes/index.php');
}

/* Vérifier que le quiz appartient à l'enseignant */
$quizStmt = $pdo->prepare("
    SELECT q.*, c.title AS course_title
    FROM quizzes q
    INNER JOIN courses c ON c.id = q.course_id
    WHERE q.id = ?
      AND q.teacher_id = ?
      AND c.teacher_id = ?
    LIMIT 1
");
$quizStmt->execute([$quizId, $teacherId, $teacherId]);
$quiz = $quizStmt->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    auth_flash('error', 'Quiz introuvable ou accès non autorisé.');
    auth_redirect('teacher/quizzes/index.php');
}

/* Récupérer les tentatives */
$stmt = $pdo->prepare("
    SELECT
        qa.*,
        u.first_name,
        u.last_name,
        u.email
    FROM quiz_attempts qa
    INNER JOIN users u ON u.id = qa.student_id
    WHERE qa.quiz_id = ?
    ORDER BY qa.started_at DESC
");
$stmt->execute([$quizId]);
$attempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Statistiques */
$totalAttempts = count($attempts);
$submittedCount = 0;
$gradedCount = 0;
$inProgressCount = 0;
$totalScore = 0;
$scoredCount = 0;

foreach ($attempts as $attempt) {
    if ($attempt['status'] === 'submitted') {
        $submittedCount++;
    } elseif ($attempt['status'] === 'graded') {
        $gradedCount++;
    } elseif ($attempt['status'] === 'in_progress') {
        $inProgressCount++;
    }

    if ($attempt['score'] !== null) {
        $totalScore += (float) $attempt['score'];
        $scoredCount++;
    }
}

$averageScore = $scoredCount > 0
    ? $totalScore / $scoredCount
    : null;

$statusLabels = [
    'in_progress' => 'En cours',
    'submitted' => 'Soumis',
    'graded' => 'Corrigé'
];

require dirname(__DIR__) . '/_header.php';
?>

<div class="teacher-page-intro">
    <div>
        <h2>Résultats du quiz</h2>
        <p>
            <?= e($quiz['title']) ?>
            <span class="teacher-quiz-intro-course">
                — <?= e($quiz['course_title']) ?>
            </span>
        </p>
    </div>

    <a class="teacher-btn teacher-btn-secondary"
       href="<?= e(url('teacher/quizzes/index.php')) ?>">
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux quiz
    </a>
</div>

<section class="teacher-quiz-stats teacher-quiz-results-stats">
    <article>
        <span>Total des tentatives</span>
        <strong><?= $totalAttempts ?></strong>
    </article>
    <article>
        <span>En cours</span>
        <strong><?= $inProgressCount ?></strong>
    </article>
    <article>
        <span>Soumises</span>
        <strong><?= $submittedCount ?></strong>
    </article>
    <article>
        <span>Corrigées</span>
        <strong><?= $gradedCount ?></strong>
    </article>
</section>

<div class="teacher-quiz-results-summary">
    <div>
        <span>Note minimale de réussite</span>
        <strong><?= e($quiz['passing_score']) ?> points</strong>
    </div>
    <div>
        <span>Nombre maximal de tentatives</span>
        <strong><?= (int) $quiz['max_attempts'] ?></strong>
    </div>
    <div>
        <span>Moyenne des notes disponibles</span>
        <strong>
            <?= $averageScore !== null
                ? number_format($averageScore, 2, ',', ' ') . ' points'
                : 'Pas encore de note' ?>
        </strong>
    </div>
</div>

<section class="teacher-quiz-results-card">

    <div class="teacher-quiz-results-header">
        <div>
            <h3>Liste des étudiants</h3>
            <p>Consultez les tentatives et les notes obtenues.</p>
        </div>
    </div>

    <?php if (empty($attempts)): ?>

        <div class="teacher-quiz-empty">
            <div class="teacher-quiz-empty-icon">
                <i class="fa-solid fa-users"></i>
            </div>
            <h3>Aucune tentative pour le moment</h3>
            <p>Les tentatives des étudiants apparaîtront ici lorsqu'ils passeront ce quiz.</p>
        </div>

    <?php else: ?>

        <div class="teacher-quiz-table-wrapper">
            <table class="teacher-quiz-table">
                <thead>
                    <tr>
                        <th>Étudiant</th>
                        <th>Date de début</th>
                        <th>Date de remise</th>
                        <th>Note</th>
                        <th>Statut</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($attempts as $attempt): ?>
                        <?php
                        $attemptStatus = $attempt['status'];
                        $score = $attempt['score'];
                        $passed = $score !== null &&
                            (float) $score >= (float) $quiz['passing_score'];
                        ?>

                        <tr>
                            <td>
                                <div class="teacher-quiz-student">
                                    <span class="teacher-quiz-student-avatar">
                                        <?= e(mb_strtoupper(
                                            mb_substr($attempt['first_name'], 0, 1) .
                                            mb_substr($attempt['last_name'], 0, 1)
                                        )) ?>
                                    </span>
                                    <div>
                                        <strong>
                                            <?= e($attempt['first_name'] . ' ' . $attempt['last_name']) ?>
                                        </strong>
                                        <small><?= e($attempt['email']) ?></small>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <?= e(date('d/m/Y H:i', strtotime($attempt['started_at']))) ?>
                            </td>

                            <td>
                                <?= $attempt['submitted_at']
                                    ? e(date('d/m/Y H:i', strtotime($attempt['submitted_at'])))
                                    : '—' ?>
                            </td>

                            <td>
                                <?php if ($score !== null): ?>
                                    <strong class="teacher-quiz-score <?= $passed ? 'passed' : 'failed' ?>">
                                        <?= e(number_format((float) $score, 2, ',', ' ')) ?>
                                    </strong>
                                    <small class="teacher-quiz-score-label">
                                        <?= $passed ? 'Réussi' : 'Non réussi' ?>
                                    </small>
                                <?php else: ?>
                                    <span class="teacher-quiz-no-score">Non noté</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="teacher-quiz-attempt-status <?= e($attemptStatus) ?>">
                                    <?= e($statusLabels[$attemptStatus] ?? $attemptStatus) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
