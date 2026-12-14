
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Créer un quiz';
$activePage = 'quizzes';

$error = '';

$form = [
    'course_id' => '',
    'title' => '',
    'description' => '',
    'duration_minutes' => '',
    'passing_score' => '10',
    'max_attempts' => '1',
    'status' => 'draft'
];

$questions = [
    [
        'text' => '',
        'type' => 'single_choice',
        'points' => '1',
        'choices' => ['', ''],
        'correct' => [0]
    ]
];

/* Cours disponibles pour cet enseignant */
$coursesStmt = $pdo->prepare("
    SELECT id, title
    FROM courses
    WHERE teacher_id = ? AND status = 'published'
    ORDER BY title
");
$coursesStmt->execute([$teacherId]);
$courses = $coursesStmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($form as $key => $value) {
        $form[$key] = trim((string) ($_POST[$key] ?? $value));
    }

    $questions = $_POST['questions'] ?? [];

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
        $error = 'Session expirée. Veuillez actualiser la page.';
    } else {

        $courseId = filter_var($form['course_id'], FILTER_VALIDATE_INT);
        $title = trim($form['title']);
        $description = trim($form['description']);
        $duration = $form['duration_minutes'] === ''
            ? null
            : filter_var($form['duration_minutes'], FILTER_VALIDATE_INT);
        $passingScore = filter_var($form['passing_score'], FILTER_VALIDATE_FLOAT);
        $maxAttempts = filter_var($form['max_attempts'], FILTER_VALIDATE_INT);
        $status = $form['status'];

        if (!$courseId || $title === '' || mb_strlen($title) > 200) {
            $error = 'Veuillez sélectionner un cours et saisir un titre valide.';
        } elseif (!in_array($status, ['draft', 'published', 'closed'], true)) {
            $error = 'Le statut choisi est invalide.';
        } elseif (
            ($form['duration_minutes'] !== '' && (!$duration || $duration < 1 || $duration > 65535)) ||
            $passingScore === false || $passingScore < 0 ||
            !$maxAttempts || $maxAttempts < 1 || $maxAttempts > 100
        ) {
            $error = 'Vérifiez la durée, la note de réussite et le nombre de tentatives.';
        } elseif (!is_array($questions) || count($questions) === 0) {
            $error = 'Ajoutez au moins une question.';
        } else {

            $courseCheck = $pdo->prepare("
                SELECT id FROM courses
                WHERE id = ? AND teacher_id = ? AND status = 'published'
                LIMIT 1
            ");
            $courseCheck->execute([$courseId, $teacherId]);

            if (!$courseCheck->fetch()) {
                $error = 'Le cours sélectionné est invalide.';
            } else {

                $validatedQuestions = [];
                $totalPoints = 0;

                foreach ($questions as $index => $question) {

                    $questionText = trim($question['text'] ?? '');
                    $type = $question['type'] ?? '';
                    $points = filter_var($question['points'] ?? 1, FILTER_VALIDATE_FLOAT);

                    if (
                        $questionText === '' ||
                        !in_array($type, [
                            'single_choice',
                            'multiple_choice',
                            'true_false',
                            'short_answer'
                        ], true) ||
                        $points === false || $points <= 0
                    ) {
                        $error = 'Vérifiez le texte, le type et les points de chaque question.';
                        break;
                    }

                    $choices = [];
                    $correctIndexes = [];

                    if ($type === 'true_false') {
                        $choices = ['Vrai', 'Faux'];
                        $correct = $question['correct'] ?? '';

                        if (!in_array((string) $correct, ['0', '1'], true)) {
                            $error = 'Choisissez la bonne réponse pour chaque question vrai/faux.';
                            break;
                        }

                        $correctIndexes = [(int) $correct];

                    } elseif (in_array($type, ['single_choice', 'multiple_choice'], true)) {

                        $rawChoices = $question['choices'] ?? [];
                        $rawCorrect = $question['correct'] ?? [];

                        if (!is_array($rawChoices)) {
                            $error = 'Les choix de réponse sont invalides.';
                            break;
                        }

                        foreach ($rawChoices as $choice) {
                            $choice = trim((string) $choice);
                            if ($choice !== '') {
                                $choices[] = $choice;
                            }
                        }

                        if (count($choices) < 2) {
                            $error = 'Chaque question à choix doit contenir au moins deux réponses.';
                            break;
                        }

                        if ($type === 'single_choice') {
                            if (!is_scalar($rawCorrect) || !ctype_digit((string) $rawCorrect)) {
                                $error = 'Sélectionnez la bonne réponse.';
                                break;
                            }
                            $correctIndexes = [(int) $rawCorrect];
                        } else {
                            if (!is_array($rawCorrect) || count($rawCorrect) === 0) {
                                $error = 'Sélectionnez au moins une bonne réponse.';
                                break;
                            }
                            foreach ($rawCorrect as $correctIndex) {
                                if (ctype_digit((string) $correctIndex)) {
                                    $correctIndexes[] = (int) $correctIndex;
                                }
                            }
                        }

                        foreach ($correctIndexes as $correctIndex) {
                            if (!isset($choices[$correctIndex])) {
                                $error = 'Une bonne réponse sélectionnée est invalide.';
                                break 2;
                            }
                        }

                    }

                    $validatedQuestions[] = [
                        'text' => $questionText,
                        'type' => $type,
                        'points' => $points,
                        'choices' => $choices,
                        'correct' => array_values(array_unique($correctIndexes))
                    ];

                    $totalPoints += $points;
                }

                if ($error === '' && $passingScore > $totalPoints) {
                    $error = 'La note de réussite ne peut pas dépasser le total des points du quiz.';
                }

                if ($error === '') {
                    try {
                        $pdo->beginTransaction();

                        $insertQuiz = $pdo->prepare("
                            INSERT INTO quizzes (
                                course_id, teacher_id, title, description,
                                duration_minutes, passing_score, max_attempts, status
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        $insertQuiz->execute([
                            $courseId,
                            $teacherId,
                            $title,
                            $description !== '' ? $description : null,
                            $duration,
                            $passingScore,
                            $maxAttempts,
                            $status
                        ]);

                        $quizId = (int) $pdo->lastInsertId();

                        $insertQuestion = $pdo->prepare("
                            INSERT INTO quiz_questions (
                                quiz_id, question_text, question_type, points, sort_order
                            ) VALUES (?, ?, ?, ?, ?)
                        ");

                        $insertChoice = $pdo->prepare("
                            INSERT INTO quiz_choices (
                                question_id, choice_text, is_correct, sort_order
                            ) VALUES (?, ?, ?, ?)
                        ");

                        foreach ($validatedQuestions as $questionIndex => $question) {

                            $insertQuestion->execute([
                                $quizId,
                                $question['text'],
                                $question['type'],
                                $question['points'],
                                $questionIndex + 1
                            ]);

                            $questionId = (int) $pdo->lastInsertId();

                            foreach ($question['choices'] as $choiceIndex => $choiceText) {
                                $isCorrect = in_array(
                                    $choiceIndex,
                                    $question['correct'],
                                    true
                                ) ? 1 : 0;

                                $insertChoice->execute([
                                    $questionId,
                                    $choiceText,
                                    $isCorrect,
                                    $choiceIndex + 1
                                ]);
                            }
                        }

                        $pdo->commit();

                        auth_flash('success', 'Le quiz a été créé avec succès.');
                        auth_redirect('teacher/quizzes/index.php');

                    } catch (Throwable $exception) {

                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

                        error_log($exception->getMessage());
                        $error = 'Une erreur est survenue lors de la création du quiz.';
                    }
                }
            }
        }
    }
}

require dirname(__DIR__) . '/_header.php';
?>

<div class="teacher-page-intro">
    <div>
        <h2>Créer un quiz</h2>
        <p>Préparez une évaluation avec plusieurs questions et réponses.</p>
    </div>

    <a class="teacher-btn teacher-btn-secondary"
       href="<?= e(url('teacher/quizzes/index.php')) ?>">
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux quiz
    </a>
</div>

<?php if ($error): ?>
    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<form method="post" class="teacher-quiz-create-form" id="quizForm">

    <input type="hidden" name="csrf_token"
           value="<?= e(auth_csrf_token()) ?>">

    <section class="teacher-quiz-form-section">
        <div class="teacher-quiz-section-title">
            <span class="teacher-quiz-section-icon">
                <i class="fa-solid fa-clipboard-list"></i>
            </span>
            <div>
                <h3>Informations générales</h3>
                <p>Définissez les paramètres principaux de votre quiz.</p>
            </div>
        </div>

        <div class="teacher-quiz-form-grid">

            <div class="teacher-quiz-field full">
                <label for="course_id">Cours associé *</label>
                <select name="course_id" id="course_id" required>
                    <option value="">Sélectionner un cours</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int) $course['id'] ?>"
                            <?= (string) $form['course_id'] === (string) $course['id'] ? 'selected' : '' ?>>
                            <?= e($course['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($courses)): ?>
                    <small>Aucun cours publié n'est disponible. Publiez d'abord un cours.</small>
                <?php endif; ?>
            </div>

            <div class="teacher-quiz-field full">
                <label for="title">Titre du quiz *</label>
                <input type="text" name="title" id="title"
                       maxlength="200" required
                       value="<?= e($form['title']) ?>"
                       placeholder="Exemple : Évaluation du chapitre 1">
            </div>

            <div class="teacher-quiz-field full">
                <label for="description">Description</label>
                <textarea name="description" id="description"
                          rows="4"
                          placeholder="Présentez brièvement le contenu du quiz..."><?= e($form['description']) ?></textarea>
            </div>

            <div class="teacher-quiz-field">
                <label for="duration_minutes">Durée (minutes)</label>
                <input type="number" name="duration_minutes"
                       id="duration_minutes" min="1" max="65535"
                       value="<?= e($form['duration_minutes']) ?>"
                       placeholder="Exemple : 30">
                <small>Laissez vide pour ne pas imposer de durée.</small>
            </div>

            <div class="teacher-quiz-field">
                <label for="passing_score">Note minimale de réussite *</label>
                <input type="number" name="passing_score" id="passing_score"
                       min="0" step="0.01" required
                       value="<?= e($form['passing_score']) ?>">
            </div>

            <div class="teacher-quiz-field">
                <label for="max_attempts">Nombre maximal de tentatives *</label>
                <input type="number" name="max_attempts" id="max_attempts"
                       min="1" max="100" required
                       value="<?= e($form['max_attempts']) ?>">
            </div>

            <div class="teacher-quiz-field">
                <label for="status">Statut initial</label>
                <select name="status" id="status">
                    <option value="draft" <?= $form['status'] === 'draft' ? 'selected' : '' ?>>Brouillon</option>
                    <option value="published" <?= $form['status'] === 'published' ? 'selected' : '' ?>>Publié</option>
                    <option value="closed" <?= $form['status'] === 'closed' ? 'selected' : '' ?>>Fermé</option>
                </select>
            </div>

        </div>
    </section>

    <section class="teacher-quiz-form-section">
        <div class="teacher-quiz-section-title">
            <span class="teacher-quiz-section-icon">
                <i class="fa-solid fa-circle-question"></i>
            </span>
            <div>
                <h3>Questions du quiz</h3>
                <p>Ajoutez les questions et indiquez les bonnes réponses.</p>
            </div>
        </div>

        <div id="quizQuestions">

            <?php foreach ($questions as $index => $question): ?>
                <article class="teacher-quiz-question" data-question>
                    <div class="teacher-quiz-question-header">
                        <h4>Question <span class="question-number"><?= $index + 1 ?></span></h4>
                        <button type="button" class="teacher-quiz-remove-question"
                                data-remove-question>
                            <i class="fa-solid fa-trash"></i>
                            Supprimer
                        </button>
                    </div>

                    <div class="teacher-quiz-field">
                        <label>Énoncé de la question *</label>
                        <textarea name="questions[<?= $index ?>][text]"
                                  rows="3" required
                                  placeholder="Écrivez votre question..."><?= e($question['text']) ?></textarea>
                    </div>

                    <div class="teacher-quiz-question-settings">
                        <div class="teacher-quiz-field">
                            <label>Type de question</label>
                            <select name="questions[<?= $index ?>][type]"
                                    data-question-type>
                                <option value="single_choice" <?= $question['type'] === 'single_choice' ? 'selected' : '' ?>>Choix unique</option>
                                <option value="multiple_choice" <?= $question['type'] === 'multiple_choice' ? 'selected' : '' ?>>Choix multiple</option>
                                <option value="true_false" <?= $question['type'] === 'true_false' ? 'selected' : '' ?>>Vrai / Faux</option>
                                <option value="short_answer" <?= $question['type'] === 'short_answer' ? 'selected' : '' ?>>Réponse courte</option>
                            </select>
                        </div>

                        <div class="teacher-quiz-field">
                            <label>Points *</label>
                            <input type="number"
                                   name="questions[<?= $index ?>][points]"
                                   min="0.01" step="0.01" required
                                   value="<?= e($question['points']) ?>">
                        </div>
                    </div>

                    <div class="teacher-quiz-choices"
                         data-choices
                         data-index="<?= $index ?>">
                        <?php if (in_array($question['type'], ['single_choice', 'multiple_choice'], true)): ?>
                            <label class="teacher-quiz-choices-label">Réponses proposées</label>

                            <?php
                            // La bonne réponse peut être une chaîne après l'envoi du formulaire
                            // (choix unique) ou un tableau (choix multiple).
                            $correctAnswers = $question['correct'] ?? [];
                            if (!is_array($correctAnswers)) {
                                $correctAnswers = [$correctAnswers];
                            }
                            $correctAnswers = array_map('strval', $correctAnswers);
                            ?>

                            <?php foreach ($question['choices'] as $choiceIndex => $choice): ?>
                                <div class="teacher-quiz-choice">
                                    <input type="<?= $question['type'] === 'multiple_choice' ? 'checkbox' : 'radio' ?>"
                                           name="questions[<?= $index ?>][correct]<?= $question['type'] === 'multiple_choice' ? '[]' : '' ?>"
                                           value="<?= $choiceIndex ?>"
                                           <?= in_array((string) $choiceIndex, $correctAnswers, true) ? 'checked' : '' ?>>
                                    <input type="text"
                                           name="questions[<?= $index ?>][choices][]"
                                           value="<?= e($choice) ?>"
                                           placeholder="Réponse <?= $choiceIndex + 1 ?>">
                                    <button type="button" data-remove-choice
                                            aria-label="Supprimer cette réponse">
                                        <i class="fa-solid fa-xmark"></i>
                                    </button>
                                </div>
                            <?php endforeach; ?>

                            <button type="button" class="teacher-quiz-add-choice"
                                    data-add-choice>
                                <i class="fa-solid fa-plus"></i>
                                Ajouter une réponse
                            </button>

                        <?php elseif ($question['type'] === 'true_false'): ?>
                            <label class="teacher-quiz-choices-label">Bonne réponse</label>
                            <div class="teacher-quiz-choice">
                                <label><input type="radio" name="questions[<?= $index ?>][correct]" value="0"> Vrai</label>
                                <label><input type="radio" name="questions[<?= $index ?>][correct]" value="1"> Faux</label>
                            </div>
                        <?php else: ?>
                            <p class="teacher-quiz-short-answer-note">
                                La réponse courte sera corrigée manuellement.
                            </p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>

        </div>

        <button type="button" class="teacher-quiz-add-question"
                id="addQuestion">
            <i class="fa-solid fa-plus"></i>
            Ajouter une question
        </button>

        <div class="teacher-quiz-total">
            <span>Nombre de questions</span>
            <strong id="questionCount">1</strong>
        </div>
    </section>

    <div class="teacher-quiz-submit-actions">
        <a href="<?= e(url('teacher/quizzes/index.php')) ?>">Annuler</a>
        <button type="submit" <?= empty($courses) ? 'disabled' : '' ?>>
            <i class="fa-solid fa-floppy-disk"></i>
            Enregistrer le quiz
        </button>
    </div>

</form>

<script>
(function () {
    var container = document.getElementById('quizQuestions');
    var addQuestionButton = document.getElementById('addQuestion');
    var questionCount = document.getElementById('questionCount');

    function updateNumbers() {
        var questions = container.querySelectorAll('[data-question]');

        questions.forEach(function (question, index) {
            question.querySelector('.question-number').textContent = index + 1;
        });

        questionCount.textContent = questions.length;
    }

    function buildQuestion(index) {
        var article = document.createElement('article');
        article.className = 'teacher-quiz-question';
        article.setAttribute('data-question', '');

        article.innerHTML = `
            <div class="teacher-quiz-question-header">
                <h4>Question <span class="question-number">${index + 1}</span></h4>
                <button type="button" class="teacher-quiz-remove-question" data-remove-question>
                    <i class="fa-solid fa-trash"></i> Supprimer
                </button>
            </div>

            <div class="teacher-quiz-field">
                <label>Énoncé de la question *</label>
                <textarea name="questions[${index}][text]" rows="3" required
                    placeholder="Écrivez votre question..."></textarea>
            </div>

            <div class="teacher-quiz-question-settings">
                <div class="teacher-quiz-field">
                    <label>Type de question</label>
                    <select name="questions[${index}][type]" data-question-type>
                        <option value="single_choice">Choix unique</option>
                        <option value="multiple_choice">Choix multiple</option>
                        <option value="true_false">Vrai / Faux</option>
                        <option value="short_answer">Réponse courte</option>
                    </select>
                </div>
                <div class="teacher-quiz-field">
                    <label>Points *</label>
                    <input type="number" name="questions[${index}][points]"
                        min="0.01" step="0.01" value="1" required>
                </div>
            </div>

            <div class="teacher-quiz-choices" data-choices>
                <label class="teacher-quiz-choices-label">Réponses proposées</label>
                ${buildChoice(index, 0, 'single_choice')}
                ${buildChoice(index, 1, 'single_choice')}
                <button type="button" class="teacher-quiz-add-choice" data-add-choice>
                    <i class="fa-solid fa-plus"></i> Ajouter une réponse
                </button>
            </div>
        `;

        return article;
    }

    function buildChoice(index, choiceIndex, type) {
        var inputType = type === 'multiple_choice' ? 'checkbox' : 'radio';
        var correctName = type === 'multiple_choice'
            ? `questions[${index}][correct][]`
            : `questions[${index}][correct]`;

        return `
            <div class="teacher-quiz-choice">
                <input type="${inputType}" name="${correctName}" value="${choiceIndex}">
                <input type="text" name="questions[${index}][choices][]"
                    placeholder="Réponse ${choiceIndex + 1}" required>
                <button type="button" data-remove-choice aria-label="Supprimer cette réponse">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        `;
    }

    function renderChoices(question, type) {
        var index = Array.from(container.querySelectorAll('[data-question]')).indexOf(question);
        var choicesContainer = question.querySelector('[data-choices]');

        if (type === 'short_answer') {
            choicesContainer.innerHTML = `
                <p class="teacher-quiz-short-answer-note">
                    La réponse courte sera corrigée manuellement.
                </p>`;
            return;
        }

        if (type === 'true_false') {
            choicesContainer.innerHTML = `
                <label class="teacher-quiz-choices-label">Bonne réponse</label>
                <div class="teacher-quiz-true-false">
                    <label><input type="radio" name="questions[${index}][correct]" value="0" required> Vrai</label>
                    <label><input type="radio" name="questions[${index}][correct]" value="1"> Faux</label>
                </div>`;
            return;
        }

        choicesContainer.innerHTML = `
            <label class="teacher-quiz-choices-label">Réponses proposées</label>
            ${buildChoice(index, 0, type)}
            ${buildChoice(index, 1, type)}
            <button type="button" class="teacher-quiz-add-choice" data-add-choice>
                <i class="fa-solid fa-plus"></i> Ajouter une réponse
            </button>`;
    }

    addQuestionButton.addEventListener('click', function () {
        var index = container.querySelectorAll('[data-question]').length;
        container.appendChild(buildQuestion(index));
        updateNumbers();
    });

    container.addEventListener('click', function (event) {
        var removeQuestion = event.target.closest('[data-remove-question]');

        if (removeQuestion) {
            var questions = container.querySelectorAll('[data-question]');
            if (questions.length <= 1) {
                alert('Le quiz doit contenir au moins une question.');
                return;
            }

            removeQuestion.closest('[data-question]').remove();
            updateNumbers();
            return;
        }

        var addChoice = event.target.closest('[data-add-choice]');

        if (addChoice) {
            var question = addChoice.closest('[data-question]');
            var type = question.querySelector('[data-question-type]').value;

            if (!['single_choice', 'multiple_choice'].includes(type)) {
                return;
            }

            var index = Array.from(container.querySelectorAll('[data-question]')).indexOf(question);
            var choicesContainer = question.querySelector('[data-choices]');
            var currentChoices = choicesContainer.querySelectorAll('.teacher-quiz-choice').length;

            var wrapper = document.createElement('div');
            wrapper.innerHTML = buildChoice(index, currentChoices, type);
            choicesContainer.insertBefore(wrapper.firstElementChild, addChoice);
            return;
        }

        var removeChoice = event.target.closest('[data-remove-choice]');

        if (removeChoice) {
            var choices = removeChoice.closest('[data-choices]')
                .querySelectorAll('.teacher-quiz-choice');

            if (choices.length <= 2) {
                alert('Une question doit contenir au moins deux réponses.');
                return;
            }

            removeChoice.closest('.teacher-quiz-choice').remove();
        }
    });

    container.addEventListener('change', function (event) {
        if (event.target.matches('[data-question-type]')) {
            renderChoices(
                event.target.closest('[data-question]'),
                event.target.value
            );
        }
    });

    updateNumbers();
})();
</script>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
