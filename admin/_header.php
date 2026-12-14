
<?php

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/site_settings.php';

$siteName = site_setting('site_name', APP_NAME);
auth_require_role('admin');

$pageTitle = $pageTitle ?? 'Administration';
$activePage = $activePage ?? 'dashboard';

$admin = current_user();
$flash = get_flash();

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | <?= e($siteName) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/responsive.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/admin.css')) ?>?v=5">
    <link rel="stylesheet" href="<?= e(url('assets/css/contact-messages.css')) ?>?v=1">
</head>

<body class="admin-body">

<div class="admin-layout">

    <?php require __DIR__ . '/_sidebar.php'; ?>

    <div class="admin-main">

        <header class="admin-topbar">

            <div>
                <p class="topbar-eyebrow">Espace administrateur</p>
                <h1><?= e($pageTitle) ?></h1>
            </div>

            <div class="topbar-user">

                <div class="topbar-avatar">
                    <?= e(strtoupper(substr($admin['first_name'] ?? 'A', 0, 1))) ?>
                </div>

                <div class="topbar-user-info">
                    <strong>
                        <?= e(($admin['first_name'] ?? '') . ' ' . ($admin['last_name'] ?? '')) ?>
                    </strong>
                    <span>Administrateur</span>
                </div>

            </div>

        </header>

        <main class="admin-content">

            <?php if ($flash): ?>
                <div class="admin-alert admin-alert-<?= e($flash['type']) ?>"
                     role="status">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>
