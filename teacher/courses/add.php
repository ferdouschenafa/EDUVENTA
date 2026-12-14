
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Créer un cours';
$activePage = 'courses';
$error = '';

$uploadDirectory = dirname(__DIR__, 2) . '/uploads/courses/';

$categories = $pdo->query("
    SELECT id, name
    FROM categories
    WHERE status = 'active'
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {

        $title = trim($_POST['title'] ?? '');
        $shortDescription = trim($_POST['short_description'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
        $level = $_POST['level'] ?? 'beginner';
        $language = $_POST['language'] ?? 'fr';
        $isFree = isset($_POST['is_free']) ? 1 : 0;
        $price = $isFree ? 0 : (float) ($_POST['price'] ?? 0);
        $coverImage = null;

        $allowedLevels = ['beginner', 'intermediate', 'advanced', 'all_levels'];
        $allowedLanguages = ['fr', 'ar', 'en'];

        if ($title === '') {
            $error = 'Le titre du cours est obligatoire.';
        } elseif (!in_array($level, $allowedLevels, true)) {
            $error = 'Le niveau sélectionné est invalide.';
        } elseif (!in_array($language, $allowedLanguages, true)) {
            $error = 'La langue sélectionnée est invalide.';
        } elseif ($price < 0) {
            $error = 'Le prix ne peut pas être négatif.';
        }

        // Vérification de la catégorie
        if ($error === '' && $categoryId) {

            $check = $pdo->prepare("
                SELECT COUNT(*)
                FROM categories
                WHERE id = ? AND status = 'active'
            ");

            $check->execute([$categoryId]);

            if (!(int) $check->fetchColumn()) {
                $error = 'La catégorie sélectionnée est invalide.';
            }
        }

        // Vérification et upload de l'image
        if ($error === '' && isset($_FILES['cover_image'])
            && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE) {

            $file = $_FILES['cover_image'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $error = 'Une erreur est survenue pendant l\'envoi de l\'image.';
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                $error = 'L\'image ne doit pas dépasser 5 Mo.';
            } else {

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($file['tmp_name']);

                $allowedImages = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($allowedImages[$mimeType])) {
                    $error = 'Format invalide. Choisissez JPG, PNG ou WEBP.';
                } else {

                    if (!is_dir($uploadDirectory)) {
                        mkdir($uploadDirectory, 0755, true);
                    }

                    if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
                        $error = 'Le dossier de stockage des images est inaccessible.';
                    } else {

                        $fileName = bin2hex(random_bytes(16))
                            . '.' . $allowedImages[$mimeType];

                        if (move_uploaded_file(
                            $file['tmp_name'],
                            $uploadDirectory . $fileName
                        )) {
                            $coverImage = 'uploads/courses/' . $fileName;
                        } else {
                            $error = 'Impossible d\'enregistrer l\'image.';
                        }
                    }
                }
            }
        }

        // Création du cours
        if ($error === '') {

            $slugBase = strtolower(trim($title));
            $slugBase = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slugBase);
            $slugBase = preg_replace('/[^a-z0-9]+/', '-', $slugBase);
            $slugBase = trim($slugBase, '-');

            if ($slugBase === '') {
                $slugBase = 'cours';
            }

            $slug = $slugBase . '-' . bin2hex(random_bytes(4));

            $stmt = $pdo->prepare("
                INSERT INTO courses (
                    teacher_id,
                    category_id,
                    title,
                    slug,
                    short_description,
                    description,
                    cover_image,
                    level,
                    language,
                    price,
                    is_free,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft')
            ");

            $stmt->execute([
                $teacherId,
                $categoryId ?: null,
                $title,
                $slug,
                $shortDescription ?: null,
                $description ?: null,
                $coverImage,
                $level,
                $language,
                $price,
                $isFree
            ]);

            $courseId = (int) $pdo->lastInsertId();

            auth_redirect(
                'teacher/courses/details.php?id=' . $courseId . '&created=1'
            );
        }
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <h2>Créer un nouveau cours</h2>
        <p>Renseignez les informations principales de votre formation.</p>
    </div>

    <a href="<?= e(url('teacher/courses/index.php')) ?>"
       class="teacher-btn teacher-btn-light">
        Retour
    </a>
</div>

<?php if ($error): ?>
    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<section class="teacher-panel">

    <form method="POST" enctype="multipart/form-data">

        <input type="hidden" name="csrf_token"
               value="<?= e(auth_csrf_token()) ?>">

        <div class="teacher-form-group">
            <label for="title">Titre du cours *</label>
            <input type="text" id="title" name="title"
                   maxlength="200" required
                   value="<?= e($_POST['title'] ?? '') ?>"
                   placeholder="Exemple : Introduction à PHP">
        </div>

        <div class="teacher-form-group">
            <label for="short_description">Courte description</label>
            <input type="text" id="short_description"
                   name="short_description" maxlength="500"
                   value="<?= e($_POST['short_description'] ?? '') ?>"
                   placeholder="Présentez votre cours en une phrase">
        </div>

        <div class="teacher-form-group">
            <label for="description">Description complète</label>
            <textarea id="description" name="description"
                      rows="6"><?= e($_POST['description'] ?? '') ?></textarea>
        </div>

        <div class="teacher-form-group">
            <label for="category_id">Catégorie</label>
            <select id="category_id" name="category_id">
                <option value="">Choisir une catégorie</option>

                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"
                        <?= (($_POST['category_id'] ?? '') == $category['id']) ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="teacher-form-group">
            <label for="level">Niveau</label>
            <select id="level" name="level">
                <option value="beginner">Débutant</option>
                <option value="intermediate">Intermédiaire</option>
                <option value="advanced">Avancé</option>
                <option value="all_levels">Tous les niveaux</option>
            </select>
        </div>

        <div class="teacher-form-group">
            <label for="language">Langue du cours</label>
            <select id="language" name="language">
                <option value="fr">Français</option>
                <option value="ar">Arabe</option>
                <option value="en">Anglais</option>
            </select>
        </div>

        <div class="teacher-form-group">
            <label for="cover_image">Image de couverture</label>

            <input
                type="file"
                id="cover_image"
                name="cover_image"
                accept="image/jpeg,image/png,image/webp"
            >

            <small>Formats acceptés : JPG, PNG, WEBP. Taille maximale : 5 Mo.</small>
        </div>

        <div class="teacher-form-group">
            <div class="teacher-checkbox-card">
                <label for="is_free" class="teacher-checkbox-label">
                    <input
                        type="checkbox"
                        name="is_free"
                        value="1"
                        id="is_free"
                        <?= (!isset($_POST['is_free']) && $_SERVER['REQUEST_METHOD'] !== 'POST') || isset($_POST['is_free']) ? 'checked' : '' ?>
                    >
                    <span>
                        <strong>Ce cours est gratuit</strong>
                        <small>Aucun paiement ne sera demandé aux étudiants.</small>
                    </span>
                </label>
            </div>
        </div>

        <div class="teacher-form-group">
            <label for="price">Prix en DA si le cours est payant</label>
            <input type="number" id="price" name="price"
                   min="0" step="0.01"
                   value="<?= e($_POST['price'] ?? '0') ?>">
        </div>

        <button type="submit" class="teacher-btn teacher-btn-primary">
            Créer le cours
        </button>

    </form>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
