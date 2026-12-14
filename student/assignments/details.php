
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Détails du devoir';
$activePage = 'assignments';

$assignmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$assignmentId) {
    auth_redirect('student/assignments/index.php');
}

/*
|--------------------------------------------------------------------------
| Récupérer le devoir et vérifier l'inscription
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        a.*,
        c.title AS course_title,
        u.first_name AS teacher_first_name,
        u.last_name AS teacher_last_name
    FROM assignments a
    INNER JOIN courses c
        ON c.id = a.course_id
    INNER JOIN users u
        ON u.id = a.teacher_id
    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
    WHERE a.id = ?
      AND a.status = 'published'
    LIMIT 1
");

$stmt->execute([$studentId, $assignmentId]);

$assignment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
    auth_flash('error', 'Devoir introuvable ou accès non autorisé.');
    auth_redirect('student/assignments/index.php');
}

/*
|--------------------------------------------------------------------------
| Récupérer la soumission de l'étudiant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM assignment_submissions
    WHERE assignment_id = ?
      AND student_id = ?
    LIMIT 1
");

$stmt->execute([$assignmentId, $studentId]);

$submission = $stmt->fetch(PDO::FETCH_ASSOC);

$statusLabels = [
    'draft' => 'Brouillon',
    'submitted' => 'Envoyé',
    'graded' => 'Corrigé',
    'late' => 'Envoyé en retard'
];

$isExpired = $assignment['due_at']
    && strtotime($assignment['due_at']) < time();

$canSubmit = !$submission
    || in_array($submission['status'], ['draft', 'submitted', 'late'], true);

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Détails du devoir</h2>
        <p>Consultez les instructions et votre travail.</p>
    </div>

    <a
        href="<?= e(url('student/assignments/index.php')) ?>"
        class="teacher-btn teacher-btn-secondary"
    >
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux devoirs
    </a>

</div>

<!-- Informations du devoir -->
<section class="teacher-panel student-assignment-detail">

    <div class="teacher-panel-header">

        <div>
            <span class="student-assignment-course">
                <?= e($assignment['course_title']) ?>
            </span>

            <h2><?= e($assignment['title']) ?></h2>

            <p>
                Publié par
                <?= e(
                    $assignment['teacher_first_name'] . ' ' .
                    $assignment['teacher_last_name']
                ) ?>
            </p>
        </div>

        <span class="student-assignment-status <?= $submission ? e($submission['status']) : 'pending' ?>">
            <?= e(
                $submission
                    ? ($statusLabels[$submission['status']] ?? $submission['status'])
                    : 'À rendre'
            ) ?>
        </span>

    </div>

    <div class="student-assignment-detail-meta">

        <div>
            <i class="fa-solid fa-star"></i>
            <span>
                Note maximale :
                <strong><?= e($assignment['max_score']) ?> points</strong>
            </span>
        </div>

        <div>
            <i class="fa-regular fa-calendar"></i>
            <span>
                Date limite :

                <strong>
                    <?php if ($assignment['due_at']): ?>

                        <?= e(date(
                            'd/m/Y à H:i',
                            strtotime($assignment['due_at'])
                        )) ?>

                    <?php else: ?>

                        Aucune date limite

                    <?php endif; ?>
                </strong>
            </span>
        </div>

        <div>
            <i class="fa-regular fa-clock"></i>
            <span>
                Publié le
                <strong>
                    <?= e(date(
                        'd/m/Y',
                        strtotime($assignment['created_at'])
                    )) ?>
                </strong>
            </span>
        </div>

    </div>

    <?php if ($isExpired && !$submission): ?>

        <div class="teacher-alert teacher-alert-error">
            La date limite de ce devoir est dépassée.
            Vous pouvez consulter les consignes, mais vous ne pouvez plus envoyer votre travail.
        </div>

    <?php endif; ?>

    <div class="student-assignment-instructions">

        <h3>Consignes du devoir</h3>

        <div>
            <?= nl2br(e($assignment['instructions'])) ?>
        </div>

    </div>

    <?php if (!empty($assignment['attachment_path'])): ?>

        <div class="student-assignment-attachment">

            <i class="fa-solid fa-paperclip"></i>

            <div>
                <strong>Document fourni par l'enseignant</strong>
                <small>Télécharger la pièce jointe</small>
            </div>

            <a
                href="<?= e(url($assignment['attachment_path'])) ?>"
                target="_blank"
                rel="noopener noreferrer"
            >
                <i class="fa-solid fa-download"></i>
                Télécharger
            </a>

        </div>

    <?php endif; ?>

</section>

<!-- Soumission -->
<section class="teacher-panel student-assignment-submission">

    <div class="teacher-panel-header">

        <div>
            <h2>Mon travail</h2>
            <p>Consultez votre soumission ou envoyez votre réponse.</p>
        </div>

    </div>

    <?php if ($submission): ?>

        <div class="student-submission-information">

            <div class="student-submission-row">
                <span>Statut</span>
                <strong>
                    <?= e($statusLabels[$submission['status']] ?? $submission['status']) ?>
                </strong>
            </div>

            <?php if ($submission['submitted_at']): ?>

                <div class="student-submission-row">
                    <span>Date d'envoi</span>
                    <strong>
                        <?= e(date(
                            'd/m/Y à H:i',
                            strtotime($submission['submitted_at'])
                        )) ?>
                    </strong>
                </div>

            <?php endif; ?>

            <?php if ($submission['submission_text']): ?>

                <div class="student-submission-text">

                    <h3>Votre réponse</h3>

                    <p>
                        <?= nl2br(e($submission['submission_text'])) ?>
                    </p>

                </div>

            <?php endif; ?>

            <?php if ($submission['file_path']): ?>

                <a
                    href="<?= e(url($submission['file_path'])) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="student-resource-item"
                >
                    <i class="fa-solid fa-file-arrow-down"></i>
                    Télécharger mon fichier envoyé
                </a>

            <?php endif; ?>

            <?php if ($submission['status'] === 'graded'): ?>

                <div class="student-grade-result">

                    <span>Votre note</span>

                    <strong>
                        <?= e($submission['score'] ?? '—') ?>
                        / <?= e($assignment['max_score']) ?>
                    </strong>

                </div>

                <?php if (!empty($submission['teacher_feedback'])): ?>

                    <div class="student-teacher-feedback">

                        <h3>
                            <i class="fa-solid fa-comment-dots"></i>
                            Commentaire de l'enseignant
                        </h3>

                        <p>
                            <?= nl2br(e($submission['teacher_feedback'])) ?>
                        </p>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </div>

    <?php else: ?>

        <div class="student-small-empty">
            <i class="fa-solid fa-file-circle-question"></i>
            <p>Vous n'avez pas encore envoyé de travail.</p>
        </div>

    <?php endif; ?>

    <?php if ($canSubmit && (!$isExpired || $submission)): ?>

        <div class="student-assignment-submit-action">

            <a
                href="<?= e(url('student/assignments/submit.php?id=' . $assignmentId)) ?>"
                class="teacher-btn teacher-btn-primary"
            >
                <i class="fa-solid fa-paper-plane"></i>

                <?= $submission ? 'Modifier ma soumission' : 'Envoyer mon travail' ?>

            </a>

        </div>

    <?php elseif ($submission && $submission['status'] === 'graded'): ?>

        <div class="teacher-alert teacher-alert-success">
            Ce devoir a été corrigé. Votre soumission ne peut plus être modifiée.
        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
