
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Passer un quiz';
$activePage = 'quizzes';

$quizId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$quizId) {
    auth_redirect('student/quizzes/index.php');
}

/*
|--------------------------------------------------------------------------
| Vérifier le quiz et l'inscription
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT q.*, c.title AS course_title
    FROM quizzes q
    INNER JOIN courses c
        ON c.id = q.course_id
    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
    WHERE q.id = ?
      AND q.status = 'published'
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
| Récupérer ou créer une tentative
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM quiz_attempts
    WHERE quiz_id = ?
      AND student_id = ?
      AND status = 'in_progress'
    ORDER BY started_at DESC
    LIMIT 1
");

$stmt->execute([$quizId, $studentId]);

$attempt = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$attempt) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM quiz_attempts
        WHERE quiz_id = ?
          AND student_id = ?
    ");

    $stmt->execute([$quizId, $studentId]);

    $attemptCount = (int) $stmt->fetchColumn();

    if ($attemptCount >= (int) $quiz['max_attempts']) {

        auth_flash('error', 'Vous avez utilisé toutes vos tentatives.');
        auth_redirect('student/quizzes/results.php?id=' . $quizId);
    }

    $stmt = $pdo->prepare("
        INSERT INTO quiz_attempts
            (quiz_id, student_id, status)
        VALUES (?, ?, 'in_progress')
    ");

    $stmt->execute([$quizId, $studentId]);

    $attemptId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare("
        SELECT *
        FROM quiz_attempts
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$attemptId]);

    $attempt = $stmt->fetch(PDO::FETCH_ASSOC);
}

$attemptId = (int) $attempt['id'];

/*
|--------------------------------------------------------------------------
| Vérifier la durée
|--------------------------------------------------------------------------
*/

$startedAt = strtotime($attempt['started_at']);
$durationMinutes = (int) ($quiz['duration_minutes'] ?? 0);

$endTimestamp = $durationMinutes > 0
    ? $startedAt + ($durationMinutes * 60)
    : null;

$isExpired = $endTimestamp !== null && time() >= $endTimestamp;

