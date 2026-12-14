
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();

$teacherId = (int) current_user()['id'];

$pageTitle = 'Créer un devoir';
$activePage = 'assignments';

$errors = [];

$courseId = (int) ($_POST['course_id'] ?? $_GET['course_id'] ?? 0);
$title = trim($_POST['title'] ?? '');
$instructions = trim($_POST['instructions'] ?? '');
$maxScore = $_POST['max_score'] ?? '20';
$dueAt = trim($_POST['due_at'] ?? '');
$status = $_POST['status'] ?? 'draft';

/*
|--------------------------------------------------------------------------
| Récupérer les cours publiés du professeur
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, title
    FROM courses
    WHERE teacher_id = ?
      AND status = 'published'
    ORDER BY title ASC
");

$stmt->execute([$teacherId]);

$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Fonction pour enregistrer la pièce jointe
|--------------------------------------------------------------------------
*/

function assignment_upload_file(array $file): ?string
{
    if (
        !isset($file['error'])
        || $file['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(
            'Une erreur est survenue pendant le téléchargement du fichier.'
        );
    }

    $maxSize = 15 * 1024 * 1024;

    if ($file['size'] > $maxSize) {
        throw new RuntimeException(
            'Le fichier ne doit pas dépasser 15 Mo.'
        );
    }

    $allowedTypes = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/zip' => 'zip',
        'application/x-zip-compressed' => 'zip'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$mimeType])) {
        throw new RuntimeException(
            'Format non autorisé. Utilise PDF, DOC, DOCX ou ZIP.'
        );
    }

    $extension = $allowedTypes[$mimeType];

    $uploadDirectory = dirname(__DIR__, 2) . '/uploads/assignments/';

    if (
        !is_dir($uploadDirectory)
        && !mkdir($uploadDirectory, 0755, true)
    ) {
        throw new RuntimeException(
            'Impossible de créer le dossier de téléchargement.'
        );
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $extension;

    $destination = $uploadDirectory . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException(
            'Impossible d’enregistrer la pièce jointe.'
        );
    }

    return 'uploads/assignments/' . $fileName;
}

