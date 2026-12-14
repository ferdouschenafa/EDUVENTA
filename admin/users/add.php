
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Ajouter un utilisateur';
$activePage = 'users_add';

$errors = [];

$firstName = '';
$lastName = '';
$email = '';
$phone = '';
$role = 'student';
$status = 'active';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {
        $errors[] = 'Votre session a expiré. Veuillez réessayer.';
    } else {

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? 'student';
        $status = $_POST['status'] ?? 'active';

        $password = $_POST['password'] ?? '';
        $passwordConfirmation = $_POST['password_confirmation'] ?? '';

        if ($firstName === '' || $lastName === '') {
            $errors[] = 'Le prénom et le nom sont obligatoires.';
        }

        if (mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100) {
            $errors[] = 'Le prénom et le nom ne doivent pas dépasser 100 caractères.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Veuillez saisir une adresse e-mail valide.';
        }

        if (mb_strlen($email) > 190) {
            $errors[] = 'L’adresse e-mail est trop longue.';
        }

        if ($phone !== '' && mb_strlen($phone) > 30) {
            $errors[] = 'Le numéro de téléphone est trop long.';
        }

        if (!in_array($role, ['student', 'teacher'], true)) {
            $errors[] = 'Le rôle sélectionné est invalide.';
        }

        if (!in_array($status, ['active', 'pending', 'suspended'], true)) {
            $errors[] = 'Le statut sélectionné est invalide.';
        }

        if (strlen($password) < 8) {
            $errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }

        if ($password !== $passwordConfirmation) {
            $errors[] = 'Les deux mots de passe ne correspondent pas.';
        }

        $checkEmail = $pdo->prepare(
            "SELECT id FROM users WHERE email = :email LIMIT 1"
        );

        $checkEmail->execute(['email' => $email]);

        if ($checkEmail->fetch()) {
            $errors[] = 'Cette adresse e-mail est déjà utilisée.';
        }

        if (!$errors) {

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "INSERT INTO users (
                    first_name,
                    last_name,
                    email,
                    password_hash,
                    role,
                    phone,
                    status
                ) VALUES (
                    :first_name,
                    :last_name,
                    :email,
                    :password_hash,
                    :role,
                    :phone,
                    :status
                )"
            );

            $stmt->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password_hash' => $passwordHash,
                'role' => $role,
                'phone' => $phone !== '' ? $phone : null,
                'status' => $status
            ]);

            auth_flash('success', 'Le compte utilisateur a été créé avec succès.');
            auth_redirect('admin/users/index.php');
        }
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<section class="admin-page-intro">
    <div>
        <h2>Créer un compte</h2>
        <p>Ajoutez un nouvel étudiant ou enseignant à EDUVENTA.</p>
    </div>

    <a href="<?= e(url('admin/users/index.php')) ?>"
       class="admin-btn admin-btn-light">
        Retour aux utilisateurs
    </a>
</section>

<section class="admin-panel admin-user-form-panel">

    <?php foreach ($errors as $error): ?>
        <div class="admin-alert admin-alert-error">
            <?= e($error) ?>
        </div>
    <?php endforeach; ?>

    <form method="POST" class="admin-form">

        <input type="hidden" name="_csrf"
               value="<?= e(auth_csrf_token()) ?>">

        <div class="admin-form-section">
            <h3>Informations personnelles</h3>
            <p>Renseignez les informations du nouvel utilisateur.</p>
        </div>

        <div class="admin-form-grid">

            <div class="form-group">
                <label for="first_name">Prénom *</label>
                <input
                    type="text"
                    id="first_name"
                    name="first_name"
                    maxlength="100"
                    required
                    value="<?= e($firstName) ?>"
                >
            </div>

            <div class="form-group">
                <label for="last_name">Nom *</label>
                <input
                    type="text"
                    id="last_name"
                    name="last_name"
                    maxlength="100"
                    required
                    value="<?= e($lastName) ?>"
                >
            </div>

            <div class="form-group">
                <label for="email">Adresse e-mail *</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="190"
                    required
                    value="<?= e($email) ?>"
                >
            </div>

            <div class="form-group">
                <label for="phone">Téléphone</label>
                <input
                    type="text"
                    id="phone"
                    name="phone"
                    maxlength="30"
                    value="<?= e($phone) ?>"
                >
            </div>

        </div>

        <div class="admin-form-section admin-user-form-separator">
            <h3>Accès à la plateforme</h3>
            <p>Définissez le rôle, le statut et le mot de passe du compte.</p>
        </div>

        <div class="admin-form-grid">

            <div class="form-group">
                <label for="role">Rôle *</label>
                <select name="role" id="role" required>
                    <option value="student" <?= $role === 'student' ? 'selected' : '' ?>>
                        Étudiant
                    </option>
                    <option value="teacher" <?= $role === 'teacher' ? 'selected' : '' ?>>
                        Enseignant
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="status">Statut du compte *</label>
                <select name="status" id="status" required>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>
                        Actif
                    </option>
                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>
                        En attente
                    </option>
                    <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>
                        Suspendu
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="password">Mot de passe *</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >
                <small>8 caractères minimum.</small>
            </div>

            <div class="form-group">
                <label for="password_confirmation">Confirmer le mot de passe *</label>
                <input
                    type="password"
                    id="password_confirmation"
                    name="password_confirmation"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >
            </div>

        </div>

        <div class="admin-form-actions">

            <a href="<?= e(url('admin/users/index.php')) ?>"
               class="admin-btn admin-btn-light">
                Annuler
            </a>

            <button type="submit" class="admin-btn admin-btn-primary">
                Créer le compte
            </button>

        </div>

    </form>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
