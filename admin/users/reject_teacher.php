
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    auth_redirect('admin/users/teacher_requests.php');
}

if (!auth_csrf_valid()) {
    auth_flash('error', 'Votre session a expiré.');
    auth_redirect('admin/users/teacher_requests.php');
}

$pdo = auth_db();

$userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

if (!$userId) {
    auth_flash('error', 'Demande invalide.');
    auth_redirect('admin/users/teacher_requests.php');
}

$stmt = $pdo->prepare(
    "UPDATE users
     SET status = 'suspended'
     WHERE id = :id
       AND role = 'teacher'
       AND status = 'pending'"
);

$stmt->execute(['id' => $userId]);

if ($stmt->rowCount() > 0) {
    auth_flash('success', 'La demande enseignant a été refusée.');
} else {
    auth_flash('error', 'Cette demande est introuvable ou a déjà été traitée.');
}

auth_redirect('admin/users/teacher_requests.php');
