<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_course_rules.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];
$lessonId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$lessonId) {
    auth_redirect('teacher/lessons/index.php');
}

$lessonQuery = "
    SELECT l.*, s.course_id, c.title AS course_title, c.status AS course_status
    FROM lessons l
    INNER JOIN course_sections s ON s.id = l.section_id
    INNER JOIN courses c ON c.id = s.course_id
    WHERE l.id = ? AND c.teacher_id = ?
    LIMIT 1
";
$stmt = $pdo->prepare($lessonQuery);
$stmt->execute([$lessonId, $teacherId]);
$lesson = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$lesson) {
    auth_flash('error', 'Leçon introuvable.');
    auth_redirect('teacher/lessons/index.php');
}

$courseForRules = ['status' => $lesson['course_status']];
if (!teacher_course_can_edit_lesson($courseForRules, $lesson)) {
    auth_flash('error', 'Cette leçon ne peut pas être modifiée avec le statut actuel du cours.');
    auth_redirect('teacher/lessons/index.php?course_id=' . (int) $lesson['course_id']);
}

$pageTitle = 'Modifier une leçon';
$activePage = 'lessons';
$error = '';
$uploadDirectory = dirname(__DIR__, 2) . '/uploads/lessons/';
$newUploadedFiles = [];
$filesToDeleteAfterSave = [];

function teacher_edit_upload_file(array $file, array $allowedTypes, int $maxSize, string $directory, array &$newUploadedFiles): string
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Une erreur est survenue pendant l’envoi du fichier.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Fichier envoyé invalide.');
    }
    if ($file['size'] <= 0 || $file['size'] > $maxSize) {
        throw new RuntimeException('Le fichier est vide ou dépasse la taille maximale autorisée.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);
    if (!isset($allowedTypes[$mimeType])) {
        throw new RuntimeException('Le format du fichier n’est pas autorisé.');
    }

    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Impossible de créer le dossier de stockage.');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('Le dossier de stockage n’est pas accessible en écriture.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
    $destination = $directory . $fileName;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Impossible d’enregistrer le fichier.');
    }

    $newUploadedFiles[] = $destination;
    return 'uploads/lessons/' . $fileName;
}

function teacher_edit_normalize_multiple_files(array $files): array
{
    $normalized = [];
    if (!isset($files['name']) || !is_array($files['name'])) {
        return $normalized;
    }
    foreach ($files['name'] as $index => $name) {
        if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $normalized[] = [
            'name' => $name,
            'type' => $files['type'][$index] ?? '',
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$index] ?? 0
        ];
    }
    return $normalized;
}

