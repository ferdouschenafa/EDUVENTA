<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_course_rules.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Ajouter une leçon';
$activePage = 'lessons';

$error = '';

$uploadDirectory = dirname(__DIR__, 2) . '/uploads/lessons/';
$uploadedFiles = [];

/*
|--------------------------------------------------------------------------
| Fonction d'upload sécurisé
|--------------------------------------------------------------------------
*/

function teacher_upload_file(
    array $file,
    string $directory,
    array $allowedTypes,
    int $maxSize,
    array &$uploadedFiles
): string {

    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(
            'Une erreur est survenue pendant l\'envoi du fichier.'
        );
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Fichier envoyé invalide.');
    }

    if ($file['size'] <= 0 || $file['size'] > $maxSize) {
        throw new RuntimeException(
            'Le fichier est vide ou dépasse la taille maximale autorisée.'
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$mimeType])) {
        throw new RuntimeException(
            'Le format du fichier n\'est pas autorisé.'
        );
    }

    if (!is_dir($directory)) {
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException(
                'Impossible de créer le dossier de stockage.'
            );
        }
    }

    if (!is_writable($directory)) {
        throw new RuntimeException(
            'Le dossier de stockage n\'est pas accessible en écriture.'
        );
    }

    $extension = $allowedTypes[$mimeType];
    $fileName = bin2hex(random_bytes(16)) . '.' . $extension;

    $destination = $directory . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException(
            'Impossible d\'enregistrer le fichier.'
        );
    }

    $uploadedFiles[] = $destination;

    return 'uploads/lessons/' . $fileName;
}

/*
|--------------------------------------------------------------------------
| Récupérer les sections de l'enseignant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        s.id,
        s.title AS section_title,
        s.course_id,
        c.title AS course_title
    FROM course_sections s
    INNER JOIN courses c ON c.id = s.course_id
    WHERE c.teacher_id = ? AND c.status <> 'pending'
    ORDER BY c.title, s.sort_order, s.id
");

$stmt->execute([$teacherId]);
$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Présélection de la section depuis index.php
|--------------------------------------------------------------------------
*/

$selectedSectionId = filter_input(
    INPUT_GET,
    'section_id',
    FILTER_VALIDATE_INT
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedSectionId = filter_input(
        INPUT_POST,
        'section_id',
        FILTER_VALIDATE_INT
    );
}

$selectedCourseId = null;

foreach ($sections as $section) {
    if ((int) $section['id'] === (int) $selectedSectionId) {
        $selectedCourseId = (int) $section['course_id'];
        break;
    }
}

