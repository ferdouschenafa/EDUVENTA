<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_course_rules.php';

auth_require_role('teacher');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') auth_redirect('teacher/courses/index.php');
if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
    auth_flash('error', 'Session expirée. Veuillez réessayer.');
    auth_redirect('teacher/courses/index.php');
}
$pdo = auth_db();
$teacherId = (int) current_user()['id'];
$courseId = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
$course = $courseId ? teacher_get_owned_course($pdo, (int)$courseId, $teacherId) : null;
if (!$course || $course['status'] !== 'published') {
    auth_flash('error', 'Seul un cours publié peut être archivé.');
    auth_redirect('teacher/courses/index.php');
}
try {
    $pdo->beginTransaction();
    // Au début de chaque archivage, tous les éléments déjà présents deviennent protégés.
    $pdo->prepare("UPDATE course_sections SET is_archive_addition = 0 WHERE course_id = ?")->execute([$courseId]);
    $pdo->prepare("UPDATE lessons l INNER JOIN course_sections s ON s.id = l.section_id SET l.is_archive_addition = 0 WHERE s.course_id = ?")->execute([$courseId]);
    $update = $pdo->prepare("UPDATE courses SET status = 'archived', archived_at = NOW() WHERE id = ? AND teacher_id = ? AND status = 'published'");
    $update->execute([$courseId, $teacherId]);
    if ($update->rowCount() !== 1) throw new RuntimeException('Le cours ne peut pas être archivé.');
    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
    if ($admins) {
        $notify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, related_url) VALUES (?, ?, ?, ?, ?)");
        foreach ($admins as $adminId) {
            $notify->execute([(int)$adminId, 'Cours archivé', 'Un enseignant a archivé le cours numéro ' . (int)$courseId . '.', 'course_archived', 'admin/courses/details.php?id=' . (int)$courseId]);
        }
    }
    $pdo->commit();
    auth_flash('success', 'Le cours a été archivé. Vous pouvez maintenant préparer de nouveaux éléments sans modifier les anciens.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('EDUVENTA archive course: ' . $e->getMessage());
    auth_flash('error', 'Une erreur est survenue pendant l’archivage.');
}
auth_redirect('teacher/courses/index.php');
