<?php

require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_guest();
require_once dirname(__DIR__) . '/includes/site_settings.php';

$teacherRegistrationEnabled = site_setting('teacher_registration', '1') === '1';

$passwordMinLength = max(
    6,
    min(128, (int) site_setting('password_min_length', '8'))
);
$errors = [];

$firstName = '';
$lastName = '';
$email = '';
$specialty = '';
$phone = '';
$bio = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!$teacherRegistrationEnabled) {

        $errors[] = "Les demandes d'inscription des enseignants sont actuellement fermées.";

    } elseif (!auth_csrf_valid()) {

        $errors[] = 'Session expirée. Recharge la page.';

    } else {

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $specialty = trim($_POST['specialty'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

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

        if ($specialty === '' || mb_strlen($specialty) > 150) {
            $errors[] = 'Indique ta spécialité.';
        }

        if (strlen($phone) > 30) {
            $errors[] = 'Numéro de téléphone trop long.';
        }

        if (mb_strlen($bio) > 2000) {
            $errors[] = 'La présentation ne doit pas dépasser 2000 caractères.';
        }

       if (strlen($password) < $passwordMinLength) {
    $errors[] = "Le mot de passe doit contenir au moins {$passwordMinLength} caractères.";
}

        if ($password !== $confirmation) {
            $errors[] = 'Les mots de passe ne correspondent pas.';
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
                            status,
                            specialty,
                            phone,
                            bio
                        )
                        VALUES
                        (
                            :first_name,
                            :last_name,
                            :email,
                            :password_hash,
                            'teacher',
                            'pending',
                            :specialty,
                            :phone,
                            :bio
                        )";

                $stmt = $db->prepare($sql);

                $stmt->execute([
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $email,
                    'password_hash' => password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    ),
                    'specialty' => $specialty,
                    'phone' => $phone !== '' ? $phone : null,
                    'bio' => $bio !== '' ? $bio : null
                ]);

                auth_flash(
                    'success',
                    'Ta demande a été envoyée. Elle sera examinée par l’administrateur.'
                );

                auth_redirect('auth/login.php');
            }
        }
    }
}

$authTitle = 'Demande enseignant';

require __DIR__ . '/_header.php';

?>

<section class="auth-card auth-wide">

    <div class="auth-eyebrow">REJOINDRE NOS FORMATEURS</div>

    <h1>Devenir enseignant</h1>

    <p class="auth-description">
        Présente ton parcours et ton domaine d'expertise.
        L'équipe EDUVENTA examinera ta demande.
    </p>

    <?php if ($errors): ?>

        <div class="auth-alert error">

            <?php foreach ($errors as $error): ?>

                <p><?= auth_e($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>
     <?php if ($teacherRegistrationEnabled): ?>
    <form method="POST" class="auth-form">

        <input type="hidden"
               name="_csrf"
               value="<?= auth_e(auth_csrf_token()) ?>">

        <div class="auth-grid">

            <div class="auth-field">
                <label for="first_name">Prénom</label>
                <input type="text" id="first_name" name="first_name"
                       maxlength="100" value="<?= auth_e($firstName) ?>" required>
            </div>

            <div class="auth-field">
                <label for="last_name">Nom</label>
                <input type="text" id="last_name" name="last_name"
                       maxlength="100" value="<?= auth_e($lastName) ?>" required>
            </div>

        </div>

        <div class="auth-field">
            <label for="email">Adresse e-mail</label>
            <input type="email" id="email" name="email"
                   maxlength="190" value="<?= auth_e($email) ?>" required>
        </div>

        <div class="auth-grid">

            <div class="auth-field">
                <label for="specialty">Spécialité</label>
                <input type="text" id="specialty" name="specialty"
                       maxlength="150" value="<?= auth_e($specialty) ?>"
                       placeholder="Ex. Informatique" required>
            </div>

            <div class="auth-field">
                <label for="phone">Téléphone (facultatif)</label>
                <input type="text" id="phone" name="phone"
                       maxlength="30" value="<?= auth_e($phone) ?>">
            </div>

        </div>

        <div class="auth-field">
            <label for="bio">Présentation et expérience</label>
            <textarea id="bio" name="bio" maxlength="2000"
                      placeholder="Présente ton parcours et tes compétences."><?= auth_e($bio) ?></textarea>
        </div>

        <div class="auth-grid">

            <div class="auth-field">
                <label for="password">Mot de passe</label>
                <input type="password" id="password" name="password"
                      minlength="<?= $passwordMinLength ?>" autocomplete="new-password" required>
                      <small><?= $passwordMinLength ?> caractères minimum.</small>
            </div>

            <div class="auth-field">
                <label for="password_confirmation">Confirmer le mot de passe</label>
                <input type="password" id="password_confirmation"
                       name="password_confirmation" minlength="8"
                       autocomplete="new-password" required>
            </div>

        </div>

        <div class="auth-note">
            Ton compte sera créé avec le statut « En attente ».
            Tu pourras te connecter après l'approbation de l'administrateur.
        </div>

        <button type="submit" class="auth-button">
            Envoyer ma demande
        </button>

    </form>
    <?php else: ?>

    <div class="auth-alert error">
        <p>Les demandes pour devenir enseignant sont temporairement fermées.</p>
        <p>Merci de revenir plus tard.</p>
    </div>

<?php endif; ?>
    <div class="auth-bottom">
        Tu as déjà un compte ?
        <a href="<?= auth_e(auth_url('auth/login.php')) ?>">
            Se connecter
        </a>
    </div>

</section>

<?php require __DIR__ . '/_footer.php'; ?>