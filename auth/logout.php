
<?php

require_once dirname(__DIR__) . '/includes/auth.php';

// Récupérer l'utilisateur avant de détruire sa session
$user = current_user();

if ($user && !empty($user['id'])) {

    // Enregistrer la déconnexion
    auth_log_activity(
        (int) $user['id'],
        'logout',
        'user',
        (int) $user['id'],
        [
            'message' => 'Déconnexion de la plateforme',
            'role' => $user['role'] ?? ''
        ]
    );
}

// Détruire la session
$_SESSION = [];

if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax'
    ]);
}

session_destroy();

header('Location: ' . auth_url('auth/login.php'));
exit;
