<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];
$courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$courseId) {
    auth_redirect('teacher/courses/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND teacher_id = ? LIMIT 1");
$stmt->execute([$courseId, $teacherId]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    auth_flash('error', 'Cours introuvable.');
    auth_redirect('teacher/courses/index.php');
}

// Seuls les brouillons et les cours refusés peuvent être modifiés.
if (!in_array($course['status'], ['draft', 'rejected'], true)) {
    auth_flash('error', 'Ce cours ne peut plus être modifié après sa soumission.');
    auth_redirect('teacher/courses/details.php?id=' . $courseId);
}

$pageTitle = 'Modifier un cours';
$activePage = 'courses';
$error = '';
$uploadDirectory = dirname(__DIR__, 2) . '/uploads/courses/';
$newImagePath = null;
$oldImageToDelete = null;

$categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name")
    ->fetchAll(PDO::FETCH_ASSOC);

$levels = [
    'beginner' => 'Débutant',
    'intermediate' => 'Intermédiaire',
    'advanced' => 'Avancé',
    'all_levels' => 'Tous les niveaux'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {
        $title = trim($_POST['title'] ?? '');
        $shortDescription = trim($_POST['short_description'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
        $level = $_POST['level'] ?? '';
        $language = $_POST['language'] ?? '';
        $isFree = isset($_POST['is_free']) ? 1 : 0;
        $price = $isFree ? 0 : (float) ($_POST['price'] ?? 0);
        $removeImage = isset($_POST['remove_cover_image']);
        $imageSelected = isset($_FILES['cover_image'])
            && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE;

        if ($title === '') {
            $error = 'Le titre du cours est obligatoire.';
        } elseif (!in_array($level, array_keys($levels), true)) {
            $error = 'Niveau invalide.';
        } elseif (!in_array($language, ['fr', 'ar', 'en'], true)) {
            $error = 'Langue invalide.';
        } elseif ($price < 0) {
            $error = 'Le prix ne peut pas être négatif.';
        } elseif ($imageSelected && $removeImage) {
            $error = 'Choisissez une nouvelle image ou la suppression de l’image actuelle, pas les deux.';
        }

        if ($error === '' && $categoryId) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE id = ? AND status = 'active'");
            $check->execute([$categoryId]);
            if (!(int) $check->fetchColumn()) {
                $error = 'Catégorie invalide.';
            }
        }

        if ($error === '' && $imageSelected) {
            $file = $_FILES['cover_image'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $error = 'Une erreur est survenue pendant l’envoi de l’image.';
            } elseif (!is_uploaded_file($file['tmp_name'])) {
                $error = 'Fichier envoyé invalide.';
            } elseif ($file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024) {
                $error = 'L’image doit être valide et ne pas dépasser 5 Mo.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($file['tmp_name']);
                $allowedImages = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($allowedImages[$mimeType])) {
                    $error = 'Format invalide. Choisissez JPG, PNG ou WEBP.';
                } else {
                    if (!is_dir($uploadDirectory)
                        && !mkdir($uploadDirectory, 0755, true)
                        && !is_dir($uploadDirectory)) {
                        $error = 'Impossible de créer le dossier des images.';
                    } elseif (!is_writable($uploadDirectory)) {
                        $error = 'Le dossier des images n’est pas accessible en écriture.';
                    } else {
                        $fileName = bin2hex(random_bytes(16)) . '.' . $allowedImages[$mimeType];
                        if (move_uploaded_file($file['tmp_name'], $uploadDirectory . $fileName)) {
                            $newImagePath = 'uploads/courses/' . $fileName;
                        } else {
                            $error = 'Impossible d’enregistrer la nouvelle image.';
                        }
                    }
                }
            }
        }

        if ($error === '') {
            $coverImage = $course['cover_image'];
            if ($newImagePath !== null) {
                $coverImage = $newImagePath;
            } elseif ($removeImage) {
                $coverImage = null;
            }

            try {
                $update = $pdo->prepare("\n                    UPDATE courses\n                    SET category_id = ?, title = ?, short_description = ?, description = ?,\n                        cover_image = ?, level = ?, language = ?, price = ?, is_free = ?\n                    WHERE id = ? AND teacher_id = ?\n                ");
                $update->execute([
                    $categoryId ?: null,
                    $title,
                    $shortDescription ?: null,
                    $description ?: null,
                    $coverImage,
                    $level,
                    $language,
                    $price,
                    $isFree,
                    $courseId,
                    $teacherId
                ]);

                if (($newImagePath !== null || $removeImage) && !empty($course['cover_image'])) {
                    $oldImageToDelete = dirname(__DIR__, 2) . '/' . ltrim($course['cover_image'], '/');
                }

                if ($oldImageToDelete && is_file($oldImageToDelete)) {
                    // Suppression de l'ancienne image uniquement après la mise à jour SQL.
                    @unlink($oldImageToDelete);
                }

                auth_redirect('teacher/courses/details.php?id=' . $courseId . '&updated=1');
            } catch (Throwable $exception) {
                if ($newImagePath !== null) {
                    $newFile = dirname(__DIR__, 2) . '/' . $newImagePath;
                    if (is_file($newFile)) {
                        @unlink($newFile);
                    }
                }
                $error = 'Une erreur est survenue lors de la modification du cours.';
            }
        }
    }
}

// Valeurs à afficher après une erreur de validation.
$formTitle = $_POST['title'] ?? $course['title'];
$formShortDescription = $_POST['short_description'] ?? ($course['short_description'] ?? '');
$formDescription = $_POST['description'] ?? ($course['description'] ?? '');
$formCategoryId = $_POST['category_id'] ?? ($course['category_id'] ?? '');
$formLevel = $_POST['level'] ?? $course['level'];
$formLanguage = $_POST['language'] ?? $course['language'];
$formIsFree = $_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST['is_free']) : (bool) $course['is_free'];
$formPrice = $_POST['price'] ?? $course['price'];

require dirname(__DIR__) . '/_header.php';
?>

<div class="teacher-page-intro">
    <div>
        <h2>Modifier le cours</h2>
        <p>Modifiez les informations de votre formation.</p>
    </div>
    <a href="<?= e(url('teacher/courses/details.php?id=' . $courseId)) ?>" class="teacher-btn teacher-btn-light">Retour</a>
</div>

<?php if ($error): ?>
    <div class="teacher-alert teacher-alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="teacher-panel">
    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(auth_csrf_token()) ?>">

        <div class="teacher-form-group">
            <label for="title">Titre du cours *</label>
            <input type="text" id="title" name="title" required maxlength="200" value="<?= e($formTitle) ?>">
        </div>

        <div class="teacher-form-group">
            <label for="short_description">Courte description</label>
            <input type="text" id="short_description" name="short_description" maxlength="500" value="<?= e($formShortDescription) ?>">
        </div>

        <div class="teacher-form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description"><?= e($formDescription) ?></textarea>
        </div>

        <div class="teacher-form-group">
            <label for="category_id">Catégorie</label>
            <select id="category_id" name="category_id">
                <option value="">Sans catégorie</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>" <?= (string) $formCategoryId === (string) $category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="teacher-form-group">
            <label for="level">Niveau</label>
            <select id="level" name="level">
                <?php foreach ($levels as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $formLevel === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="teacher-form-group">
            <label for="language">Langue</label>
            <select id="language" name="language">
                <option value="fr" <?= $formLanguage === 'fr' ? 'selected' : '' ?>>Français</option>
                <option value="ar" <?= $formLanguage === 'ar' ? 'selected' : '' ?>>Arabe</option>
                <option value="en" <?= $formLanguage === 'en' ? 'selected' : '' ?>>Anglais</option>
            </select>
        </div>

        <div class="teacher-form-group">
            <label>Image de couverture actuelle</label>
            <?php if (!empty($course['cover_image'])): ?>
                <div style="margin:10px 0;">
                    <img src="<?= e(url($course['cover_image'])) ?>" alt="Image actuelle du cours" style="display:block;max-width:260px;max-height:170px;object-fit:cover;border-radius:12px;">
                </div>
            <?php else: ?>
                <p>Aucune image de couverture actuellement.</p>
            <?php endif; ?>
            <label for="cover_image">Choisir une nouvelle image</label>
            <input type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp">
            <small>Formats acceptés : JPG, PNG et WEBP. Taille maximale : 5 Mo. Laissez vide pour conserver l’image actuelle.</small>
            <?php if (!empty($course['cover_image'])): ?>
                <label style="display:block;margin-top:10px;">
                    <input type="checkbox" name="remove_cover_image" value="1" <?= isset($_POST['remove_cover_image']) ? 'checked' : '' ?>>
                    Supprimer l’image actuelle
                </label>
            <?php endif; ?>
        </div>

        <div class="teacher-form-group">
            <label><input type="checkbox" name="is_free" value="1" <?= $formIsFree ? 'checked' : '' ?>> Cours gratuit</label>
        </div>

        <div class="teacher-form-group">
            <label for="price">Prix en DA</label>
            <input type="number" id="price" name="price" min="0" step="0.01" value="<?= e($formPrice) ?>">
        </div>

        <button type="submit" class="teacher-btn teacher-btn-primary">Enregistrer les modifications</button>
    </form>
</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
