
<?php
http_response_code(403);

$pageTitle = 'Accès refusé';

require_once dirname(__DIR__) . '/config/app.php';
require ROOT_PATH . '/includes/header.php';
?>

<main class="container" style="padding:90px 0; text-align:center;">

    <span class="badge badge-danger">
        Erreur 403
    </span>

    <h1>Accès refusé</h1>

    <p class="muted">
        Tu n’as pas l’autorisation d’accéder à cette page.
    </p>

    <a class="btn btn-primary" href="<?= e(url('public/index.php')) ?>">
        Retour à l’accueil
    </a>

</main>

<?php require ROOT_PATH . '/includes/footer.php'; ?>
