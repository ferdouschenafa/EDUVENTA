
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = :user_id
      AND is_read = 0
");

$stmt->execute([
    ':user_id' => $teacherId
]);

echo json_encode([
    'success' => true,
    'count' => (int) $stmt->fetchColumn()
]);
