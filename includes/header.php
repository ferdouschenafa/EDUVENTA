
<?php

/* =====================================================
   1. CHARGEMENT DES FONCTIONS
===================================================== */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/site_settings.php';

$siteName = site_setting('site_name', APP_NAME);
$siteDescription = site_setting(
    'site_description',
    "Plateforme d'apprentissage en ligne."
);
$siteLanguage = site_setting('default_language', 'fr');

if (!in_array($siteLanguage, ['fr', 'ar', 'en'], true)) {
    $siteLanguage = 'fr';
}

if (file_exists(__DIR__ . '/functions.php')) {
    require_once __DIR__ . '/functions.php';
}


/* =====================================================
   2. INFORMATIONS DE LA PAGE
===================================================== */

$pageTitle = $pageTitle ?? $siteName;
$activePage = $activePage ?? '';

$user = current_user();
$flash = get_flash();


/* =====================================================
   3. INFORMATIONS DE L'UTILISATEUR
===================================================== */

$userName = '';

if ($user) {
    $userName = trim(
        ($user['first_name'] ?? '') . ' ' .
        ($user['last_name'] ?? '')
    );
}

?>

<!DOCTYPE html>
<html lang="<?= e($siteLanguage) ?>" dir="<?= $siteLanguage === 'ar' ? 'rtl' : 'ltr' ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="<?= e($siteDescription) ?>">

    <meta name="theme-color" content="#6C4DE6">

   <title><?= e($pageTitle) ?> | <?= e($siteName) ?></title>


    <!-- Google Fonts -->

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">


    <!-- CSS principal -->

    <link rel="stylesheet"
          href="<?= e(url('assets/css/style.css')) ?>">

    <link rel="stylesheet"
          href="<?= e(url('assets/css/responsive.css')) ?>">

    <?php if (isset($extraCss) && is_array($extraCss)): ?>

        <?php foreach ($extraCss as $css): ?>

            <link rel="stylesheet"
                  href="<?= e(url($css)) ?>">

        <?php endforeach; ?>

    <?php endif; ?>

</head>


<body>


<!-- =====================================================
     MESSAGES TEMPORAIRES
===================================================== -->

<?php if ($flash): ?>

    <div class="flash flash-<?= e($flash['type']) ?>"
         role="status">

        <?= e($flash['message']) ?>

    </div>

<?php endif; ?>


<!-- =====================================================
     DÉBUT DU CONTENU PRINCIPAL
===================================================== -->

<main id="main-content">
