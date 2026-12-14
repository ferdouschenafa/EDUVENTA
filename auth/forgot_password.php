<?php

require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_guest();

$errors = [];
$devLink = null;
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {

        $errors[] = 'Session expirée. Recharge la page.';

    } else {

        $email = strtolower(trim($_POST['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $errors[] = 'Adresse e-mail invalide.';

        } else {

            $db = auth_db();

            $stmt = $db->prepare(
                "SELECT id FROM users WHERE email = :email LIMIT 1"
            );

            $stmt->execute(['email' => $email]);

            $user = $stmt->fetch();

            // Même message, que l'adresse existe ou non.
            $success = true;

            if ($user) {

                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);

                $expires = date(
                    'Y-m-d H:i:s',
                    time() + 3600
                );

                $delete = $db->prepare(
                    "DELETE FROM password_resets
                     WHERE user_id = :user_id
                     OR expires_at < NOW()"
                );

                $delete->execute([
                    'user_id' => $user['id']
                ]);

                $insert = $db->prepare(
                    "INSERT INTO password_resets
                     (user_id, token_hash, expires_at)
                     VALUES
                     (:user_id, :token_hash, :expires_at)"
                );

                $insert->execute([
                    'user_id' => $user['id'],
                    'token_hash' => $tokenHash,
                    'expires_at' => $expires
                ]);

                // Mode développement uniquement.
                $devLink = auth_url(
                    'auth/reset_password.php?token=' . urlencode($token)
                );
            }
        }
    }
}

$authTitle = 'Mot de passe oublié';

require __DIR__ . '/_header.php';

?>

<section class="auth-card">

    <div class="auth-eyebrow">RÉCUPÉRATION DU COMPTE</div>

    <h1>Mot de passe oublié ?</h1>

    <p class="auth-description">
        Saisis ton adresse e-mail pour préparer
        un lien de réinitialisation.
    </p>

    <?php if ($errors): ?>

        <div class="auth-alert error">
            <?php foreach ($errors as $error): ?>
                <p><?= auth_e($error) ?></p>
            <?php endforeach; ?>
        </div>

    <?php endif; ?>

    <?php if ($success): ?>

        <div class="auth-alert success">
            Si cette adresse correspond à un compte,
            un lien de réinitialisation a été préparé.
        </div>

    <?php endif; ?>

    <?php if ($devLink): ?>

        <div class="auth-alert info">

            <strong>Lien de test local :</strong>

            <p>
                <a href="<?= auth_e($devLink) ?>">
                    Ouvrir la page de réinitialisation
                </a>
            </p>

            <small>
                Ce lien est affiché pour les tests locaux.
                Il ne doit pas être affiché ainsi sur un site public.
            </small>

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
                placeholder="exemple@email.com"
                required
            >

        </div>

        <button type="submit" class="auth-button">
            Préparer le lien
        </button>

    </form>

    <div class="auth-bottom">

        <a href="<?= auth_e(auth_url('auth/login.php')) ?>">
            Retour à la connexion
        </a>

    </div>

</section>

<?php require __DIR__ . '/_footer.php'; ?>