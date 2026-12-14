
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId) {
    auth_flash('error', 'Identifiant utilisateur invalide.');
    auth_redirect('admin/users/index.php');
}

$stmt = $pdo->prepare(
    "SELECT id, first_name, last_name, email, phone, specialty, bio
     FROM users
     WHERE id = :id
     LIMIT 1"
);

$stmt->execute(['id' => $userId]);

$person = $stmt->fetch();

if (!$person) {
    auth_flash('error', 'Utilisateur introuvable.');
    auth_redirect('admin/users/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {
        $errors[] = 'Votre session a expiré. Veuillez réessayer.';
    } else {

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $specialty = trim($_POST['specialty'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        if ($firstName === '' || $lastName === '') {
            $errors[] = 'Le prénom et le nom sont obligatoires.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Adresse e-mail invalide.';
        }

        if (mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100) {
            $errors[] = 'Le prénom ou le nom est trop long.';
        }

        if (mb_strlen($email) > 190) {
            $errors[] = 'L’adresse e-mail est trop longue.';
        }

        $checkEmail = $pdo->prepare(
            "SELECT id FROM users
             WHERE email = :email AND id != :id
             LIMIT 1"
        );

        $checkEmail->execute([
            'email' => $email,
            'id' => $userId
        ]);

        if ($checkEmail->fetch()) {
            $errors[] = 'Cette adresse e-mail est déjà utilisée.';
        }

        if (!$errors) {

            $update = $pdo->prepare(
                "UPDATE users
                 SET first_name = :first_name,
                     last_name = :last_name,
                     email = :email,
                     phone = :phone,
                     specialty = :specialty,
                     bio = :bio
                 WHERE id = :id"
            );

            $update->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'phone' => $phone !== '' ? $phone : null,
                'specialty' => $specialty !== '' ? $specialty : null,
                'bio' => $bio !== '' ? $bio : null,
                'id' => $userId
            ]);

            auth_flash('success', 'Les informations ont été modifiées.');
            auth_redirect('admin/users/details.php?id=' . $userId);
        }

        $person['first_name'] = $firstName;
        $person['last_name'] = $lastName;
        $person['email'] = $email;
        $person['phone'] = $phone;
        $person['specialty'] = $specialty;
        $person['bio'] = $bio;
    }
}

$pageTitle = 'Modifier utilisateur';
$activePage = 'users';

require dirname(__DIR__) . '/_header.php';

?>

<div class="admin-page-intro">
    <div>
        <h2>Modifier un utilisateur</h2>
        <p>Modifiez les informations du compte.</p>
    </div>
</div>

<section class="admin-panel">

    <?php foreach ($errors as $error): ?>
        <div class="admin-alert admin-alert-error">
            <?= e($error) ?>
        </div>
    <?php endforeach; ?>

    <form method="POST" class="admin-form">

        <input type="hidden" name="_csrf"
               value="<?= e(auth_csrf_token()) ?>">

        <div class="admin-form-grid">

            <div class="form-group">
                <label for="first_name">Prénom</label>
                <input id="first_name" name="first_name"
                       type="text" maxlength="100" required
                       value="<?= e($person['first_name']) ?>">
            </div>

            <div class="form-group">
                <label for="last_name">Nom</label>
                <input id="last_name" name="last_name"
                       type="text" maxlength="100" required
                       value="<?= e($person['last_name']) ?>">
            </div>

            <div class="form-group">
                <label for="email">Adresse e-mail</label>
                <input id="email" name="email"
                       type="email" maxlength="190" required
                       value="<?= e($person['email']) ?>">
            </div>

            <div class="form-group">
                <label for="phone">Téléphone</label>
                <input id="phone" name="phone"
                       type="text" maxlength="30"
                       value="<?= e($person['phone']) ?>">
            </div>

            <div class="form-group form-full">
                <label for="specialty">Spécialité</label>
                <input id="specialty" name="specialty"
                       type="text" maxlength="150"
                       value="<?= e($person['specialty']) ?>">
            </div>

            <div class="form-group form-full">
                <label for="bio">Biographie</label>
                <textarea id="bio" name="bio" rows="5"><?= e($person['bio']) ?></textarea>
            </div>

        </div>

        <div class="admin-form-actions">

            <a href="<?= e(url('admin/users/index.php')) ?>"
               class="admin-btn admin-btn-light">
                Annuler
            </a>

            <button type="submit" class="admin-btn admin-btn-primary">
                Enregistrer les modifications
            </button>

        </div>

    </form>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
