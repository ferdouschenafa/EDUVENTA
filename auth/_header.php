<?php

require_once dirname(__DIR__) . '/includes/auth.php';

$authTitle = $authTitle ?? 'Authentification';
$flash = auth_get_flash();

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= auth_e($authTitle) ?> | EDUVENTA
    </title>

    <link rel="stylesheet"
          href="<?= auth_e(auth_url('assets/css/auth.css')) ?>">
</head>

<body class="auth-page">

<header class="auth-navbar">

    <a href="<?= auth_e(auth_url('public/index.php')) ?>"
       class="auth-logo">
        EDU<span>VENTA</span>
    </a>

    <a href="<?= auth_e(auth_url('public/index.php')) ?>"
       class="auth-home-link">
        Retour à l'accueil
    </a>

</header>

<main class="auth-main">

    <?php if ($flash): ?>

        <div class="auth-alert <?= auth_e($flash['type']) ?>">
            <?= auth_e($flash['message']) ?>
        </div>

    <?php endif; ?>