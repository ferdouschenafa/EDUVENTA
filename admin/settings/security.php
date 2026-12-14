
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Sécurité et accès';
$activePage = 'settings_security';

$error = '';

/* Valeurs par défaut */
$settings = [
    'student_registration' => '1',
    'teacher_registration' => '1',
    'password_min_length' => '8'
];

/* Charger les paramètres enregistrés */
$stmt = $pdo->query("
    SELECT setting_key, setting_value
    FROM site_settings
");

$rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

foreach ($settings as $key => $value) {
    if (isset($rows[$key])) {
        $settings[$key] = $rows[$key];
    }
}

/* Enregistrer les paramètres */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $studentRegistration =
            isset($_POST['student_registration']) ? '1' : '0';

        $teacherRegistration =
            isset($_POST['teacher_registration']) ? '1' : '0';

        $passwordMinLength = (int) ($_POST['password_min_length'] ?? 8);

        if ($passwordMinLength < 8 || $passwordMinLength > 32) {

            $error = 'La longueur du mot de passe doit être comprise entre 8 et 32 caractères.';

        } else {

            $newSettings = [
                'student_registration' => $studentRegistration,
                'teacher_registration' => $teacherRegistration,
                'password_min_length' => (string) $passwordMinLength
            ];

            try {

                $pdo->beginTransaction();

                $update = $pdo->prepare("
                    INSERT INTO site_settings
                        (setting_key, setting_value)
                    VALUES
                        (?, ?)
                    ON DUPLICATE KEY UPDATE
                        setting_value = VALUES(setting_value)
                ");

                foreach ($newSettings as $key => $value) {
                    $update->execute([$key, $value]);
                }

                $pdo->commit();

                header('Location: ' . url('admin/settings/security.php?saved=1'));
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = "Une erreur est survenue pendant l'enregistrement.";
            }
        }

        $settings['student_registration'] = $studentRegistration;
        $settings['teacher_registration'] = $teacherRegistration;
        $settings['password_min_length'] = (string) $passwordMinLength;
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="admin-page">

    <?php if ($error): ?>
        <div class="admin-alert admin-alert-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['saved'])): ?>
        <div class="admin-alert admin-alert-success">
            Les paramètres de sécurité ont été enregistrés.
        </div>
    <?php endif; ?>

    <div class="admin-settings-intro">
        <div class="admin-settings-intro-icon">🔐</div>
        <div>
            <h2>Sécurité et contrôle des accès</h2>
            <p>
                Configure les inscriptions et les règles minimales
                de sécurité des comptes EDUVENTA.
            </p>
        </div>
    </div>

    <form method="POST" class="admin-panel admin-security-form">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(auth_csrf_token()) ?>"
        >

        <div class="admin-security-section">

            <div class="admin-security-section-heading">
                <div>
                    <h3>Gestion des inscriptions</h3>
                    <p>Contrôle qui peut créer un compte sur la plateforme.</p>
                </div>
            </div>

            <div class="admin-security-option">
                <div class="admin-security-option-info">
                    <strong>Inscriptions étudiantes</strong>
                    <span>
                        Autoriser les nouveaux étudiants à créer un compte.
                    </span>
                </div>

                <label class="admin-switch">
                    <input
                        type="checkbox"
                        name="student_registration"
                        value="1"
                        <?= $settings['student_registration'] === '1' ? 'checked' : '' ?>
                    >
                    <span class="admin-switch-slider"></span>
                </label>
            </div>

            <div class="admin-security-option">
                <div class="admin-security-option-info">
                    <strong>Candidatures enseignants</strong>
                    <span>
                        Autoriser les enseignants à envoyer une demande
                        pour rejoindre EDUVENTA.
                    </span>
                </div>

                <label class="admin-switch">
                    <input
                        type="checkbox"
                        name="teacher_registration"
                        value="1"
                        <?= $settings['teacher_registration'] === '1' ? 'checked' : '' ?>
                    >
                    <span class="admin-switch-slider"></span>
                </label>
            </div>

        </div>

        <div class="admin-security-section">

            <div class="admin-security-section-heading">
                <div>
                    <h3>Politique des mots de passe</h3>
                    <p>
                        Définis le nombre minimum de caractères
                        pour les nouveaux mots de passe.
                    </p>
                </div>
            </div>

            <div class="admin-form-group admin-password-length">

                <label for="password_min_length">
                    Longueur minimale
                </label>

                <div class="admin-password-length-control">
                    <input
                        type="number"
                        id="password_min_length"
                        name="password_min_length"
                        min="8"
                        max="32"
                        value="<?= e($settings['password_min_length']) ?>"
                        required
                    >

                    <span>caractères minimum</span>
                </div>

                <small>
                    Valeur autorisée : entre 8 et 32 caractères.
                </small>

            </div>

        </div>

        <div class="admin-security-footer">
            <button type="submit" class="admin-btn admin-btn-primary">
                Enregistrer les paramètres
            </button>
        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
