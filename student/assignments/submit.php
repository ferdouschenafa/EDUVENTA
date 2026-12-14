
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Envoyer un devoir';
$activePage = 'assignments';

$assignmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$assignmentId) {
    auth_redirect('student/assignments/index.php');
}

/*
|--------------------------------------------------------------------------
| Vérifier le devoir et l'inscription
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        a.*,
        c.title AS course_title
    FROM assignments a
    INNER JOIN courses c
        ON c.id = a.course_id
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
| Récupérer une soumission existante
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

if ($submission && $submission['status'] === 'graded') {

    auth_flash('error', 'Ce devoir est déjà corrigé. Vous ne pouvez plus le modifier.');

    auth_redirect(
        'student/assignments/details.php?id=' . $assignmentId
    );
}

$error = '';

$submissionText = $submission['submission_text'] ?? '';

/*
|--------------------------------------------------------------------------
| Traitement de l'envoi
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $submissionText = trim($_POST['submission_text'] ?? '');

        $oldFilePath = $submission['file_path'] ?? null;
        $newFilePath = $oldFilePath;
        $newFileUploaded = false;

        $upload = $_FILES['submission_file'] ?? null;

        if (
            $upload &&
            $upload['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($upload['error'] !== UPLOAD_ERR_OK) {

                $error = 'Une erreur est survenue pendant le téléchargement du fichier.';

            } elseif ($upload['size'] > 20 * 1024 * 1024) {

                $error = 'Le fichier ne doit pas dépasser 20 Mo.';

            } else {

                $allowedTypes = [
                    'application/pdf' => 'pdf',
                    'application/msword' => 'doc',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                    'application/zip' => 'zip',
                    'application/x-zip-compressed' => 'zip',
                    'text/plain' => 'txt'
                ];

                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo->file($upload['tmp_name']);

                if (!isset($allowedTypes[$mimeType])) {

                    $error = 'Format non autorisé. Utilisez PDF, DOC, DOCX, ZIP ou TXT.';

                } else {

                    $uploadDirectory = ROOT_PATH . '/uploads/assignments/';

                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0755, true) &&
                        !is_dir($uploadDirectory)
                    ) {

                        $error = 'Impossible de créer le dossier de téléchargement.';

                    } else {

                        $fileName = bin2hex(random_bytes(16))
                            . '.' . $allowedTypes[$mimeType];

                        $destination = $uploadDirectory . $fileName;

                        if (move_uploaded_file(
                            $upload['tmp_name'],
                            $destination
                        )) {

                            $newFilePath = 'uploads/assignments/' . $fileName;
                            $newFileUploaded = true;

                        } else {

                            $error = 'Impossible d’enregistrer le fichier.';
                        }
                    }
                }
            }
        }

        /*
        | Vérifier qu'il existe au moins un contenu à envoyer
        */

        if (
            $error === '' &&
            $submissionText === '' &&
            !$newFilePath
        ) {

            $error = 'Écrivez votre réponse ou choisissez un fichier.';
        }

        if ($error === '') {

            $isLate = $assignment['due_at']
                && strtotime($assignment['due_at']) < time();

            $newStatus = $isLate ? 'late' : 'submitted';

            try {

                if ($submission) {

                    $stmt = $pdo->prepare("
                        UPDATE assignment_submissions
                        SET submission_text = ?,
                            file_path = ?,
                            submitted_at = NOW(),
                            status = ?,
                            score = NULL,
                            teacher_feedback = NULL,
                            graded_by = NULL,
                            graded_at = NULL
                        WHERE id = ?
                          AND student_id = ?
                    ");

                    $stmt->execute([
                        $submissionText ?: null,
                        $newFilePath,
                        $newStatus,
                        $submission['id'],
                        $studentId
                    ]);

                } else {

                    $stmt = $pdo->prepare("
                        INSERT INTO assignment_submissions
                            (
                                assignment_id,
                                student_id,
                                submission_text,
                                file_path,
                                submitted_at,
                                status
                            )
                        VALUES (?, ?, ?, ?, NOW(), ?)
                    ");

                    $stmt->execute([
                        $assignmentId,
                        $studentId,
                        $submissionText ?: null,
                        $newFilePath,
                        $newStatus
                    ]);
                }

                /*
                | Supprimer l'ancien fichier seulement après la mise à jour
                */

                if (
                    $newFileUploaded &&
                    $oldFilePath &&
                    $oldFilePath !== $newFilePath
                ) {

                    $oldFile = ROOT_PATH . '/'
                        . ltrim($oldFilePath, '/');

                    $uploadRoot = realpath(
                        ROOT_PATH . '/uploads/assignments'
                    );

                    $oldRealPath = realpath($oldFile);

                    if (
                        $uploadRoot &&
                        $oldRealPath &&
                        strpos(
                            $oldRealPath,
                            $uploadRoot . DIRECTORY_SEPARATOR
                        ) === 0 &&
                        is_file($oldRealPath)
                    ) {
                        unlink($oldRealPath);
                    }
                }

                auth_flash(
                    'success',
                    $isLate
                        ? 'Votre devoir a été envoyé, mais après la date limite.'
                        : 'Votre devoir a été envoyé avec succès.'
                );

                auth_redirect(
                    'student/assignments/details.php?id=' . $assignmentId
                );

            } catch (PDOException $exception) {

                if ($newFileUploaded && $newFilePath) {

                    $newFile = ROOT_PATH . '/' . $newFilePath;

                    if (is_file($newFile)) {
                        unlink($newFile);
                    }
                }

                $error = 'Une erreur est survenue lors de l’enregistrement de votre travail.';
            }
        }
    }
}

