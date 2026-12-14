
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();

$teacherId = (int) current_user()['id'];

$pageTitle = 'Correction du devoir';
$activePage = 'assignments';

$submissionId = (int) ($_GET['id'] ?? 0);

$errors = [];

/*
|--------------------------------------------------------------------------
| Récupérer le rendu et vérifier les droits du professeur
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        s.*,
        a.title AS assignment_title,
        a.max_score,
        a.id AS assignment_id,
        c.title AS course_title,
        u.first_name,
        u.last_name,
        u.email
    FROM assignment_submissions s
    INNER JOIN assignments a ON a.id = s.assignment_id
    INNER JOIN courses c ON c.id = a.course_id
    INNER JOIN users u ON u.id = s.student_id
    WHERE s.id = ?
      AND a.teacher_id = ?
    LIMIT 1
");

$stmt->execute([$submissionId, $teacherId]);

$submission = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$submission) {
    auth_flash('error', 'Ce rendu est introuvable ou inaccessible.');
    auth_redirect('teacher/assignments/index.php');
}

/*
|--------------------------------------------------------------------------
| Valeurs du formulaire
|--------------------------------------------------------------------------
*/

$score = $_POST['score'] ?? $submission['score'] ?? '';
$feedback = trim(
    $_POST['teacher_feedback'] ?? $submission['teacher_feedback'] ?? ''
);

/*
|--------------------------------------------------------------------------
| Enregistrer la correction
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {
        $errors[] = 'La session du formulaire a expiré. Actualise la page.';
    }

    if ($score === '' || !is_numeric($score)) {
        $errors[] = 'Saisis une note valide.';
    } elseif (
        (float) $score < 0
        || (float) $score > (float) $submission['max_score']
    ) {
        $errors[] = 'La note doit être comprise entre 0 et '
            . $submission['max_score'] . '.';
    }

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                UPDATE assignment_submissions
                SET
                    score = ?,
                    teacher_feedback = ?,
                    graded_by = ?,
                    graded_at = NOW(),
                    status = 'graded'
                WHERE id = ?
            ");

            $stmt->execute([
                (float) $score,
                $feedback !== '' ? $feedback : null,
                $teacherId,
                $submissionId
            ]);

            auth_flash(
                'success',
                'La correction a été enregistrée avec succès.'
            );

            auth_redirect(
                'teacher/assignments/submissions.php?id=' .
                (int) $submission['assignment_id']
            );

        } catch (Throwable $e) {

            $errors[] = 'Une erreur est survenue lors de l’enregistrement de la correction.';
        }
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <span class="teacher-page-eyebrow">ÉVALUATIONS</span>
        <h2>Correction du devoir</h2>
        <p>Consulte le travail et donne ton appréciation à l'étudiant.</p>
    </div>

    <a
        href="<?= e(url(
            'teacher/assignments/submissions.php?id=' .
            (int) $submission['assignment_id']
        )) ?>"
        class="teacher-assignment-secondary-button"
    >
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux rendus
    </a>
</div>

<?php if (!empty($errors)): ?>

    <div class="teacher-assignment-errors">
        <strong>Vérifie les informations suivantes :</strong>

        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

<?php endif; ?>

<div class="teacher-assignment-correction-grid">

    <section class="teacher-assignment-correction-panel">

        <div class="teacher-assignment-panel-heading">
            <div>
                <h3>Travail de l'étudiant</h3>
                <p>Contenu envoyé pour le devoir.</p>
            </div>
        </div>

        <div class="teacher-assignment-student-info">

            <span class="teacher-assignment-student-avatar large">
                <?= e(
                    strtoupper(
                        substr($submission['first_name'], 0, 1)
                    )
                ) ?>
            </span>

            <div>
                <strong>
                    <?= e(
                        $submission['first_name'] . ' ' .
                        $submission['last_name']
                    ) ?>
                </strong>

                <span><?= e($submission['email']) ?></span>
            </div>

        </div>

        <div class="teacher-assignment-submission-details">

            <div>
                <span>Cours</span>
                <strong><?= e($submission['course_title']) ?></strong>
            </div>

            <div>
                <span>Devoir</span>
                <strong><?= e($submission['assignment_title']) ?></strong>
            </div>

            <div>
                <span>Date de remise</span>
                <strong>
                    <?= $submission['submitted_at']
                        ? e(date(
                            'd/m/Y à H:i',
                            strtotime($submission['submitted_at'])
                        ))
                        : 'Non renseignée' ?>
                </strong>
            </div>

            <div>
                <span>Note maximale</span>
                <strong><?= e($submission['max_score']) ?> points</strong>
            </div>

        </div>

        <div class="teacher-assignment-answer">

            <h4>
                <i class="fa-solid fa-file-lines"></i>
                Réponse écrite
            </h4>

            <?php if (trim((string) $submission['submission_text']) !== ''): ?>

                <div class="teacher-assignment-answer-content">
                    <?= nl2br(e($submission['submission_text'])) ?>
                </div>

            <?php else: ?>

                <p class="teacher-assignment-muted">
                    L'étudiant n'a pas ajouté de réponse écrite.
                </p>

            <?php endif; ?>

        </div>

        <?php if (!empty($submission['file_path'])): ?>

            <div class="teacher-assignment-submission-file">

                <div>
                    <i class="fa-solid fa-paperclip"></i>

                    <div>
                        <strong>Fichier remis</strong>
                        <small>Pièce jointe de l'étudiant</small>
                    </div>
                </div>

                <a
                    href="<?= e(url($submission['file_path'])) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="teacher-assignment-secondary-button"
                >
                    <i class="fa-solid fa-download"></i>
                    Télécharger
                </a>

            </div>

        <?php endif; ?>

    </section>

    <section class="teacher-assignment-correction-panel">

        <div class="teacher-assignment-panel-heading">
            <div>
                <h3>Évaluation</h3>
                <p>Attribue une note et rédige ton commentaire.</p>
            </div>
        </div>

        <form method="POST" class="teacher-assignment-grade-form">

            <input
                type="hidden"
                name="_csrf"
                value="<?= e(auth_csrf_token()) ?>"
            >

            <div class="teacher-form-group">
                <label for="score">Note obtenue *</label>

                <div class="teacher-assignment-score-input">
                    <input
                        type="number"
                        id="score"
                        name="score"
                        min="0"
                        max="<?= e($submission['max_score']) ?>"
                        step="0.01"
                        value="<?= e($score) ?>"
                        required
                    >

                    <span>
                        / <?= e($submission['max_score']) ?>
                    </span>
                </div>

                <small>
                    La note doit être comprise entre 0 et
                    <?= e($submission['max_score']) ?>.
                </small>
            </div>

            <div class="teacher-form-group">
                <label for="teacher_feedback">
                    Commentaire du professeur
                </label>

                <textarea
                    id="teacher_feedback"
                    name="teacher_feedback"
                    rows="9"
                    placeholder="Écris ici ton appréciation, les points forts et les éléments à améliorer..."
                ><?= e($feedback) ?></textarea>
            </div>

            <button
                type="submit"
                class="teacher-assignment-primary-button full-width"
            >
                <i class="fa-solid fa-check"></i>
                Enregistrer la correction
            </button>

        </form>

    </section>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