/*
|--------------------------------------------------------------------------
| Traitement du formulaire
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {
        $errors[] = 'La session du formulaire a expiré. Actualise la page.';
    }

    if ($courseId <= 0) {
        $errors[] = 'Choisis un cours.';
    }

    if ($title === '') {
        $errors[] = 'Le titre du devoir est obligatoire.';
    } elseif (mb_strlen($title) > 200) {
        $errors[] = 'Le titre ne doit pas dépasser 200 caractères.';
    }

    if ($instructions === '') {
        $errors[] = 'Les consignes du devoir sont obligatoires.';
    }

    if (
        !is_numeric($maxScore)
        || (float) $maxScore <= 0
        || (float) $maxScore > 9999
    ) {
        $errors[] = 'La note maximale doit être supérieure à 0.';
    }

    if (!in_array($status, ['draft', 'published'], true)) {
        $errors[] = 'Le statut sélectionné est invalide.';
    }

    /*
    | Vérifier que le cours appartient au professeur
    */

    $stmt = $pdo->prepare("
        SELECT id
        FROM courses
        WHERE id = ?
          AND teacher_id = ?
          AND status = 'published'
        LIMIT 1
    ");

    $stmt->execute([$courseId, $teacherId]);

    if (!$stmt->fetchColumn()) {
        $errors[] = 'Le cours sélectionné est introuvable ou inaccessible.';
    }

    /*
    | Vérifier la date limite
    */

    $formattedDueAt = null;

    if ($dueAt !== '') {

        $date = DateTime::createFromFormat('Y-m-d\TH:i', $dueAt);

        if (!$date || $date->format('Y-m-d\TH:i') !== $dueAt) {
            $errors[] = 'La date limite est invalide.';
        } else {
            $formattedDueAt = $date->format('Y-m-d H:i:s');
        }
    }

    /*
    | Enregistrer le devoir
    */

    $uploadedFile = null;

    if (empty($errors)) {

        try {

            $uploadedFile = assignment_upload_file(
                $_FILES['attachment'] ?? []
            );

            $stmt = $pdo->prepare("
                INSERT INTO assignments (
                    course_id,
                    teacher_id,
                    title,
                    instructions,
                    attachment_path,
                    max_score,
                    due_at,
                    status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $courseId,
                $teacherId,
                $title,
                $instructions,
                $uploadedFile,
                (float) $maxScore,
                $formattedDueAt,
                $status
            ]);

            auth_flash(
                'success',
                'Le devoir a été créé avec succès.'
            );

            auth_redirect('teacher/assignments/index.php');

        } catch (Throwable $e) {

            if ($uploadedFile !== null) {

                $fullPath = dirname(__DIR__, 2) . '/' . $uploadedFile;

                if (is_file($fullPath)) {
                    unlink($fullPath);
                }
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Une erreur est survenue lors de la création du devoir.';
        }
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <span class="teacher-page-eyebrow">ÉVALUATIONS</span>
        <h2>Créer un devoir</h2>
        <p>Prépare un travail à réaliser par les étudiants de ton cours.</p>
    </div>

    <a href="<?= e(url('teacher/assignments/index.php')) ?>"
       class="teacher-assignment-secondary-button">
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux devoirs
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

<?php if (empty($courses)): ?>

    <div class="teacher-assignment-empty">
        <i class="fa-solid fa-book-open"></i>
        <h3>Aucun cours disponible</h3>
        <p>
            Tu dois avoir au moins un cours publié pour pouvoir créer un devoir.
        </p>
        <a href="<?= e(url('teacher/courses/index.php')) ?>"
           class="teacher-assignment-primary-button">
            Consulter mes cours
        </a>
    </div>

<?php else: ?>

<form method="POST"
      enctype="multipart/form-data"
      class="teacher-assignment-form">

    <input type="hidden" name="_csrf"
           value="<?= e(auth_csrf_token()) ?>">

    <div class="teacher-assignment-form-section">

        <div class="teacher-assignment-form-heading">
            <span class="teacher-assignment-form-icon">
                <i class="fa-solid fa-file-circle-plus"></i>
            </span>

            <div>
                <h3>Informations du devoir</h3>
                <p>Définis le cours et les détails du travail.</p>
            </div>
        </div>

        <div class="teacher-form-group">
            <label for="course_id">Cours concerné *</label>

            <select name="course_id" id="course_id" required>
                <option value="">-- Choisir un cours --</option>

                <?php foreach ($courses as $course): ?>
                    <option
                        value="<?= (int) $course['id'] ?>"
                        <?= $courseId === (int) $course['id'] ? 'selected' : '' ?>
                    >
                        <?= e($course['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="teacher-form-group">
            <label for="title">Titre du devoir *</label>

            <input
                type="text"
                id="title"
                name="title"
                maxlength="200"
                value="<?= e($title) ?>"
                placeholder="Exemple : Exercice sur PHP et MySQL"
                required
            >
        </div>

        <div class="teacher-form-group">
            <label for="instructions">Consignes *</label>

            <textarea
                id="instructions"
                name="instructions"
                rows="7"
                placeholder="Explique aux étudiants ce qu'ils doivent réaliser..."
                required
            ><?= e($instructions) ?></textarea>
        </div>

    </div>

    <div class="teacher-assignment-form-section">

        <div class="teacher-assignment-form-heading">
            <span class="teacher-assignment-form-icon">
                <i class="fa-solid fa-sliders"></i>
            </span>

            <div>
                <h3>Paramètres du devoir</h3>
                <p>Définis la note, la date limite et la visibilité.</p>
            </div>
        </div>

        <div class="teacher-assignment-form-grid">

            <div class="teacher-form-group">
                <label for="max_score">Note maximale *</label>

                <input
                    type="number"
                    id="max_score"
                    name="max_score"
                    min="0.01"
                    max="9999"
                    step="0.01"
                    value="<?= e($maxScore) ?>"
                    required
                >
            </div>

            <div class="teacher-form-group">
                <label for="due_at">Date limite</label>

                <input
                    type="datetime-local"
                    id="due_at"
                    name="due_at"
                    value="<?= e($dueAt) ?>"
                >

                <small>Laisse vide si aucune date limite n'est prévue.</small>
            </div>

        </div>

        <div class="teacher-form-group">
            <label for="attachment">Pièce jointe</label>

            <input
                type="file"
                id="attachment"
                name="attachment"
                accept=".pdf,.doc,.docx,.zip"
            >

            <small>
                Formats acceptés : PDF, DOC, DOCX et ZIP.
                Taille maximale : 15 Mo.
            </small>
        </div>

        <div class="teacher-form-group">
            <label for="status">Publication</label>

            <select name="status" id="status">
                <option value="draft"
                    <?= $status === 'draft' ? 'selected' : '' ?>>
                    Brouillon
                </option>

                <option value="published"
                    <?= $status === 'published' ? 'selected' : '' ?>>
                    Publier le devoir
                </option>
            </select>

            <small>
                Un brouillon n'est pas encore proposé aux étudiants.
            </small>
        </div>

    </div>

    <div class="teacher-assignment-form-actions">

        <a href="<?= e(url('teacher/assignments/index.php')) ?>"
           class="teacher-assignment-secondary-button">
            Annuler
        </a>

        <button type="submit" class="teacher-assignment-primary-button">
            <i class="fa-solid fa-floppy-disk"></i>
            Enregistrer le devoir
        </button>

    </div>

</form>

<?php endif; ?>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
