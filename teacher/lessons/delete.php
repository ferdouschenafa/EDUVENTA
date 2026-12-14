<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_course_rules.php';
auth_require_role('teacher');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') auth_redirect('teacher/lessons/index.php');
if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) { auth_flash('error', 'Session expirée.'); auth_redirect('teacher/lessons/index.php'); }
$pdo = auth_db(); $teacherId = (int) current_user()['id'];
$lessonId = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
$stmt = $pdo->prepare("SELECT l.*, s.course_id, c.status AS course_status FROM lessons l INNER JOIN course_sections s ON s.id = l.section_id INNER JOIN courses c ON c.id = s.course_id WHERE l.id = ? AND c.teacher_id = ? LIMIT 1");
$stmt->execute([$lessonId, $teacherId]); $lesson = $stmt->fetch(PDO::FETCH_ASSOC);
$course = ['status' => $lesson['course_status'] ?? ''];
if (!$lesson || !teacher_course_can_delete_lesson($course, $lesson)) { auth_flash('error', 'Cette leçon ne peut pas être supprimée.'); auth_redirect('teacher/lessons/index.php'); }
$pdo->prepare("DELETE FROM lessons WHERE id = ?")->execute([$lessonId]);
auth_flash('success', 'La leçon a été supprimée.');
auth_redirect('teacher/lessons/index.php?course_id=' . (int)$lesson['course_id']);