/*
|--------------------------------------------------------------------------
| Charger les questions et les choix
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM quiz_questions
    WHERE quiz_id = ?
    ORDER BY sort_order ASC, id ASC
");

$stmt->execute([$quizId]);

$questions = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($questions as &$question) {

    $stmt = $pdo->prepare("
        SELECT id, choice_text, sort_order
        FROM quiz_choices
        WHERE question_id = ?
        ORDER BY sort_order ASC, id ASC
    ");

    $stmt->execute([$question['id']]);

    $question['choices'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

unset($question);

/*
|--------------------------------------------------------------------------
| Soumettre les réponses
|--------------------------------------------------------------------------
*/

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {

        $error = 'Session expirée. Veuillez réessayer.';

    } elseif ($attempt['status'] !== 'in_progress') {

        $error = 'Cette tentative a déjà été envoyée.';

    } elseif (!$questions) {

        $error = 'Ce quiz ne contient aucune question.';

    } else {

        $answers = $isExpired
            ? []
            : ($_POST['answers'] ?? []);

        $score = 0;
        $hasShortAnswers = false;

        try {

            $pdo->beginTransaction();

            $delete = $pdo->prepare("
                DELETE FROM quiz_answers
                WHERE attempt_id = ?
            ");

            $delete->execute([$attemptId]);

            foreach ($questions as $question) {

                $questionId = (int) $question['id'];
                $type = $question['question_type'];
                $points = (float) $question['points'];

                $answer = $answers[$questionId] ?? null;

                /*
                | Réponse courte : correction manuelle
                */

                if ($type === 'short_answer') {

                    $hasShortAnswers = true;

                    $answerText = is_string($answer)
                        ? trim($answer)
                        : '';

                    $insert = $pdo->prepare("
                        INSERT INTO quiz_answers
                            (
                                attempt_id,
                                question_id,
                                choice_id,
                                answer_text,
                                is_correct,
                                points_awarded
                            )
                        VALUES (?, ?, NULL, ?, NULL, NULL)
                    ");

                    $insert->execute([
                        $attemptId,
                        $questionId,
                        $answerText ?: null
                    ]);

                    continue;
                }

                /*
                | Récupérer les bonnes réponses
                */

                $correctIds = [];

                foreach ($question['choices'] as $choice) {

                    $check = $pdo->prepare("
                        SELECT is_correct
                        FROM quiz_choices
                        WHERE id = ?
                          AND question_id = ?
                    ");

                    $check->execute([
                        $choice['id'],
                        $questionId
                    ]);

                    if ((int) $check->fetchColumn() === 1) {
                        $correctIds[] = (int) $choice['id'];
                    }
                }

                $selectedIds = [];

                if ($type === 'multiple_choice') {

                    if (is_array($answer)) {

                        foreach ($answer as $selectedId) {

                            if (filter_var($selectedId, FILTER_VALIDATE_INT)) {
                                $selectedIds[] = (int) $selectedId;
                            }
                        }
                    }

                } else {

                    if (filter_var($answer, FILTER_VALIDATE_INT)) {
                        $selectedIds[] = (int) $answer;
                    }
                }

                $selectedIds = array_values(array_unique($selectedIds));

                /*
                | Vérifier que les choix appartiennent à la question
                */

                $validIds = [];

                foreach ($question['choices'] as $choice) {
                    $validIds[] = (int) $choice['id'];
                }

                $selectedIds = array_values(
                    array_intersect($selectedIds, $validIds)
                );

                sort($selectedIds);
                sort($correctIds);

                $isCorrect = !empty($correctIds)
                    && $selectedIds === $correctIds;

                $awarded = $isCorrect ? $points : 0;

                $score += $awarded;

                /*
                | Enregistrer les réponses sélectionnées
                */

                if (!$selectedIds) {

                    $insert = $pdo->prepare("
                        INSERT INTO quiz_answers
                            (
                                attempt_id,
                                question_id,
                                choice_id,
                                answer_text,
                                is_correct,
                                points_awarded
                            )
                        VALUES (?, ?, NULL, NULL, 0, 0)
                    ");

                    $insert->execute([
                        $attemptId,
                        $questionId
                    ]);

                } else {

                    foreach ($selectedIds as $index => $selectedId) {

                        $insert = $pdo->prepare("
                            INSERT INTO quiz_answers
                                (
                                    attempt_id,
                                    question_id,
                                    choice_id,
                                    answer_text,
                                    is_correct,
                                    points_awarded
                                )
                            VALUES (?, ?, ?, NULL, ?, ?)
                        ");

                        $insert->execute([
                            $attemptId,
                            $questionId,
                            $selectedId,
                            $isCorrect ? 1 : 0,
                            $index === 0 ? $awarded : 0
                        ]);
                    }
                }
            }

            /*
            | Les questions courtes restent à corriger.
            | Les autres questions sont corrigées automatiquement.
            */

            $finalStatus = $hasShortAnswers
                ? 'submitted'
                : 'graded';

            $update = $pdo->prepare("
                UPDATE quiz_attempts
                SET submitted_at = NOW(),
                    score = ?,
                    status = ?
                WHERE id = ?
                  AND student_id = ?
            ");

            $update->execute([
                $score,
                $finalStatus,
                $attemptId,
                $studentId
            ]);

            $pdo->commit();

            auth_flash(
                'success',
                'Votre quiz a été envoyé avec succès.'
            );

            auth_redirect(
                'student/quizzes/results.php?id=' . $quizId
            );

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = 'Une erreur est survenue lors de l’enregistrement de vos réponses.';
        }
    }
}

if (!$questions) {
    $error = 'Ce quiz ne contient aucune question.';
}

$remainingSeconds = $endTimestamp !== null
    ? max(0, $endTimestamp - time())
    : 0;

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2><?= e($quiz['title']) ?></h2>
        <p>
            <?= e($quiz['course_title']) ?>
            ·
            <?= count($questions) ?> question(s)
        </p>
    </div>

    <a
        href="<?= e(url('student/quizzes/index.php')) ?>"
        class="teacher-btn teacher-btn-secondary"
    >
        <i class="fa-solid fa-arrow-left"></i>
        Retour
    </a>

</div>

<?php if ($error !== ''): ?>

    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<section class="teacher-panel student-quiz-taking">

    <div class="student-quiz-taking-header">

        <div>
            <h2>Répondez aux questions</h2>
            <p>
                Lisez attentivement chaque question avant de choisir votre réponse.
            </p>
        </div>

        <?php if ($durationMinutes > 0): ?>

            <div class="student-quiz-timer" id="quiz-timer">
                <i class="fa-solid fa-clock"></i>
                <strong id="quiz-time">
                    <?= gmdate('i:s', $remainingSeconds) ?>
                </strong>
            </div>

        <?php endif; ?>

    </div>

    <?php if ($questions): ?>

        <form method="POST" id="student-quiz-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(auth_csrf_token()) ?>"
            >

            <?php foreach ($questions as $index => $question): ?>

                <article class="student-question-card">

                    <div class="student-question-heading">

                        <span>Question <?= $index + 1 ?></span>

                        <strong>
                            <?= e($question['points']) ?> point(s)
                        </strong>

                    </div>

                    <h3><?= e($question['question_text']) ?></h3>

                    <?php if ($question['question_type'] === 'short_answer'): ?>

                        <textarea
                            name="answers[<?= (int) $question['id'] ?>]"
                            rows="4"
                            placeholder="Écrivez votre réponse..."
                        ></textarea>

                    <?php elseif ($question['choices']): ?>

                        <div class="student-question-choices">

                            <?php foreach ($question['choices'] as $choice): ?>

                                <label class="student-question-choice">

                                    <?php if ($question['question_type'] === 'multiple_choice'): ?>

                                        <input
                                            type="checkbox"
                                            name="answers[<?= (int) $question['id'] ?>][]"
                                            value="<?= (int) $choice['id'] ?>"
                                        >

                                    <?php else: ?>

                                        <input
                                            type="radio"
                                            name="answers[<?= (int) $question['id'] ?>]"
                                            value="<?= (int) $choice['id'] ?>"
                                        >

                                    <?php endif; ?>

                                    <span><?= e($choice['choice_text']) ?></span>

                                </label>

                            <?php endforeach; ?>

                        </div>

                        <?php if ($question['question_type'] === 'multiple_choice'): ?>

                            <small class="student-question-help">
                                Plusieurs réponses peuvent être correctes.
                            </small>

                        <?php endif; ?>

                    <?php else: ?>

                        <p class="student-question-help">
                            Aucun choix n'a été ajouté à cette question.
                        </p>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

            <div class="student-quiz-submit">

                <p>
                    Vérifiez vos réponses avant de terminer le quiz.
                </p>

                <button
                    type="submit"
                    class="teacher-btn teacher-btn-primary"
                    onclick="return confirm('Voulez-vous vraiment envoyer vos réponses ?');"
                >
                    <i class="fa-solid fa-paper-plane"></i>
                    Terminer et envoyer
                </button>

            </div>

        </form>

    <?php endif; ?>

</section>

<?php if ($durationMinutes > 0): ?>

<script>
(function () {

    var remaining = <?= (int) $remainingSeconds ?>;
    var timerElement = document.getElementById('quiz-time');
    var quizForm = document.getElementById('student-quiz-form');

    if (!timerElement || !quizForm) {
        return;
    }

    function updateTimer() {

        var minutes = Math.floor(remaining / 60);
        var seconds = remaining % 60;

        timerElement.textContent =
            String(minutes).padStart(2, '0') + ':' +
            String(seconds).padStart(2, '0');

        if (remaining <= 0) {

            timerElement.textContent = '00:00';

            quizForm.submit();

            return;
        }

        remaining--;

        window.setTimeout(updateTimer, 1000);
    }

    updateTimer();

})();
</script>

<?php endif; ?>

<?php require __DIR__ . '/../_footer.php'; ?>
