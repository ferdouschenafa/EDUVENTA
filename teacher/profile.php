
<?php

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$userSession = current_user();

$teacherId = (int) $userSession['id'];

$pageTitle = 'Mon profil';
$activePage = 'profile';

$error = '';

/* Récupérer les informations actuelles */
$stmt = $pdo->prepare("
    SELECT first_name, last_name, email, phone,
           specialty, bio, profile_photo, created_at
    FROM users
    WHERE id = ? AND role = 'teacher'
    LIMIT 1
");
$stmt->execute([$teacherId]);

$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    auth_redirect('auth/logout.php');
}

/* Traitement du formulaire */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $specialty = trim($_POST['specialty'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        if ($firstName === '' || $lastName === '') {

            $error = 'Le prénom et le nom sont obligatoires.';

        } else {

            $newPhotoPath = $teacher['profile_photo'] ?? '';
            $photoUploaded = false;
            $oldPhotoPath = $teacher['profile_photo'] ?? '';

            /* Vérifier si une nouvelle photo a été choisie */
            if (
                isset($_FILES['profile_photo']) &&
                $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                $photo = $_FILES['profile_photo'];

                if ($photo['error'] !== UPLOAD_ERR_OK) {

                    $error = 'Erreur lors du téléchargement de la photo.';

                } elseif ($photo['size'] > 5 * 1024 * 1024) {

                    $error = 'La photo ne doit pas dépasser 5 Mo.';

                } else {

                    $allowedTypes = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp'
                    ];

                    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                    $mimeType = $fileInfo->file($photo['tmp_name']);

                    if (!isset($allowedTypes[$mimeType])) {

                        $error = 'Format incorrect. Utilisez JPG, PNG ou WEBP.';

                    } else {

                        $uploadDirectory = dirname(__DIR__) . '/uploads/profiles/';

                        if (!is_dir($uploadDirectory)) {
                            mkdir($uploadDirectory, 0755, true);
                        }

                        $fileName = bin2hex(random_bytes(16))
                            . '.' . $allowedTypes[$mimeType];

                        $destination = $uploadDirectory . $fileName;

                        if (move_uploaded_file(
                            $photo['tmp_name'],
                            $destination
                        )) {

                            $newPhotoPath = 'uploads/profiles/' . $fileName;
                            $photoUploaded = true;

                        } else {

                            $error = 'Impossible d’enregistrer la photo.';
                        }
                    }
                }
            }

            /* Enregistrer les informations si aucune erreur */
            if ($error === '') {

                try {

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET first_name = ?,
                            last_name = ?,
                            phone = ?,
                            specialty = ?,
                            bio = ?,
                            profile_photo = ?
                        WHERE id = ? AND role = 'teacher'
                    ");

                    $stmt->execute([
                        $firstName,
                        $lastName,
                        $phone ?: null,
                        $specialty ?: null,
                        $bio ?: null,
                        $newPhotoPath ?: null,
                        $teacherId
                    ]);

                    /* Supprimer l'ancienne photo après la mise à jour */
                    if (
                        $photoUploaded &&
                        $oldPhotoPath !== '' &&
                        $oldPhotoPath !== $newPhotoPath
                    ) {

                        $oldPhotoFile = dirname(__DIR__) . '/'
                            . ltrim($oldPhotoPath, '/');

                        if (
                            is_file($oldPhotoFile) &&
                            strpos(
                                realpath($oldPhotoFile),
                                realpath(dirname(__DIR__) . '/uploads/profiles/')
                            ) === 0
                        ) {
                            unlink($oldPhotoFile);
                        }
                    }

                    auth_redirect('teacher/profile.php?saved=1');

                } catch (PDOException $e) {

                    /* Supprimer la nouvelle photo si la base échoue */
                    if ($photoUploaded) {
                        $newPhotoFile = dirname(__DIR__) . '/'
                            . $newPhotoPath;

                        if (is_file($newPhotoFile)) {
                            unlink($newPhotoFile);
                        }
                    }

                    $error = 'Une erreur est survenue lors de la mise à jour.';
                }
            }
        }
    }
}

/* Relire les informations pour afficher le formulaire */
$stmt = $pdo->prepare("
    SELECT first_name, last_name, email, phone,
           specialty, bio, profile_photo, created_at
    FROM users
    WHERE id = ? AND role = 'teacher'
    LIMIT 1
");
$stmt->execute([$teacherId]);

$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

$teacherInitial = strtoupper(
    substr($teacher['first_name'] ?? 'T', 0, 1)
);

require __DIR__ . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <h2>Mon profil</h2>
        <p>Gérez vos informations personnelles et professionnelles.</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<?php if (isset($_GET['saved'])): ?>
    <div class="teacher-alert teacher-alert-success">
        Votre profil a été mis à jour.
    </div>
<?php endif; ?>

<section class="teacher-panel">

    <div class="teacher-panel-header">
        <div>
            <h2>Informations personnelles</h2>
            <p>Modifiez les informations de votre compte enseignant.</p>
        </div>
    </div>

    <form method="POST" enctype="multipart/form-data">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(auth_csrf_token()) ?>">

        <!-- Photo de profil -->
        <div class="teacher-profile-photo-section">

            <div class="teacher-profile-photo-preview">

                <?php if (!empty($teacher['profile_photo'])): ?>

                    <img
                        src="<?= e(url($teacher['profile_photo'])) ?>"
                        alt="Photo de profil"
                    >

                <?php else: ?>

                    <span><?= e($teacherInitial) ?></span>

                <?php endif; ?>

            </div>

            <div class="teacher-profile-photo-controls">

                <label for="profile_photo">
                    Photo de profil
                </label>

                <input
                    type="file"
                    id="profile_photo"
                    name="profile_photo"
                    accept="image/jpeg,image/png,image/webp"
                >

                <small>
                    JPG, PNG ou WEBP. Taille maximale : 5 Mo.
                </small>

            </div>

        </div>

        <div class="teacher-form-group">
            <label for="first_name">Prénom</label>
            <input type="text"
                   id="first_name"
                   name="first_name"
                   value="<?= e($teacher['first_name']) ?>"
                   required>
        </div>

        <div class="teacher-form-group">
            <label for="last_name">Nom</label>
            <input type="text"
                   id="last_name"
                   name="last_name"
                   value="<?= e($teacher['last_name']) ?>"
                   required>
        </div>

        <div class="teacher-form-group">
            <label for="email">Adresse e-mail</label>
            <input type="email"
                   id="email"
                   value="<?= e($teacher['email']) ?>"
                   disabled>

            <small>
                L'adresse e-mail ne peut pas être modifiée depuis cette page.
            </small>
        </div>

        <div class="teacher-form-group">
            <label for="phone">Téléphone</label>
            <input type="text"
                   id="phone"
                   name="phone"
                   value="<?= e($teacher['phone'] ?? '') ?>">
        </div>

        <div class="teacher-form-group">
            <label for="specialty">Spécialité</label>
            <input type="text"
                   id="specialty"
                   name="specialty"
                   value="<?= e($teacher['specialty'] ?? '') ?>">
        </div>

        <div class="teacher-form-group">
            <label for="bio">Biographie</label>
            <textarea id="bio"
                      name="bio"><?= e($teacher['bio'] ?? '') ?></textarea>
        </div>

        <button type="submit"
                class="teacher-btn teacher-btn-primary">
            Enregistrer les modifications
        </button>

    </form>

</section>

<?php require __DIR__ . '/_footer.php'; ?>
