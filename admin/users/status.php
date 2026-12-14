
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    auth_redirect('admin/users/index.php');
}

if (!auth_csrf_valid()) {
    auth_flash('error', 'Votre session a expiré. Veuillez réessayer.');
    auth_redirect('admin/users/index.php');
}

$pdo = auth_db();

$userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
$newStatus = $_POST['new_status'] ?? '';

if (!$userId || !in_array($newStatus, ['active', 'suspended'], true)) {
    auth_flash('error', 'Informations invalides.');
    auth_redirect('admin/users/index.php');
}

$currentUser = current_user();

if ((int) $currentUser['id'] === (int) $userId) {
    auth_flash('error', 'Vous ne pouvez pas modifier le statut de votre propre compte.');
    auth_redirect('admin/users/index.php');
}

$stmt = $pdo->prepare(
    "SELECT id, role, status FROM users WHERE id = :id LIMIT 1"
);

$stmt->execute(['id' => $userId]);

$targetUser = $stmt->fetch();

if (!$targetUser) {
    auth_flash('error', 'Utilisateur introuvable.');
    auth_redirect('admin/users/index.php');
}

if ($targetUser['role'] === 'admin') {
    auth_flash('error', 'Cette action ne peut pas être effectuée sur un administrateur.');
    auth_redirect('admin/users/index.php');
}

$stmt = $pdo->prepare(
    "UPDATE users SET status = :status WHERE id = :id"
);

$stmt->execute([
    'status' => $newStatus,
    'id' => $userId
]);

auth_flash(
    'success',
    $newStatus === 'active'
        ? 'Le compte a été activé.'
        : 'Le compte a été suspendu.'
);

auth_redirect('admin/users/index.php');
