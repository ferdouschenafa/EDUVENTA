<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_course_rules.php';
auth_require_role('teacher');
$pdo = auth_db();
$teacherId = (int) current_user()['id'];
$sectionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$sectionId) auth_redirect('teacher/lessons/index.php');
$stmt = $pdo->prepare("SELECT s.*, c.status AS course_status, c.title AS course_title, c.teacher_id FROM course_sections s INNER JOIN courses c ON c.id = s.course_id WHERE s.id = ? AND c.teacher_id = ? LIMIT 1");
$stmt->execute([$sectionId, $teacherId]);
$section = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$section) { auth_flash('error', 'Section introuvable.'); auth_redirect('teacher/lessons/index.php'); }
$course = ['status' => $section['course_status']];
if (!teacher_course_can_edit_section($course, $section)) { auth_flash('error', 'Cette section ne peut pas être modifiée avec le statut actuel du cours.'); auth_redirect('teacher/lessons/index.php?course_id=' . (int)$section['course_id']); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) $error = 'Session expirée. Veuillez réessayer.';
    else {
        // Recontrôle du statut côté serveur au moment de l'enregistrement.
        $stmt->execute([$sectionId, $teacherId]); $section = $stmt->fetch(PDO::FETCH_ASSOC);
        $course = ['status' => $section['course_status'] ?? ''];
        if (!$section || !teacher_course_can_edit_section($course, $section)) $error = 'Modification interdite pour cette section.';
        else {
            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            if ($title === '') $error = 'Le titre est obligatoire.';
            else {
                $update = $pdo->prepare("UPDATE course_sections SET title = ?, description = ? WHERE id = ?");
                $update->execute([$title, $description ?: null, $sectionId]);
                auth_redirect('teacher/lessons/index.php?course_id=' . (int)$section['course_id'] . '&section_updated=1');
            }
        }
    }
}
$pageTitle = 'Modifier une section'; $activePage = 'lessons';
require dirname(__DIR__) . '/_header.php';
?>
<div class="teacher-page-intro"><div><h2>Modifier une section</h2><p><?= e($section['course_title']) ?></p></div><a class="teacher-btn teacher-btn-light" href="<?= e(url('teacher/lessons/index.php?course_id=' . (int)$section['course_id'])) ?>">Retour</a></div>
<?php if ($error): ?><div class="teacher-alert teacher-alert-error"><?= e($error) ?></div><?php endif; ?>
<section class="teacher-panel"><form method="POST"><input type="hidden" name="csrf_token" value="<?= e(auth_csrf_token()) ?>"><div class="teacher-form-group"><label for="title">Titre *</label><input id="title" name="title" maxlength="200" required value="<?= e($section['title']) ?>"></div><div class="teacher-form-group"><label for="description">Description</label><textarea id="description" name="description"><?= e($section['description'] ?? '') ?></textarea></div><button class="teacher-btn teacher-btn-primary" type="submit">Enregistrer</button></form></section>
<?php require dirname(__DIR__) . '/_footer.php'; ?>