$isExpired = $assignment['due_at']
    && strtotime($assignment['due_at']) < time();

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Envoyer mon devoir</h2>
        <p><?= e($assignment['title']) ?></p>
    </div>

    <a
        href="<?= e(url('student/assignments/details.php?id=' . $assignmentId)) ?>"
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

<section class="teacher-panel student-assignment-submit-panel">

    <div class="teacher-panel-header">

        <div>
            <h2>Votre travail</h2>
            <p>
                Formation :
                <?= e($assignment['course_title']) ?>
            </p>
        </div>

    </div>

    <?php if ($isExpired): ?>

        <div class="teacher-alert teacher-alert-error">
            Attention : la date limite est dépassée.
            Votre travail sera marqué comme envoyé en retard.
        </div>

    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(auth_csrf_token()) ?>"
        >

        <div class="teacher-form-group">

            <label for="submission_text">
                Votre réponse écrite
            </label>

            <textarea
                id="submission_text"
                name="submission_text"
                rows="9"
                placeholder="Rédigez votre réponse ici..."
            ><?= e($submissionText) ?></textarea>

            <small>
                Vous pouvez écrire une réponse ou joindre un fichier.
            </small>

        </div>

        <div class="teacher-form-group">

            <label for="submission_file">
                Joindre un fichier
            </label>

            <input
                type="file"
                id="submission_file"
                name="submission_file"
                accept=".pdf,.doc,.docx,.zip,.txt"
            >

            <small>
                Formats autorisés : PDF, DOC, DOCX, ZIP et TXT.
                Taille maximale : 20 Mo.
            </small>

            <?php if (!empty($submission['file_path'])): ?>

                <p class="student-existing-file">
                    <i class="fa-solid fa-paperclip"></i>
                    Un fichier est déjà associé à votre soumission.
                    Si vous choisissez un nouveau fichier, il le remplacera.
                </p>

            <?php endif; ?>

        </div>

        <div class="student-submit-actions">

            <a
                href="<?= e(url('student/assignments/details.php?id=' . $assignmentId)) ?>"
                class="teacher-btn teacher-btn-secondary"
            >
                Annuler
            </a>

            <button
                type="submit"
                class="teacher-btn teacher-btn-primary"
            >
                <i class="fa-solid fa-paper-plane"></i>
                Envoyer mon travail
            </button>

        </div>

    </form>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
