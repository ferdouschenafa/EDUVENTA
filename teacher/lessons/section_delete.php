<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_course_rules.php';
auth_require_role('teacher');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') auth_redirect('teacher/lessons/index.php');
if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) { auth_flash('error', 'Session expirée.'); auth_redirect('teacher/lessons/index.php'); }
$pdo = auth_db(); $teacherId = (int) current_user()['id'];
$sectionId = filter_input(INPUT_POST, 'section_id', FILTER_VALIDATE_INT);
$stmt = $pdo->prepare("SELECT s.*, c.status AS course_status FROM course_sections s INNER JOIN courses c ON c.id = s.course_id WHERE s.id = ? AND c.teacher_id = ? LIMIT 1");
$stmt->execute([$sectionId, $teacherId]); $section = $stmt->fetch(PDO::FETCH_ASSOC);
$course = ['status' => $section['course_status'] ?? ''];
if (!$section || !teacher_course_can_delete_section($course, $section)) { auth_flash('error', 'Cette section ne peut pas être supprimée.'); auth_redirect('teacher/lessons/index.php'); }
$pdo->prepare("DELETE FROM course_sections WHERE id = ?")->execute([$sectionId]);
auth_flash('success', 'La section et ses leçons associées ont été supprimées.');
auth_redirect('teacher/lessons/index.php?course_id=' . (int)$section['course_id']);

