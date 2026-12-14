
<?php

/* =====================================================
   1. GESTION DE LA SESSION
===================================================== */

if (session_status() !== PHP_SESSION_ACTIVE) {

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}


/* =====================================================
   2. CONNEXION À LA BASE DE DONNÉES
===================================================== */

if (!function_exists('auth_db')) {

    function auth_db(): PDO
    {
        static $connection = null;

        if ($connection instanceof PDO) {
            return $connection;
        }

        require_once dirname(__DIR__) . '/config/database.php';

        // Recherche de la connexion PDO
        if (isset($pdo) && $pdo instanceof PDO) {

            $connection = $pdo;

        } elseif (isset($conn) && $conn instanceof PDO) {

            $connection = $conn;

        } elseif (isset($db) && $db instanceof PDO) {

            $connection = $db;

        } elseif (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {

            $connection = $GLOBALS['pdo'];

        } elseif (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof PDO) {

            $connection = $GLOBALS['conn'];

        } elseif (isset($GLOBALS['db']) && $GLOBALS['db'] instanceof PDO) {

            $connection = $GLOBALS['db'];
        }

        if (!$connection instanceof PDO) {

            throw new RuntimeException(
                'Connexion PDO introuvable. Vérifie config/database.php.'
            );
        }

        $connection->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        $connection->setAttribute(
            PDO::ATTR_DEFAULT_FETCH_MODE,
            PDO::FETCH_ASSOC
        );

        return $connection;
    }
}


/* =====================================================
   3. PROTECTION DES DONNÉES HTML
===================================================== */

if (!function_exists('auth_e')) {

    function auth_e($value): string
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}


/* =====================================================
   4. ADRESSE DE BASE DU PROJET
===================================================== */

if (!function_exists('auth_url')) {

    function auth_url(string $path = ''): string
    {
        return '/eduventa/' . ltrim($path, '/');
    }
}


/* =====================================================
   5. PROTECTION CSRF
===================================================== */

if (!function_exists('auth_csrf_token')) {

    function auth_csrf_token(): string
    {
        if (empty($_SESSION['auth_csrf'])) {

            $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['auth_csrf'];
    }
}


if (!function_exists('auth_csrf_valid')) {

    function auth_csrf_valid(): bool
    {
        return isset($_POST['_csrf'], $_SESSION['auth_csrf'])
            && is_string($_POST['_csrf'])
            && hash_equals(
                $_SESSION['auth_csrf'],
                $_POST['_csrf']
            );
    }
}


/* =====================================================
   6. REDIRECTION
===================================================== */

if (!function_exists('auth_redirect')) {

    function auth_redirect(string $path): void
    {
        header('Location: ' . auth_url($path));
        exit;
    }
}


/* =====================================================
   7. MESSAGES TEMPORAIRES
===================================================== */

if (!function_exists('auth_flash')) {

    function auth_flash(string $type, string $message): void
    {
        $_SESSION['auth_flash'] = [
            'type' => $type,
            'message' => $message
        ];
    }
}


if (!function_exists('auth_get_flash')) {

    function auth_get_flash(): ?array
    {
        $flash = $_SESSION['auth_flash'] ?? null;

        unset($_SESSION['auth_flash']);

        return $flash;
    }
}


/* =====================================================
   8. INFORMATIONS DE L'UTILISATEUR CONNECTÉ
===================================================== */

if (!function_exists('current_user')) {

    function current_user(): ?array
    {
        if (
            isset($_SESSION['user'])
            && is_array($_SESSION['user'])
        ) {
            return $_SESSION['user'];
        }

        return null;
    }
}


/* =====================================================
   9. VÉRIFIER LA CONNEXION
===================================================== */

if (!function_exists('auth_logged_in')) {

    function auth_logged_in(): bool
    {
        return isset($_SESSION['user']['id']);
    }
}


/* =====================================================
   10. REDIRECTION SELON LE RÔLE
===================================================== */

if (!function_exists('auth_redirect_by_role')) {

    function auth_redirect_by_role(string $role): void
    {
        $pages = [

            'admin' => 'admin/dashboard.php',

            'teacher' => 'teacher/dashboard.php',

            'student' => 'student/dashboard.php'

        ];

        auth_redirect(
            $pages[$role] ?? 'public/index.php'
        );
    }
}


/* =====================================================
   11. INTERDIRE L'ACCÈS AUX VISITEURS
===================================================== */

if (!function_exists('auth_require_login')) {

    function auth_require_login(): void
    {
        // Aucun utilisateur connecté : retour vers la page de connexion.
        if (!auth_logged_in()) {
            auth_flash(
                'error',
                'Connecte-toi pour accéder à cette page.'
            );

            auth_redirect('auth/login.php');
            return;
        }

        // Vérifier le statut réel du compte à chaque accès protégé.
        // Cela évite qu'un compte suspendu conserve ses droits grâce
        // à une ancienne session encore ouverte.
        $userId = (int) ($_SESSION['user']['id'] ?? 0);

        if ($userId <= 0) {
            unset($_SESSION['user']);
            session_regenerate_id(true);

            auth_flash(
                'error',
                'Ta session est invalide. Connecte-toi à nouveau.'
            );

            auth_redirect('auth/login.php');
            return;
        }

        $stmt = auth_db()->prepare(
            "SELECT id, first_name, last_name, email, role, profile_photo, status
             FROM users
             WHERE id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Le compte n'existe plus ou n'est plus actif.
        if (!$user || $user['status'] !== 'active') {
            unset($_SESSION['user']);
            session_regenerate_id(true);

            auth_flash(
                'error',
                'Ton compte n’est plus actif. Contacte l’administration si nécessaire.'
            );

            auth_redirect('auth/login.php');
            return;
        }

        // Actualiser les informations et le rôle depuis la base de données.
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'profile_photo' => $user['profile_photo']
        ];
    }
}


/* =====================================================
   12. INTERDIRE L'ACCÈS AUX UTILISATEURS CONNECTÉS
===================================================== */

if (!function_exists('auth_require_guest')) {

    function auth_require_guest(): void
    {
        if (auth_logged_in()) {

            auth_redirect_by_role(
                $_SESSION['user']['role'] ?? ''
            );
        }
    }
}


/* =====================================================
   13. VÉRIFICATION DU RÔLE
===================================================== */

if (!function_exists('auth_require_role')) {

    function auth_require_role(string $role): void
    {
        auth_require_login();

        if (
            ($_SESSION['user']['role'] ?? '') !== $role
        ) {

            http_response_code(403);

            require dirname(__DIR__) . '/errors/403.php';

            exit;
        }
    }
}


/* =====================================================
   14. FONCTIONS COMPATIBLES AVEC LES AUTRES FICHIERS
===================================================== */

// Récupérer l'utilisateur connecté
if (!function_exists('current_user')) {

    function current_user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }
}

// Récupérer un message temporaire
if (!function_exists('get_flash')) {

    function get_flash(): ?array
    {
        return auth_get_flash();
    }
}

// Protection HTML
if (!function_exists('e')) {

    function e($value): string
    {
        return auth_e($value);
    }
}

// Générer une URL
if (!function_exists('url')) {

    function url(string $path = ''): string
    {
        return auth_url($path);
    }
}

/* =====================================================
   15. ENREGISTRER UNE ACTION DANS LE JOURNAL
===================================================== */

if (!function_exists('auth_log_activity')) {

    function auth_log_activity(
        int $userId,
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $details = null
    ): void {

        try {

            $pdo = auth_db();

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (
                    user_id,
                    action,
                    entity_type,
                    entity_id,
                    details,
                    ip_address,
                    created_at
                ) VALUES (
                    :user_id,
                    :action,
                    :entity_type,
                    :entity_id,
                    :details,
                    :ip_address,
                    NOW()
                )
            ");

            $stmt->execute([
                'user_id' => $userId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details' => $details !== null
                    ? json_encode($details, JSON_UNESCAPED_UNICODE)
                    : null,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
            ]);

        } catch (Throwable $e) {

            error_log('Erreur journal EDUVENTA : ' . $e->getMessage());

        }
    }
}

?>
