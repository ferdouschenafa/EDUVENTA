
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Quiz et évaluations';
$activePage = 'quizzes';

$error = '';

/* Modifier le statut d'un quiz */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {

        $quizId = filter_input(INPUT_POST, 'quiz_id', FILTER_VALIDATE_INT);
        $newStatus = $_POST['status'] ?? '';

        if (!$quizId || !in_array($newStatus, ['draft', 'published', 'closed'], true)) {
            $error = 'Les informations envoyées sont invalides.';
        } else {

            $check = $pdo->prepare("
                SELECT id
                FROM quizzes
                WHERE id = ? AND teacher_id = ?
                LIMIT 1
            ");
            $check->execute([$quizId, $teacherId]);

            if (!$check->fetch()) {
                $error = 'Quiz introuvable ou accès non autorisé.';
            } else {

                $update = $pdo->prepare("
                    UPDATE quizzes
                    SET status = ?
                    WHERE id = ? AND teacher_id = ?
                ");
                $update->execute([$newStatus, $quizId, $teacherId]);

                auth_flash('success', 'Le statut du quiz a été modifié.');
                auth_redirect('teacher/quizzes/index.php');
            }
        }
    }
}

/* Récupérer les quiz */
$stmt = $pdo->prepare("
    SELECT
        q.*,
        c.title AS course_title,
        (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS questions_count,
        (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.quiz_id = q.id) AS attempts_count
    FROM quizzes q
    INNER JOIN courses c ON c.id = q.course_id
    WHERE q.teacher_id = ?
      AND c.teacher_id = ?
    ORDER BY q.created_at DESC
");
$stmt->execute([$teacherId, $teacherId]);
$quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Statistiques */
$stats = [
    'total' => count($quizzes),
    'draft' => 0,
    'published' => 0,
    'closed' => 0,
    'attempts' => 0
];

foreach ($quizzes as $quiz) {
    if (isset($stats[$quiz['status']])) {
        $stats[$quiz['status']]++;
    }
    $stats['attempts'] += (int) $quiz['attempts_count'];
}

$statusLabels = [
    'draft' => 'Brouillon',
    'published' => 'Publié',
    'closed' => 'Fermé'
];

require dirname(__DIR__) . '/_header.php';
?>

<div class="teacher-page-intro">
    <div>
        <h2>Quiz et évaluations</h2>
        <p>Créez des évaluations et suivez les résultats de vos étudiants.</p>
    </div>

    <a class="teacher-btn teacher-btn-primary"
       href="<?= e(url('teacher/quizzes/add.php')) ?>">
        <i class="fa-solid fa-plus"></i>
        Créer un quiz
    </a>
</div>

<?php if ($error): ?>
    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<section class="teacher-quiz-stats">
    <article>
        <span>Total des quiz</span>
        <strong><?= $stats['total'] ?></strong>
    </article>
    <article>
        <span>Brouillons</span>
        <strong><?= $stats['draft'] ?></strong>
    </article>
    <article>
        <span>Publiés</span>
        <strong><?= $stats['published'] ?></strong>
    </article>
    <article>
        <span>Tentatives des étudiants</span>
        <strong><?= $stats['attempts'] ?></strong>
    </article>
</section>

<?php if (empty($quizzes)): ?>

    <section class="teacher-quiz-empty">
        <div class="teacher-quiz-empty-icon">
            <i class="fa-solid fa-clipboard-question"></i>
        </div>
        <h3>Aucun quiz pour le moment</h3>
        <p>Créez votre premier quiz pour évaluer les connaissances de vos étudiants.</p>
        <a class="teacher-btn teacher-btn-primary"
           href="<?= e(url('teacher/quizzes/add.php')) ?>">
            <i class="fa-solid fa-plus"></i>
            Créer mon premier quiz
        </a>
    </section>

<?php else: ?>

    <div class="teacher-quiz-list">

        <?php foreach ($quizzes as $quiz): ?>
            <?php $status = $quiz['status']; ?>

            <article class="teacher-quiz-card">

                <div class="teacher-quiz-main">

                    <div class="teacher-quiz-heading">
                        <span class="teacher-quiz-course">
                            <i class="fa-solid fa-book"></i>
                            <?= e($quiz['course_title']) ?>
                        </span>

                        <span class="teacher-quiz-status <?= e($status) ?>">
                            <?= e($statusLabels[$status] ?? $status) ?>
                        </span>
                    </div>

                    <h3><?= e($quiz['title']) ?></h3>

                    <p>
                        <?= e($quiz['description'] ?: 'Aucune description.') ?>
                    </p>

                    <div class="teacher-quiz-meta">
                        <span>
                            <i class="fa-solid fa-circle-question"></i>
                            <?= (int) $quiz['questions_count'] ?> question(s)
                        </span>

                        <span>
                            <i class="fa-solid fa-clock"></i>
                            <?= $quiz['duration_minutes']
                                ? (int) $quiz['duration_minutes'] . ' minutes'
                                : 'Sans limite de temps' ?>
                        </span>

                        <span>
                            <i class="fa-solid fa-star"></i>
                            Réussite : <?= e($quiz['passing_score']) ?> points
                        </span>

                        <span>
                            <i class="fa-solid fa-users"></i>
                            <?= (int) $quiz['attempts_count'] ?> tentative(s)
                        </span>
                    </div>
                </div>

                <div class="teacher-quiz-actions">

                    <a class="teacher-quiz-results-link"
                       href="<?= e(url(
                           'teacher/quizzes/results.php?id=' . (int) $quiz['id']
                       )) ?>">
                        <i class="fa-solid fa-chart-column"></i>
                        Voir les résultats
                    </a>

                    <form method="post" class="teacher-quiz-status-form">

                        <input type="hidden" name="csrf_token"
                               value="<?= e(auth_csrf_token()) ?>">

                        <input type="hidden" name="quiz_id"
                               value="<?= (int) $quiz['id'] ?>">

                        <label for="quiz-status-<?= (int) $quiz['id'] ?>">
                            Statut du quiz
                        </label>

                        <select name="status"
                                id="quiz-status-<?= (int) $quiz['id'] ?>">
                            <?php foreach ($statusLabels as $value => $label): ?>
                                <option value="<?= e($value) ?>"
                                    <?= $status === $value ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Enregistrer
                        </button>
                    </form>

                </div>
            </article>
        <?php endforeach; ?>

    </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
