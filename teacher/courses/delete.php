<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
auth_require_role('teacher');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') auth_redirect('teacher/courses/index.php');
if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
    auth_flash('error', 'Session expirée. Veuillez réessayer.');
    auth_redirect('teacher/courses/index.php');
}
$pdo = auth_db();
$teacherId = (int) current_user()['id'];
$courseId = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
if (!$courseId) {
    auth_flash('error', 'Cours invalide.');
    auth_redirect('teacher/courses/index.php');
}
$stmt = $pdo->prepare("DELETE FROM courses WHERE id = ? AND teacher_id = ? AND status IN ('draft', 'rejected')");
$stmt->execute([$courseId, $teacherId]);
if ($stmt->rowCount() === 1) {
    auth_flash('success', 'Le cours et son contenu associé ont été supprimés.');
} else {
    auth_flash('error', 'Seuls les cours en brouillon ou refusés peuvent être supprimés.');
}
auth_redirect('teacher/courses/index.php');