/*
|--------------------------------------------------------------------------
| Traitement du formulaire
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $sectionId = filter_input(
            INPUT_POST,
            'section_id',
            FILTER_VALIDATE_INT
        );

        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $duration = filter_input(
            INPUT_POST,
            'duration_minutes',
            FILTER_VALIDATE_INT
        );

        $sortOrder = filter_input(
            INPUT_POST,
            'sort_order',
            FILTER_VALIDATE_INT
        );

        $isPreview = isset($_POST['is_preview']) ? 1 : 0;
        $status = $_POST['status'] ?? 'draft';
        $videoUrl = trim($_POST['video_url'] ?? '');

        $duration = $duration === false || $duration === null ? 0 : $duration;
        $sortOrder = $sortOrder === false || $sortOrder === null ? 0 : $sortOrder;

        /*
        |------------------------------------------------------------------
        | Vérification des champs
        |------------------------------------------------------------------
        */

        if (!$sectionId) {

            $error = 'Veuillez choisir une section.';

        } elseif ($title === '') {

            $error = 'Le titre de la leçon est obligatoire.';

        } elseif ($duration < 0) {

            $error = 'La durée ne peut pas être négative.';

        } elseif ($sortOrder < 0) {

            $error = 'L\'ordre ne peut pas être négatif.';

        } elseif (!in_array($status, ['draft', 'published'], true)) {

            $error = 'Le statut sélectionné est invalide.';

        }

        /*
        |------------------------------------------------------------------
        | Vérifier que la section appartient à l'enseignant
        |------------------------------------------------------------------
        */

        if ($error === '') {

            $check = $pdo->prepare("
                SELECT
                    s.id,
                    s.course_id,
                    c.status
                FROM course_sections s
                INNER JOIN courses c ON c.id = s.course_id
                WHERE s.id = ?
                  AND c.teacher_id = ?
                LIMIT 1
            ");

            $check->execute([$sectionId, $teacherId]);

            $validSection = $check->fetch(PDO::FETCH_ASSOC);

            if (!$validSection) {

                $error = 'La section sélectionnée est invalide.';

            } elseif (!teacher_course_can_add_content($validSection['status'])) {

                $error = 'Ce cours est en attente de validation : impossible d’ajouter une leçon.';

            } else {

                $selectedCourseId = (int) $validSection['course_id'];

            }
        }

        /*
        |------------------------------------------------------------------
        | Vérification de la vidéo
        |------------------------------------------------------------------
        */

        $videoFileSelected = isset($_FILES['video_file'])
            && $_FILES['video_file']['error'] !== UPLOAD_ERR_NO_FILE;

        if (
            $error === ''
            && $videoUrl !== ''
            && $videoFileSelected
        ) {

            $error = 'Choisissez une vidéo locale ou une URL, pas les deux.';

        }

        if ($error === '' && $videoUrl !== '') {

            $validUrl = filter_var($videoUrl, FILTER_VALIDATE_URL);
            $scheme = strtolower(
                (string) parse_url($videoUrl, PHP_URL_SCHEME)
            );

            if (!$validUrl || !in_array($scheme, ['http', 'https'], true)) {
                $error = 'Veuillez saisir une URL HTTP ou HTTPS valide.';
            }
        }

        /*
        |------------------------------------------------------------------
        | Enregistrement de la leçon et des fichiers
        |------------------------------------------------------------------
        */

        if ($error === '') {

            try {

                $finalVideoUrl = $videoUrl ?: null;

                /*
                | Upload vidéo locale
                */

                if ($videoFileSelected) {

                    $videoTypes = [
                        'video/mp4' => 'mp4',
                        'video/webm' => 'webm',
                        'video/ogg' => 'ogv',
                        'video/quicktime' => 'mov'
                    ];

                    $finalVideoUrl = teacher_upload_file(
                        $_FILES['video_file'],
                        $uploadDirectory,
                        $videoTypes,
                        200 * 1024 * 1024,
                        $uploadedFiles
                    );
                }

                /*
                | Préparer les PDF
                */

                $resourceFiles = [];

                if (isset($_FILES['resources'])) {

                    $files = $_FILES['resources'];

                    if (is_array($files['name'])) {

                        for ($i = 0; $i < count($files['name']); $i++) {

                            if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                                continue;
                            }

                            $resourceFiles[] = [
                                'name' => $files['name'][$i],
                                'type' => $files['type'][$i],
                                'tmp_name' => $files['tmp_name'][$i],
                                'error' => $files['error'][$i],
                                'size' => $files['size'][$i]
                            ];
                        }
                    }
                }

                $pdo->beginTransaction();

                /*
                | Créer la leçon
                */

                $stmt = $pdo->prepare("
                    INSERT INTO lessons (
                        section_id,
                        title,
                        description,
                        content,
                        video_url,
                        duration_minutes,
                        sort_order,
                        is_preview,
                        status,
                        is_archive_addition
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $sectionId,
                    $title,
                    $description ?: null,
                    $content ?: null,
                    $finalVideoUrl,
                    $duration,
                    $sortOrder,
                    $isPreview,
                    $status,
                    $validSection['status'] === 'archived' ? 1 : 0
                ]);

                $lessonId = (int) $pdo->lastInsertId();

                /*
                | Enregistrer les PDF
                */

                $pdfTypes = [
                    'application/pdf' => 'pdf'
                ];

                foreach ($resourceFiles as $resource) {

                    $resourcePath = teacher_upload_file(
                        $resource,
                        $uploadDirectory,
                        $pdfTypes,
                        20 * 1024 * 1024,
                        $uploadedFiles
                    );

                    $resourceTitle = pathinfo(
                        $resource['name'],
                        PATHINFO_FILENAME
                    );

                    $stmt = $pdo->prepare("
                        INSERT INTO lesson_resources (
                            lesson_id,
                            title,
                            file_path,
                            file_type,
                            file_size_bytes
                        )
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $lessonId,
                        $resourceTitle,
                        $resourcePath,
                        'application/pdf',
                        $resource['size']
                    ]);
                }

                $pdo->commit();

                /*
                | Retour au cours concerné
                */

                auth_redirect(
                    'teacher/lessons/index.php?course_id=' .
                    $selectedCourseId . '&created=1'
                );

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                foreach ($uploadedFiles as $filePath) {
                    if (is_file($filePath)) {
                        unlink($filePath);
                    }
                }

                $error = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Une erreur est survenue lors de la création de la leçon.';
            }
        }
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-lesson-form-page">

    <section class="teacher-page-intro">

        <div>
            <span class="teacher-lesson-form-eyebrow">
                ESPACE PÉDAGOGIQUE
            </span>

            <h2>Ajouter une leçon</h2>

            <p>
                Préparez le contenu, la vidéo et les documents
                qui accompagneront votre leçon.
            </p>
        </div>

        <a
            href="<?= e(url(
                'teacher/lessons/index.php' .
                ($selectedCourseId ? '?course_id=' . $selectedCourseId : '')
            )) ?>"
            class="teacher-lesson-form-back"
        >
            ← Retour aux leçons
        </a>

    </section>

    <?php if ($error): ?>

        <div class="teacher-alert teacher-alert-error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <?php if (empty($sections)): ?>

        <section class="teacher-lesson-form-empty">

            <div class="teacher-lesson-form-empty-icon">▤</div>

            <h3>Aucune section disponible</h3>

            <p>
                Vous devez d'abord créer un cours et au moins une section
                avant de pouvoir ajouter une leçon.
            </p>

            <a
                href="<?= e(url('teacher/lessons/index.php')) ?>"
                class="teacher-btn teacher-btn-primary"
            >
                Gérer mes sections
            </a>

        </section>

    <?php else: ?>

        <form
            method="POST"
            enctype="multipart/form-data"
            class="teacher-lesson-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(auth_csrf_token()) ?>"
            >

            <!-- INFORMATIONS GÉNÉRALES -->

            <section class="teacher-lesson-form-card">

                <div class="teacher-lesson-form-card-heading">

                    <div class="teacher-lesson-form-card-icon">01</div>

                    <div>
                        <h3>Informations générales</h3>
                        <p>Définissez le titre et le contenu de votre leçon.</p>
                    </div>

                </div>

                <div class="teacher-lesson-form-fields">

                    <div class="teacher-lesson-form-field full">

                        <label for="section_id">Section *</label>

                        <select id="section_id" name="section_id" required>

                            <option value="">Choisir une section</option>

                            <?php foreach ($sections as $section): ?>

                                <option
                                    value="<?= (int) $section['id'] ?>"
                                    <?= (int) $selectedSectionId === (int) $section['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($section['course_title']) ?>
                                    — <?= e($section['section_title']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="teacher-lesson-form-field full">

                        <label for="title">Titre de la leçon *</label>

                        <input
                            type="text"
                            id="title"
                            name="title"
                            maxlength="200"
                            required
                            value="<?= e($_POST['title'] ?? '') ?>"
                            placeholder="Exemple : Les variables en PHP"
                        >

                    </div>

                    <div class="teacher-lesson-form-field full">

                        <label for="description">Description</label>

                        <textarea
                            id="description"
                            name="description"
                            rows="3"
                            placeholder="Présentez brièvement cette leçon..."
                        ><?= e($_POST['description'] ?? '') ?></textarea>

                    </div>

                    <div class="teacher-lesson-form-field full">

                        <label for="content">Contenu de la leçon</label>

                        <textarea
                            id="content"
                            name="content"
                            rows="8"
                            placeholder="Écrivez ici le contenu pédagogique de votre leçon..."
                        ><?= e($_POST['content'] ?? '') ?></textarea>

                        <small>
                            Vous pouvez rédiger le cours directement ici.
                        </small>

                    </div>

                </div>

            </section>

            <!-- VIDÉO -->

            <section class="teacher-lesson-form-card">

                <div class="teacher-lesson-form-card-heading">

                    <div class="teacher-lesson-form-card-icon">02</div>

                    <div>
                        <h3>Vidéo de la leçon</h3>
                        <p>Ajoutez une vidéo depuis votre ordinateur ou une URL.</p>
                    </div>

                </div>

                <div class="teacher-lesson-form-fields">

                    <div class="teacher-lesson-form-field full">

                        <label for="video_file">Importer une vidéo</label>

                        <input
                            type="file"
                            id="video_file"
                            name="video_file"
                            accept="video/mp4,video/webm,video/ogg,video/quicktime"
                        >

                        <small>
                            Formats autorisés : MP4, WEBM, OGG et MOV.
                            Taille maximale : 200 Mo.
                        </small>

                    </div>

                    <div class="teacher-lesson-form-separator">
                        <span>OU</span>
                    </div>

                    <div class="teacher-lesson-form-field full">

                        <label for="video_url">URL de la vidéo</label>

                        <input
                            type="url"
                            id="video_url"
                            name="video_url"
                            value="<?= e($_POST['video_url'] ?? '') ?>"
                            placeholder="https://..."
                        >

                        <small>
                            Utilisez ce champ pour une vidéo hébergée en ligne.
                        </small>

                    </div>

                </div>

            </section>

            <!-- DOCUMENTS -->

            <section class="teacher-lesson-form-card">

                <div class="teacher-lesson-form-card-heading">

                    <div class="teacher-lesson-form-card-icon">03</div>

                    <div>
                        <h3>Documents complémentaires</h3>
                        <p>Ajoutez des supports PDF pour vos étudiants.</p>
                    </div>

                </div>

                <div class="teacher-lesson-form-field full">

                    <label for="resources">Documents PDF</label>

                    <input
                        type="file"
                        id="resources"
                        name="resources[]"
                        accept=".pdf,application/pdf"
                        multiple
                    >

                    <small>
                        Vous pouvez sélectionner plusieurs fichiers PDF.
                        Taille maximale : 20 Mo par document.
                    </small>

                </div>

            </section>

            <!-- PARAMÈTRES -->

            <section class="teacher-lesson-form-card">

                <div class="teacher-lesson-form-card-heading">

                    <div class="teacher-lesson-form-card-icon">04</div>

                    <div>
                        <h3>Paramètres de publication</h3>
                        <p>Définissez l'ordre, la durée et la visibilité de la leçon.</p>
                    </div>

                </div>

                <div class="teacher-lesson-form-fields">

                    <div class="teacher-lesson-form-field">

                        <label for="duration_minutes">Durée (minutes)</label>

                        <input
                            type="number"
                            id="duration_minutes"
                            name="duration_minutes"
                            min="0"
                            value="<?= e($_POST['duration_minutes'] ?? '0') ?>"
                        >

                    </div>

                    <div class="teacher-lesson-form-field">

                        <label for="sort_order">Ordre de la leçon</label>

                        <input
                            type="number"
                            id="sort_order"
                            name="sort_order"
                            min="0"
                            value="<?= e($_POST['sort_order'] ?? '0') ?>"
                        >

                    </div>

                    <div class="teacher-lesson-form-field full">

                        <label for="status">Statut de la leçon</label>

                        <select id="status" name="status">

                            <option
                                value="draft"
                                <?= ($_POST['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>
                            >
                                Brouillon
                            </option>

                            <option
                                value="published"
                                <?= ($_POST['status'] ?? '') === 'published' ? 'selected' : '' ?>
                            >
                                Publié
                            </option>

                        </select>

                    </div>

                    <div class="teacher-lesson-form-field full">

                        <label class="teacher-lesson-preview-option">

                            <input
                                type="checkbox"
                                name="is_preview"
                                value="1"
                                <?= isset($_POST['is_preview']) ? 'checked' : '' ?>
                            >

                            <span>
                                <strong>Autoriser l'aperçu gratuit</strong>
                                <small>
                                    Cette leçon pourra être consultée gratuitement
                                    selon les règles d'accès de la plateforme.
                                </small>
                            </span>

                        </label>

                    </div>

                </div>

            </section>

            <!-- ACTIONS -->

            <div class="teacher-lesson-form-actions">

                <a
                    href="<?= e(url(
                        'teacher/lessons/index.php' .
                        ($selectedCourseId ? '?course_id=' . $selectedCourseId : '')
                    )) ?>"
                    class="teacher-lesson-form-cancel"
                >
                    Annuler
                </a>

                <button type="submit" class="teacher-btn teacher-btn-primary">
                    Créer la leçon →
                </button>

            </div>

        </form>

    <?php endif; ?>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
