
<?php

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) (current_user()['id'] ?? 0);

$pageTitle = 'Mon profil';
$activePage = 'profile';

$error = '';

/*
|--------------------------------------------------------------------------
| Fonction pour récupérer les informations de l'étudiant
|--------------------------------------------------------------------------
*/

function student_get_profile(PDO $pdo, int $studentId): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            id,
            first_name,
            last_name,
            email,
            phone,
            bio,
            profile_photo,
            created_at
        FROM users
        WHERE id = ?
          AND role = 'student'
        LIMIT 1
    ");

    $stmt->execute([$studentId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    return $student ?: null;
}

/*
|--------------------------------------------------------------------------
| Informations actuelles
|--------------------------------------------------------------------------
*/

$student = student_get_profile($pdo, $studentId);

if (!$student) {
    auth_redirect('auth/logout.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Modifier le profil
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        if ($firstName === '' || $lastName === '') {

            $error = 'Le prénom et le nom sont obligatoires.';

        } elseif (
            mb_strlen($firstName) > 100 ||
            mb_strlen($lastName) > 100
        ) {

            $error = 'Le prénom et le nom ne doivent pas dépasser 100 caractères.';

        } elseif (mb_strlen($phone) > 30) {

            $error = 'Le numéro de téléphone ne doit pas dépasser 30 caractères.';

        } else {

            $oldPhotoPath = $student['profile_photo'] ?? null;
            $newPhotoPath = $oldPhotoPath;
            $photoUploaded = false;

            /*
            |--------------------------------------------------------------------------
            | Télécharger une nouvelle photo
            |--------------------------------------------------------------------------
            */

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
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];

                    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                    $mimeType = $fileInfo->file($photo['tmp_name']);

                    if (!isset($allowedTypes[$mimeType])) {

                        $error = 'Format incorrect. Utilisez JPG, PNG ou WEBP.';

                    } else {

                        $uploadDirectory = ROOT_PATH . '/uploads/profiles/';

                        if (
                            !is_dir($uploadDirectory) &&
                            !mkdir($uploadDirectory, 0755, true) &&
                            !is_dir($uploadDirectory)
                        ) {

                            $error = 'Impossible de créer le dossier des photos.';

                        } else {

                            $fileName = bin2hex(random_bytes(16))
                                . '.' . $allowedTypes[$mimeType];

                            $destination = $uploadDirectory . $fileName;

                            if (
                                move_uploaded_file(
                                    $photo['tmp_name'],
                                    $destination
                                )
                            ) {

                                $newPhotoPath = 'uploads/profiles/' . $fileName;
                                $photoUploaded = true;

                            } else {

                                $error = 'Impossible d’enregistrer la photo.';
                            }
                        }
                    }
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Enregistrer les informations
            |--------------------------------------------------------------------------
            */

            if ($error === '') {

                try {

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET
                            first_name = ?,
                            last_name = ?,
                            phone = ?,
                            bio = ?,
                            profile_photo = ?
                        WHERE id = ?
                          AND role = 'student'
                    ");

                    $stmt->execute([
                        $firstName,
                        $lastName,
                        $phone !== '' ? $phone : null,
                        $bio !== '' ? $bio : null,
                        $newPhotoPath,
                        $studentId
                    ]);

                    /*
                    |--------------------------------------------------------------------------
                    | Supprimer l'ancienne photo après la mise à jour
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $photoUploaded &&
                        $oldPhotoPath &&
                        $oldPhotoPath !== $newPhotoPath
                    ) {

                        $oldFile = ROOT_PATH . '/'
                            . ltrim($oldPhotoPath, '/');

                        $uploadRoot = realpath(
                            ROOT_PATH . '/uploads/profiles'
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
                        'Votre profil a été mis à jour avec succès.'
                    );

                    auth_redirect('student/profile.php');
                    exit;

                } catch (PDOException $exception) {

                    /*
                    | Supprimer la nouvelle photo si la mise à jour échoue
                    */

                    if ($photoUploaded && $newPhotoPath) {

                        $newFile = ROOT_PATH . '/' . $newPhotoPath;

                        if (is_file($newFile)) {
                            unlink($newFile);
                        }
                    }

                    $error = 'Une erreur est survenue lors de la mise à jour du profil.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Recharger les informations après modification
|--------------------------------------------------------------------------
*/

$student = student_get_profile($pdo, $studentId);

if (!$student) {
    auth_redirect('auth/logout.php');
    exit;
}

$studentInitial = strtoupper(
    substr($student['first_name'] ?? 'E', 0, 1)
);

$studentCreatedAt = $student['created_at'] ?? null;

$memberSince = 'Date inconnue';

if ($studentCreatedAt) {

    $timestamp = strtotime($studentCreatedAt);

    if ($timestamp !== false) {
        $memberSince = date('d/m/Y', $timestamp);
    }
}

/*
|--------------------------------------------------------------------------
| Header
|--------------------------------------------------------------------------
*/

require __DIR__ . '/_header.php';

?>

<div class="student-page-intro">

    <div>

        <h2>Mon profil</h2>

        <p>
            Gérez vos informations personnelles et votre compte étudiant.
        </p>

    </div>

</div>

<?php if ($error !== ''): ?>

    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<section class="teacher-panel student-profile-panel">

    <div class="teacher-panel-header">

        <div>

            <h2>Informations personnelles</h2>

            <p>Modifiez les informations de votre compte.</p>

        </div>

    </div>

    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(auth_csrf_token()) ?>"
        >

        <!-- Photo -->
        <div class="teacher-profile-photo-section">

            <div class="teacher-profile-photo-preview">

                <?php if (!empty($student['profile_photo'])): ?>

                    <img
                        src="<?= e(url($student['profile_photo'])) ?>"
                        alt="Photo de profil"
                    >

                <?php else: ?>

                    <span><?= e($studentInitial) ?></span>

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

            <input
                type="text"
                id="first_name"
                name="first_name"
                maxlength="100"
                value="<?= e($student['first_name'] ?? '') ?>"
                required
            >

        </div>

        <div class="teacher-form-group">

            <label for="last_name">Nom</label>

            <input
                type="text"
                id="last_name"
                name="last_name"
                maxlength="100"
                value="<?= e($student['last_name'] ?? '') ?>"
                required
            >

        </div>

        <div class="teacher-form-group">

            <label for="email">Adresse e-mail</label>

            <input
                type="email"
                id="email"
                value="<?= e($student['email'] ?? '') ?>"
                disabled
            >

            <small>
                L'adresse e-mail ne peut pas être modifiée depuis cette page.
            </small>

        </div>

        <div class="teacher-form-group">

            <label for="phone">Téléphone</label>

            <input
                type="text"
                id="phone"
                name="phone"
                maxlength="30"
                value="<?= e($student['phone'] ?? '') ?>"
                placeholder="Votre numéro de téléphone"
            >

        </div>

        <div class="teacher-form-group">

            <label for="bio">À propos de moi</label>

            <textarea
                id="bio"
                name="bio"
                rows="5"
                placeholder="Présentez-vous en quelques lignes..."
            ><?= e($student['bio'] ?? '') ?></textarea>

        </div>

        <div class="student-profile-account-info">

            <span>
                <i class="fa-regular fa-calendar"></i>
                Membre depuis
            </span>

            <strong>
                <?= e($memberSince) ?>
            </strong>

        </div>

        <button
            type="submit"
            class="teacher-btn teacher-btn-primary"
        >

            <i class="fa-solid fa-floppy-disk"></i>

            Enregistrer les modifications

        </button>

    </form>

</section>

<?php require __DIR__ . '/_footer.php'; ?>
