<?php

require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_guest();

$token = $_GET['token'] ?? $_POST['token'] ?? '';

$errors = [];
$reset = null;

if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {

    $stmt = auth_db()->prepare(
        "SELECT id, user_id
         FROM password_resets
         WHERE token_hash = :token_hash
         AND used_at IS NULL
         AND expires_at > NOW()
         LIMIT 1"
    );

    $stmt->execute([
        'token_hash' => hash('sha256', $token)
    ]);

    $reset = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {

        $errors[] = 'Session expirée. Recharge la page.';

    } elseif (!$reset) {

        $errors[] = 'Le lien est invalide ou a expiré.';

    } else {

        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['password_confirmation'] ?? '';

        if (strlen($password) < 8) {
            $errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }

        if ($password !== $confirmation) {
            $errors[] = 'Les mots de passe ne correspondent pas.';
        }

        if (!$errors) {

            $db = auth_db();

            try {

                $db->beginTransaction();

                $update = $db->prepare(
                    "UPDATE users
                     SET password_hash = :password_hash
                     WHERE id = :id"
                );

                $update->execute([
                    'password_hash' => password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    ),
                    'id' => $reset['user_id']
                ]);

                $used = $db->prepare(
                    "UPDATE password_resets
                     SET used_at = NOW()
                     WHERE id = :id"
                );

                $used->execute([
                    'id' => $reset['id']
                ]);

                // Invalider les autres liens de cet utilisateur.
                $delete = $db->prepare(
                    "DELETE FROM password_resets
                     WHERE user_id = :user_id
                     AND id <> :id"
                );

                $delete->execute([
                    'user_id' => $reset['user_id'],
                    'id' => $reset['id']
                ]);

                $db->commit();

                auth_flash(
                    'success',
                    'Ton mot de passe a été modifié avec succès.'
                );

                auth_redirect('auth/login.php');

            } catch (Throwable $e) {

                if ($db->inTransaction()) {
                    $db->rollBack();
                }

                $errors[] = 'Une erreur est survenue. Réessaie.';
            }
        }
    }
}

$authTitle = 'Nouveau mot de passe';

require __DIR__ . '/_header.php';

?>

<section class="auth-card">

    <div class="auth-eyebrow">SÉCURITÉ DU COMPTE</div>

    <h1>Nouveau mot de passe</h1>

    <p class="auth-description">
        Choisis un nouveau mot de passe pour ton compte.
    </p>

    <?php if ($errors): ?>

        <div class="auth-alert error">

            <?php foreach ($errors as $error): ?>

                <p><?= auth_e($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <?php if (!$reset): ?>

        <div class="auth-alert error">
            Ce lien est invalide, expiré ou déjà utilisé.
        </div>

        <div class="auth-bottom">
            <a href="<?= auth_e(auth_url('auth/forgot_password.php')) ?>">
                Demander un nouveau lien
            </a>
        </div>

    <?php else: ?>

        <form method="POST" class="auth-form">

            <input type="hidden"
                   name="_csrf"
                   value="<?= auth_e(auth_csrf_token()) ?>">

            <input type="hidden"
                   name="token"
                   value="<?= auth_e($token) ?>">

            <div class="auth-field">

                <label for="password">Nouveau mot de passe</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

            </div>

            <div class="auth-field">

                <label for="password_confirmation">
                    Confirmer le mot de passe
                </label>

                <input
                    type="password"
                    id="password_confirmation"
                    name="password_confirmation"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

            </div>

            <button type="submit" class="auth-button">
                Enregistrer le nouveau mot de passe
            </button>

        </form>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/_footer.php'; ?>