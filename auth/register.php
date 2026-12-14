<?php

require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_guest();
require_once dirname(__DIR__) . '/includes/site_settings.php';

$studentRegistrationEnabled = site_setting('student_registration', '1') === '1';

$passwordMinLength = max(
    6,
    min(128, (int) site_setting('password_min_length', '8'))
);
$errors = [];

$firstName = '';
$lastName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!$studentRegistrationEnabled) {

        $errors[] = "Les inscriptions des étudiants sont actuellement fermées.";

    } elseif (!auth_csrf_valid()) {

        $errors[] = 'Session expirée. Recharge la page.';

    } else {

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));

        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['password_confirmation'] ?? '';

        if (mb_strlen($firstName) < 2 || mb_strlen($firstName) > 100) {
            $errors[] = 'Prénom invalide.';
        }

        if (mb_strlen($lastName) < 2 || mb_strlen($lastName) > 100) {
            $errors[] = 'Nom invalide.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors[] = 'Adresse e-mail invalide.';
        }

       if (strlen($password) < $passwordMinLength) {
    $errors[] = "Le mot de passe doit contenir au moins {$passwordMinLength} caractères.";
}

        if ($password !== $confirmation) {
            $errors[] = 'Les mots de passe ne correspondent pas.';
        }

        if (!isset($_POST['terms'])) {
            $errors[] = 'Tu dois accepter les conditions d’utilisation.';
        }

        if (empty($errors)) {

            $db = auth_db();

            $check = $db->prepare(
                "SELECT id FROM users WHERE email = :email LIMIT 1"
            );

            $check->execute(['email' => $email]);

            if ($check->fetch()) {

                $errors[] = 'Cette adresse e-mail est déjà utilisée.';

            } else {

                $sql = "INSERT INTO users
                        (
                            first_name,
                            last_name,
                            email,
                            password_hash,
                            role,
                            status
                        )
                        VALUES
                        (
                            :first_name,
                            :last_name,
                            :email,
                            :password_hash,
                            'student',
                            'active'
                        )";

                $stmt = $db->prepare($sql);

                $stmt->execute([
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $email,
                    'password_hash' => password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    )
                ]);

                auth_flash(
                    'success',
                    'Ton compte étudiant a été créé avec succès. Tu peux maintenant te connecter.'
                );

                auth_redirect('auth/login.php');
            }
        }
    }
}

$authTitle = 'Inscription étudiant';

require __DIR__ . '/_header.php';

?>

<section class="auth-card auth-wide">

    <div class="auth-eyebrow">REJOINS EDUVENTA</div>

    <h1>Créer ton compte</h1>

    <p class="auth-description">
        Inscris-toi pour découvrir les formations,
        apprendre et suivre ta progression.
    </p>

    <?php if ($errors): ?>

        <div class="auth-alert error">

            <?php foreach ($errors as $error): ?>

                <p><?= auth_e($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>
    <?php if ($studentRegistrationEnabled): ?>
    <form method="POST" class="auth-form">

        <input type="hidden"
               name="_csrf"
               value="<?= auth_e(auth_csrf_token()) ?>">

        <div class="auth-grid">

            <div class="auth-field">

                <label for="first_name">Prénom</label>

                <input
                    type="text"
                    id="first_name"
                    name="first_name"
                    maxlength="100"
                    value="<?= auth_e($firstName) ?>"
                    required
                >

            </div>

            <div class="auth-field">

                <label for="last_name">Nom</label>

                <input
                    type="text"
                    id="last_name"
                    name="last_name"
                    maxlength="100"
                    value="<?= auth_e($lastName) ?>"
                    required
                >

            </div>

        </div>

        <div class="auth-field">

            <label for="email">Adresse e-mail</label>

            <input
                type="email"
                id="email"
                name="email"
                maxlength="190"
                value="<?= auth_e($email) ?>"
                autocomplete="email"
                required
            >

        </div>

        <div class="auth-grid">

            <div class="auth-field">

                <label for="password">Mot de passe</label>

               <input
    type="password"
    id="password"
    name="password"
    minlength="<?= $passwordMinLength ?>"
    autocomplete="new-password"
    required
>

<small><?= $passwordMinLength ?> caractères minimum.</small>

            </div>

            <div class="auth-field">

                <label for="password_confirmation">
                    Confirmer le mot de passe
                </label>

                <input
                    type="password"
                    id="password_confirmation"
                    name="password_confirmation"
                   minlength="<?= $passwordMinLength ?>"
                    autocomplete="new-password"
                    required
                >

            </div>

        </div>

        <label class="auth-checkbox">

            <input type="checkbox" name="terms" required>

            <span>
                J'accepte les conditions d'utilisation d'EDUVENTA.
            </span>

        </label>

        <button type="submit" class="auth-button">
            Créer mon compte
        </button>

    </form>
    <?php else: ?>

    <div class="auth-alert error">
        <p>Les inscriptions des étudiants sont temporairement fermées.</p>
        <p>Merci de revenir plus tard.</p>
    </div>

<?php endif; ?>
    <div class="auth-bottom">

        Tu as déjà un compte ?

        <a href="<?= auth_e(auth_url('auth/login.php')) ?>">
            Se connecter
        </a>

    </div>

    <div class="auth-bottom">

        Tu souhaites enseigner ?

        <a href="<?= auth_e(auth_url('auth/register_teacher.php')) ?>">
            Déposer une demande enseignant
        </a>

    </div>

</section>

<?php require __DIR__ . '/_footer.php'; ?>