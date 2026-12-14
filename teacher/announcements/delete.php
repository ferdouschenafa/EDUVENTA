
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    auth_redirect('teacher/announcements/index.php');
}

if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
    auth_flash('error', 'Session expirée. Veuillez réessayer.');
    auth_redirect('teacher/announcements/index.php?error=1');
}

$pdo = auth_db();
$teacherId = (int) current_user()['id'];
$announcementId = (int) ($_POST['announcement_id'] ?? 0);

if ($announcementId <= 0) {
    auth_redirect('teacher/announcements/index.php?error=1');
}

/*
 * La suppression est autorisée uniquement si :
 * - l'annonce existe ;
 * - l'annonce a été créée par cet enseignant ;
 * - le cours appartient également à cet enseignant.
 */
$stmt = $pdo->prepare("
    DELETE a
    FROM course_announcements a
    INNER JOIN courses c ON c.id = a.course_id
    WHERE a.id = ?
      AND a.author_id = ?
      AND c.teacher_id = ?
");

$stmt->execute([
    $announcementId,
    $teacherId,
    $teacherId
]);

if ($stmt->rowCount() > 0) {
    auth_redirect('teacher/announcements/index.php?deleted=1');
}

auth_redirect('teacher/announcements/index.php?error=1');