$resourcesQuery = $pdo->prepare("SELECT id, title, file_path, file_type, file_size_bytes FROM lesson_resources WHERE lesson_id = ? ORDER BY id");
$resourcesQuery->execute([$lessonId]);
$resources = $resourcesQuery->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {
        // Vérifier à nouveau les droits au moment de l'enregistrement.
        $freshStmt = $pdo->prepare($lessonQuery);
        $freshStmt->execute([$lessonId, $teacherId]);
        $freshLesson = $freshStmt->fetch(PDO::FETCH_ASSOC);

        if (!$freshLesson || !teacher_course_can_edit_lesson(['status' => $freshLesson['course_status']], $freshLesson)) {
            $error = 'Le cours a changé de statut. Cette modification n’est plus autorisée.';
        } else {
            $lesson = $freshLesson;
        }

        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $videoUrl = trim($_POST['video_url'] ?? '');
        $duration = filter_var($_POST['duration_minutes'] ?? '0', FILTER_VALIDATE_INT);
        $isPreview = isset($_POST['is_preview']) ? 1 : 0;
        $status = $_POST['status'] ?? 'draft';
        $removeVideo = isset($_POST['remove_video']);
        $videoFileSelected = isset($_FILES['video_file']) && $_FILES['video_file']['error'] !== UPLOAD_ERR_NO_FILE;
        $resourceFiles = isset($_FILES['resources']) ? teacher_edit_normalize_multiple_files($_FILES['resources']) : [];
        $deleteResourceIds = $_POST['delete_resources'] ?? [];

        if (!is_array($deleteResourceIds)) {
            $deleteResourceIds = [];
        }
        $deleteResourceIds = array_values(array_unique(array_filter(array_map('intval', $deleteResourceIds), function ($id) {
            return $id > 0;
        })));

        if ($error !== '') {
            // Ne rien enregistrer si les droits ne sont plus valides.
        } elseif ($title === '') {
            $error = 'Le titre est obligatoire.';
        } elseif ($duration === false || $duration < 0) {
            $error = 'La durée est invalide.';
        } elseif (!in_array($status, ['draft', 'published'], true)) {
            $error = 'Statut invalide.';
        } elseif ($videoUrl !== '' && !filter_var($videoUrl, FILTER_VALIDATE_URL)) {
            $error = 'Le lien vidéo est invalide.';
        } elseif ($videoUrl !== '' && !in_array(strtolower((string) parse_url($videoUrl, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            $error = 'Le lien vidéo doit commencer par http:// ou https://.';
        } elseif ($videoFileSelected && $videoUrl !== '') {
            $error = 'Choisissez une vidéo locale ou une URL, pas les deux.';
        } elseif ($removeVideo && ($videoFileSelected || $videoUrl !== '')) {
            $error = 'Décochez la suppression de la vidéo si vous souhaitez la remplacer.';
        }

        // Vérifier que chaque PDF demandé à la suppression appartient bien à cette leçon.
        if ($error === '' && $deleteResourceIds) {
            $placeholders = implode(',', array_fill(0, count($deleteResourceIds), '?'));
            $checkDelete = $pdo->prepare("SELECT id, file_path FROM lesson_resources WHERE lesson_id = ? AND id IN ($placeholders)");
            $checkDelete->execute(array_merge([$lessonId], $deleteResourceIds));
            $rowsToDelete = $checkDelete->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rowsToDelete as $row) {
                if (str_starts_with((string) $row['file_path'], 'uploads/lessons/')) {
                    $filesToDeleteAfterSave[] = dirname(__DIR__, 2) . '/' . ltrim($row['file_path'], '/');
                }
            }
            $deleteResourceIds = array_column($rowsToDelete, 'id');
        }

        if ($error === '') {
            try {
                $finalVideoUrl = $lesson['video_url'];
                if ($removeVideo) {
                    $finalVideoUrl = null;
                } elseif ($videoFileSelected) {
                    $videoTypes = [
                        'video/mp4' => 'mp4',
                        'video/webm' => 'webm',
                        'video/ogg' => 'ogv',
                        'video/quicktime' => 'mov'
                    ];
                    $finalVideoUrl = teacher_edit_upload_file(
                        $_FILES['video_file'],
                        $videoTypes,
                        200 * 1024 * 1024,
                        $uploadDirectory,
                        $newUploadedFiles
                    );
                } elseif ($videoUrl !== '') {
                    $finalVideoUrl = $videoUrl;
                }

                // Valider tous les PDF avant de commencer la transaction SQL.
                $preparedResources = [];
                $pdfTypes = ['application/pdf' => 'pdf'];
                foreach ($resourceFiles as $resource) {
                    $resourcePath = teacher_edit_upload_file(
                        $resource,
                        $pdfTypes,
                        20 * 1024 * 1024,
                        $uploadDirectory,
                        $newUploadedFiles
                    );
                    $resourceTitle = trim(pathinfo($resource['name'], PATHINFO_FILENAME));
                    $preparedResources[] = [
                        'title' => $resourceTitle !== '' ? $resourceTitle : 'Document PDF',
                        'path' => $resourcePath,
                        'size' => (int) $resource['size']
                    ];
                }

                $pdo->beginTransaction();

                $update = $pdo->prepare("\n                    UPDATE lessons\n                    SET title = ?, description = ?, content = ?, video_url = ?,\n                        duration_minutes = ?, is_preview = ?, status = ?\n                    WHERE id = ?\n                ");
                $update->execute([
                    $title,
                    $description ?: null,
                    $content ?: null,
                    $finalVideoUrl,
                    $duration,
                    $isPreview,
                    $status,
                    $lessonId
                ]);

                if ($deleteResourceIds) {
                    $placeholders = implode(',', array_fill(0, count($deleteResourceIds), '?'));
                    $delete = $pdo->prepare("DELETE FROM lesson_resources WHERE lesson_id = ? AND id IN ($placeholders)");
                    $delete->execute(array_merge([$lessonId], $deleteResourceIds));
                }

                foreach ($preparedResources as $resource) {
                    $insert = $pdo->prepare("\n                        INSERT INTO lesson_resources (lesson_id, title, file_path, file_type, file_size_bytes)\n                        VALUES (?, ?, ?, 'application/pdf', ?)\n                    ");
                    $insert->execute([$lessonId, $resource['title'], $resource['path'], $resource['size']]);
                }

                $pdo->commit();

                // Supprimer les anciens fichiers uniquement après validation SQL.
                $oldVideo = $lesson['video_url'] ?? '';
                $videoWasReplaced = $videoFileSelected || $removeVideo;
                if ($videoWasReplaced && $oldVideo !== '' && str_starts_with($oldVideo, 'uploads/lessons/')) {
                    $oldVideoPath = dirname(__DIR__, 2) . '/' . ltrim($oldVideo, '/');
                    if (is_file($oldVideoPath)) {
                        @unlink($oldVideoPath);
                    }
                }
                foreach ($filesToDeleteAfterSave as $oldFile) {
                    if (is_file($oldFile)) {
                        @unlink($oldFile);
                    }
                }

                auth_redirect('teacher/lessons/index.php?course_id=' . (int) $lesson['course_id'] . '&lesson_updated=1');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($newUploadedFiles as $filePath) {
                    if (is_file($filePath)) {
                        @unlink($filePath);
                    }
                }
                $error = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Une erreur est survenue lors de la modification de la leçon.';
            }
        }
    }

    // Recharger les ressources si l'enregistrement a échoué.
    $resourcesQuery->execute([$lessonId]);
    $resources = $resourcesQuery->fetchAll(PDO::FETCH_ASSOC);
}

$formTitle = $_POST['title'] ?? $lesson['title'];
$formDescription = $_POST['description'] ?? ($lesson['description'] ?? '');
$formContent = $_POST['content'] ?? ($lesson['content'] ?? '');
$formDuration = $_POST['duration_minutes'] ?? $lesson['duration_minutes'];
$formIsPreview = $_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST['is_preview']) : (bool) $lesson['is_preview'];
$formStatus = $_POST['status'] ?? $lesson['status'];

