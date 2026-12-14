<?php

require_once dirname(__DIR__) . '/includes/auth.php';

$message = 'Le lien de vérification est invalide ou a expiré.';
$type = 'error';

$token = $_GET['token'] ?? '';

if (
    is_string($token)
    && preg_match('/^[a-f0-9]{64}$/', $token)
) {
    $db = auth_db();

    $stmt = $db->prepare(
        "SELECT id, user_id
         FROM email_verifications
         WHERE token_hash = :token_hash
         AND used_at IS NULL
         AND expires_at > NOW()
         LIMIT 1"
    );

    $stmt->execute([
        'token_hash' => hash('sha256', $token)
    ]);

    $verification = $stmt->fetch();

    if ($verification) {

        try {

            $db->beginTransaction();

            $updateUser = $db->prepare(
                "UPDATE users
                 SET email_verified_at = NOW()
                 WHERE id = :id"
            );

            $updateUser->execute([
                'id' => $verification['user_id']
            ]);

            $updateToken = $db->prepare(
                "UPDATE email_verifications
                 SET used_at = NOW()
                 WHERE id = :id"
            );

            $updateToken->execute([
                'id' => $verification['id']
            ]);

            $db->commit();

            $message = 'Ton adresse e-mail a été vérifiée avec succès.';
            $type = 'success';

        } catch (Throwable $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            $message = 'Une erreur est survenue pendant la vérification.';
        }
    }
}

$authTitle = 'Vérification de l’adresse e-mail';

require __DIR__ . '/_header.php';

?>

<section class="auth-card">

    <div class="auth-eyebrow">VÉRIFICATION DU COMPTE</div>

    <h1>Adresse e-mail</h1>

    <div class="auth-alert <?= auth_e($type) ?>">
        <?= auth_e($message) ?>
    </div>

    <div class="auth-bottom">

        <a href="<?= auth_e(auth_url('auth/login.php')) ?>">
            Aller à la connexion
        </a>

    </div>

</section>

<?php require __DIR__ . '/_footer.php'; ?>