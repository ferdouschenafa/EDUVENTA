
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

// Vérifier que la requête est envoyée par un formulaire POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    auth_redirect('teacher/courses/index.php');
    exit;
}

// Vérifier le jeton CSRF
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !hash_equals(auth_csrf_token(), $token)
) {
    auth_flash('error', 'Votre session a expiré. Veuillez réessayer.');
    auth_redirect('teacher/courses/index.php');
    exit;
}

// Récupérer l'identifiant du cours
$courseId = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);

if (!$courseId || $courseId <= 0) {
    auth_flash('error', 'Cours invalide.');
    auth_redirect('teacher/courses/index.php');
    exit;
}

try {

    // Vérifier que le cours appartient à cet enseignant
    // et qu'il peut être soumis
    $stmt = $pdo->prepare("
        UPDATE courses
        SET
            status = 'pending',
            rejection_reason = NULL
        WHERE id = :course_id
          AND teacher_id = :teacher_id
          AND status IN ('draft', 'rejected')
    ");

    $stmt->execute([
        ':course_id' => $courseId,
        ':teacher_id' => $teacherId
    ]);

    if ($stmt->rowCount() === 1) {

        auth_flash(
            'success',
            'Votre cours a été envoyé à l’administrateur pour validation.'
        );

    } else {

        auth_flash(
            'error',
            'Impossible de soumettre ce cours. Vérifiez son statut.'
        );

    }

} catch (PDOException $e) {

    error_log('Erreur soumission cours : ' . $e->getMessage());

    auth_flash(
        'error',
        'Une erreur est survenue pendant la soumission du cours.'
    );
}

auth_redirect('teacher/courses/index.php');
exit;