// Une URL externe est affichée dans le champ. Une vidéo locale est affichée comme fichier actuel.
$currentVideo = $lesson['video_url'] ?? '';
$currentVideoIsLocal = str_starts_with($currentVideo, 'uploads/lessons/');
$formVideoUrl = $_POST['video_url'] ?? '';
$postedDeleteResourceIds = $_POST['delete_resources'] ?? [];
if (!is_array($postedDeleteResourceIds)) {
    $postedDeleteResourceIds = [];
}

require dirname(__DIR__) . '/_header.php';
?>

<div class="teacher-page-intro">
    <div>
        <h2>Modifier la leçon</h2>
        <p>Cours : <?= e($lesson['course_title']) ?></p>
    </div>
    <a href="<?= e(url('teacher/lessons/index.php?course_id=' . $lesson['course_id'])) ?>" class="teacher-btn teacher-btn-light">Retour</a>
</div>

<?php if ($error): ?>
    <div class="teacher-alert teacher-alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="teacher-panel">
    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(auth_csrf_token()) ?>">

        <div class="teacher-form-group">
            <label for="title">Titre *</label>
            <input type="text" name="title" id="title" maxlength="200" required value="<?= e($formTitle) ?>">
        </div>

        <div class="teacher-form-group">
            <label for="description">Description</label>
            <textarea name="description" id="description"><?= e($formDescription) ?></textarea>
        </div>

        <div class="teacher-form-group">
            <label for="content">Contenu</label>
            <textarea name="content" id="content" rows="9"><?= e($formContent) ?></textarea>
        </div>

        <div class="teacher-form-group">
            <label>Vidéo actuelle</label>
            <?php if ($currentVideo !== ''): ?>
                <?php if ($currentVideoIsLocal): ?>
                    <p>Une vidéo importée depuis l’ordinateur est associée à cette leçon.</p>
                    <video controls style="display:block;max-width:100%;width:520px;max-height:290px;margin:10px 0;">
                        <source src="<?= e(url($currentVideo)) ?>">
                        Votre navigateur ne prend pas en charge la lecture vidéo.
                    </video>
                <?php else: ?>
                    <p>Vidéo en ligne actuelle : <a href="<?= e($currentVideo) ?>" target="_blank" rel="noopener">Ouvrir la vidéo</a></p>
                <?php endif; ?>
                <label style="display:block;margin:10px 0;">
                    <input type="checkbox" name="remove_video" value="1" <?= isset($_POST['remove_video']) ? 'checked' : '' ?>> Supprimer la vidéo actuelle
                </label>
            <?php else: ?>
                <p>Aucune vidéo associée à cette leçon.</p>
            <?php endif; ?>
        </div>

        <div class="teacher-form-group">
            <label for="video_file">Remplacer / importer une vidéo depuis l’ordinateur</label>
            <input type="file" name="video_file" id="video_file" accept="video/mp4,video/webm,video/ogg,video/quicktime">
            <small>Formats : MP4, WEBM, OGG et MOV. Taille maximale : 200 Mo. Laissez vide pour conserver la vidéo actuelle.</small>
        </div>

        <div class="teacher-form-group">
            <label for="video_url">Ou remplacer par une URL vidéo</label>
            <input type="url" name="video_url" id="video_url" value="<?= e($formVideoUrl) ?>" placeholder="https://...">
            <small>Laissez ce champ vide pour conserver la vidéo actuelle. Si vous saisissez une URL, elle remplacera la vidéo actuelle.</small>
        </div>

        <div class="teacher-form-group">
            <label>Documents PDF déjà associés</label>
            <?php if ($resources): ?>
                <div style="display:grid;gap:10px;margin-top:10px;">
                    <?php foreach ($resources as $resource): ?>
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px;border:1px solid #e5e7eb;border-radius:10px;">
                            <div>
                                <strong><?= e($resource['title']) ?></strong>
                                <div><small><?= number_format(((int) $resource['file_size_bytes']) / 1024, 1, ',', ' ') ?> Ko</small></div>
                                <a href="<?= e(url($resource['file_path'])) ?>" target="_blank" rel="noopener">Ouvrir / télécharger</a>
                            </div>
                            <label>
                                <input type="checkbox" name="delete_resources[]" value="<?= (int) $resource['id'] ?>" <?= in_array((int) $resource['id'], array_map('intval', $postedDeleteResourceIds), true) ? 'checked' : '' ?>> Supprimer ce PDF
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p>Aucun document PDF associé à cette leçon.</p>
            <?php endif; ?>
        </div>

        <div class="teacher-form-group">
            <label for="resources">Ajouter de nouveaux documents PDF</label>
            <input type="file" id="resources" name="resources[]" accept=".pdf,application/pdf" multiple>
            <small>Vous pouvez sélectionner plusieurs PDF. Taille maximale : 20 Mo par document.</small>
        </div>

        <div class="teacher-form-group">
            <label for="duration_minutes">Durée en minutes</label>
            <input type="number" name="duration_minutes" id="duration_minutes" min="0" value="<?= e($formDuration) ?>">
        </div>

        <div class="teacher-form-group">
            <label><input type="checkbox" name="is_preview" value="1" <?= $formIsPreview ? 'checked' : '' ?>> Autoriser l’aperçu gratuit</label>
        </div>

        <div class="teacher-form-group">
            <label for="status">Statut</label>
            <select name="status" id="status">
                <option value="draft" <?= $formStatus === 'draft' ? 'selected' : '' ?>>Brouillon</option>
                <option value="published" <?= $formStatus === 'published' ? 'selected' : '' ?>>Publié</option>
            </select>
        </div>

        <button type="submit" class="teacher-btn teacher-btn-primary">Enregistrer les modifications</button>
    </form>
</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
