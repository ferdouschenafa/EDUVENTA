<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Paramètres généraux';
$activePage = 'settings';

$error = '';

/* Enregistrer les paramètres */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {
        $settings = [
            'site_name' => trim($_POST['site_name'] ?? ''),
            'site_description' => trim($_POST['site_description'] ?? ''),
            'site_logo' => trim($_POST['site_logo'] ?? ''),
            'contact_email' => trim($_POST['contact_email'] ?? ''),
            'default_language' => trim($_POST['default_language'] ?? '')
        ];

        if ($settings['site_name'] === '') {
            $error = 'Le nom du site est obligatoire.';
        } elseif (
            $settings['contact_email'] !== ''
            && !filter_var($settings['contact_email'], FILTER_VALIDATE_EMAIL)
        ) {
            $error = "L'adresse email de contact n'est pas valide.";
        } elseif (!in_array($settings['default_language'], ['fr', 'ar', 'en'], true)) {
            $error = 'Langue sélectionnée invalide.';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value),
                    updated_at = CURRENT_TIMESTAMP
            ");

           foreach ($settings as $key => $value) {

    $check = $pdo->prepare("
        SELECT id
        FROM site_settings
        WHERE setting_key = ?
        LIMIT 1
    ");

    $check->execute([$key]);
    $existingId = $check->fetchColumn();

    if ($existingId) {

        $update = $pdo->prepare("
            UPDATE site_settings
            SET setting_value = ?
            WHERE setting_key = ?
        ");

        $update->execute([$value, $key]);

    } else {

        $insert = $pdo->prepare("
            INSERT INTO site_settings (setting_key, setting_value)
            VALUES (?, ?)
        ");

        $insert->execute([$key, $value]);
    }
}

            header('Location: ' . url('admin/settings/general.php?saved=1'));
            exit;
        }
    }
}

/* Lire les paramètres */
$rows = $pdo->query("
    SELECT setting_key, setting_value
    FROM site_settings
")->fetchAll(PDO::FETCH_KEY_PAIR);

$siteName = $rows['site_name'] ?? 'EDUVENTA';
$siteDescription = $rows['site_description'] ?? '';
$siteLogo = $rows['site_logo'] ?? '';
$contactEmail = $rows['contact_email'] ?? '';
$defaultLanguage = $rows['default_language'] ?? 'fr';

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page">

    <?php if ($error): ?>
        <div class="admin-alert admin-alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (isset($_GET['saved'])): ?>
        <div class="admin-alert admin-alert-success">
            Les paramètres ont été enregistrés avec succès.
        </div>
    <?php endif; ?>

    <div class="admin-panel">
        <div class="admin-panel-header">
            <div>
                <h2>Configuration générale</h2>
                <p>Modifier les informations principales de la plateforme EDUVENTA.</p>
            </div>
        </div>

        <form method="POST" class="admin-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(auth_csrf_token()) ?>"
            >

            <div class="admin-form-group">
                <label for="site_name">Nom du site</label>
                <input
                    type="text"
                    id="site_name"
                    name="site_name"
                    value="<?= e($siteName) ?>"
                    maxlength="150"
                    required
                >
            </div>

            <div class="admin-form-group">
                <label for="site_description">Description du site</label>
                <textarea
                    id="site_description"
                    name="site_description"
                    rows="4"
                ><?= e($siteDescription) ?></textarea>
            </div>

            <div class="admin-form-group">
                <label for="site_logo">Chemin du logo</label>
                <input
                    type="text"
                    id="site_logo"
                    name="site_logo"
                    value="<?= e($siteLogo) ?>"
                    placeholder="assets/images/logo.png"
                >
                <small>Indiquer le chemin du logo déjà présent dans le projet.</small>
            </div>

            <div class="admin-form-group">
                <label for="contact_email">Email de contact</label>
                <input
                    type="email"
                    id="contact_email"
                    name="contact_email"
                    value="<?= e($contactEmail) ?>"
                    placeholder="contact@eduventa.com"
                >
            </div>

            <div class="admin-form-group">
                <label for="default_language">Langue par défaut</label>
                <select id="default_language" name="default_language">
                    <option value="fr" <?= $defaultLanguage === 'fr' ? 'selected' : '' ?>>
                        Français
                    </option>

                    <option value="ar" <?= $defaultLanguage === 'ar' ? 'selected' : '' ?>>
                        Arabe
                    </option>

                    <option value="en" <?= $defaultLanguage === 'en' ? 'selected' : '' ?>>
                        Anglais
                    </option>
                </select>
            </div>

            <button type="submit" class="admin-btn admin-btn-primary">
                Enregistrer les paramètres
            </button>

        </form>
    </div>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>