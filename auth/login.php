<?php

require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_guest();

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {

        $errors[] = 'Session expirée. Recharge la page et réessaie.';

    } else {

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Adresse e-mail invalide.';
        }

        if ($password === '') {
            $errors[] = 'Le mot de passe est obligatoire.';
        }

        if (empty($errors)) {

            $sql = "SELECT
                        id,
                        first_name,
                        last_name,
                        email,
                        password_hash,
                        role,
                        status,
                        profile_photo
                    FROM users
                    WHERE email = :email
                    LIMIT 1";

            $stmt = auth_db()->prepare($sql);
            $stmt->execute(['email' => $email]);

            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {

                $errors[] = 'E-mail ou mot de passe incorrect.';

            } elseif ($user['status'] === 'pending') {

                $errors[] = 'Ton compte est en attente de validation.';

            } elseif ($user['status'] !== 'active') {

                $errors[] = 'Ton compte est suspendu. Contacte l’administration.';

            } else {

                session_regenerate_id(true);

                $_SESSION['user'] = [
                    'id' => (int)$user['id'],
                    'first_name' => $user['first_name'],
                    'last_name' => $user['last_name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'profile_photo' => $user['profile_photo']
                ];

                $update = auth_db()->prepare(
                    "UPDATE users
                     SET last_login_at = NOW()
                     WHERE id = :id"
                );

              $update->execute(['id' => $user['id']]);

// Enregistrer la connexion dans le journal
auth_log_activity(
    (int) $user['id'],
    'login',
    'user',
    (int) $user['id'],
    [
        'message' => 'Connexion à la plateforme',
        'role' => $user['role']
    ]
);

auth_redirect_by_role($user['role']);
            }
        }
    }
}

$authTitle = 'Connexion';

require __DIR__ . '/_header.php';

?>

<section class="auth-card">

    <div class="auth-eyebrow">BIENVENUE SUR EDUVENTA</div>

    <h1>Content de te revoir !</h1>

    <p class="auth-description">
        Connecte-toi pour accéder à tes cours et retrouver
        ton espace personnel.
    </p>

    <?php if ($errors): ?>

        <div class="auth-alert error">

            <?php foreach ($errors as $error): ?>

                <p><?= auth_e($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <form method="POST" class="auth-form">

        <input type="hidden"
               name="_csrf"
               value="<?= auth_e(auth_csrf_token()) ?>">

        <div class="auth-field">

            <label for="email">Adresse e-mail</label>

            <input
                type="email"
                id="email"
                name="email"
                value="<?= auth_e($email) ?>"
                placeholder="exemple@email.com"
                autocomplete="email"
                required
            >

        </div>

        <div class="auth-field">

            <label for="password">Mot de passe</label>

            <input
                type="password"
                id="password"
                name="password"
                placeholder="Ton mot de passe"
                autocomplete="current-password"
                required
            >

        </div>

        <div class="auth-options">

            <a href="<?= auth_e(auth_url('auth/forgot_password.php')) ?>">
                Mot de passe oublié ?
            </a>

        </div>

        <button type="submit" class="auth-button">
            Se connecter
        </button>

    </form>

    <div class="auth-bottom">

        Tu n'as pas encore de compte ?

        <a href="<?= auth_e(auth_url('auth/register.php')) ?>">
            Créer un compte
        </a>

    </div>

    <div class="auth-bottom">

        Tu souhaites enseigner ?

        <a href="<?= auth_e(auth_url('auth/register_teacher.php')) ?>">
            Devenir enseignant
        </a>

    </div>

</section>

<?php require __DIR__ . '/_footer.php'; ?>