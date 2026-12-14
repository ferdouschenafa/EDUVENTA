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
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("UPDATE courses SET status = 'published', archived_at = NULL WHERE id = ? AND teacher_id = ? AND status = 'archived'");
    $stmt->execute([$courseId, $teacherId]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('Cours introuvable ou non archivé.');
    // À la restauration, tous les éléments deviennent le contenu normal du cours publié.
    $pdo->prepare("UPDATE course_sections SET is_archive_addition = 0 WHERE course_id = ?")->execute([$courseId]);
    $pdo->prepare("UPDATE lessons l INNER JOIN course_sections s ON s.id = l.section_id SET l.is_archive_addition = 0 WHERE s.course_id = ?")->execute([$courseId]);
    $pdo->commit();
    auth_flash('success', 'Le cours a été restauré et son statut est maintenant Publié.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('EDUVENTA restore course: ' . $e->getMessage());
    auth_flash('error', 'Impossible de restaurer ce cours.');
}
auth_redirect('teacher/courses/index.php');
