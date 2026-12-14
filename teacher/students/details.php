
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Fiche étudiant';
$activePage = 'students';

$studentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$studentId || $studentId <= 0) {
    auth_redirect('teacher/students/index.php');
}

/*
|--------------------------------------------------------------------------
| Vérifier que l'étudiant est inscrit à un cours de ce professeur
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.first_name,
        u.last_name,
        u.email,
        u.phone,
        u.profile_photo,
        u.bio,
        u.created_at
    FROM users u
    INNER JOIN enrollments e ON e.student_id = u.id
    INNER JOIN courses c ON c.id = e.course_id
    WHERE u.id = ?
      AND u.role = 'student'
      AND c.teacher_id = ?
      AND e.status IN ('active', 'completed')
    GROUP BY
        u.id, u.first_name, u.last_name, u.email,
        u.phone, u.profile_photo, u.bio, u.created_at
    LIMIT 1
");

$stmt->execute([$studentId, $teacherId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    auth_flash('error', 'Étudiant introuvable ou accès non autorisé.');
    auth_redirect('teacher/students/index.php');
}

/*
|--------------------------------------------------------------------------
| Décisions de l'enseignant : certificat et demandes à l'étudiant
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {
        auth_flash('error', 'Votre session a expiré. Veuillez réessayer.');
        auth_redirect('teacher/students/details.php?id=' . $studentId);
    }

    $action = $_POST['teacher_action'] ?? '';
    $enrollmentId = filter_input(INPUT_POST, 'enrollment_id', FILTER_VALIDATE_INT);

    // Vérifier que l'inscription appartient bien à cet étudiant et à ce professeur.
    $stmt = $pdo->prepare("
        SELECT e.id, e.course_id, c.title AS course_title
        FROM enrollments e
        INNER JOIN courses c ON c.id = e.course_id
        WHERE e.id = ?
          AND e.student_id = ?
          AND c.teacher_id = ?
          AND e.status IN ('active', 'completed')
        LIMIT 1
    ");
    $stmt->execute([(int) $enrollmentId, $studentId, $teacherId]);
    $selectedEnrollment = $enrollmentId ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

    if (!$selectedEnrollment) {
        auth_flash('error', 'Inscription introuvable ou accès non autorisé.');
        auth_redirect('teacher/students/details.php?id=' . $studentId);
    }

    if ($action === 'issue_certificate') {

        $stmt = $pdo->prepare("SELECT id FROM certificates WHERE enrollment_id = ? LIMIT 1");
        $stmt->execute([$enrollmentId]);
        $existingCertificate = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existingCertificate) {
            auth_flash('info', 'Un certificat a déjà été délivré pour cette formation.');
        } else {
            $certificateCode = 'EDU-' . strtoupper(bin2hex(random_bytes(5)));

            $stmt = $pdo->prepare("
                INSERT INTO certificates (enrollment_id, certificate_code, issued_at)
                VALUES (?, ?, NOW())
            ");
            $stmt->execute([$enrollmentId, $certificateCode]);

            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, type, related_url)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $studentId,
                'Votre certificat est disponible',
                'Votre enseignant a validé votre parcours dans la formation « ' . $selectedEnrollment['course_title'] . ' ». Votre certificat est maintenant disponible dans la rubrique Mes certificats.',
                'certificate_issued',
                'student/certificates/index.php'
            ]);

            auth_flash('success', 'Le certificat a été délivré et l’étudiant a été notifié.');
        }

    } elseif ($action === 'request_completion') {

        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message, type, related_url)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $studentId,
            'Formation à compléter',
            'Votre enseignant vous demande de compléter les activités restantes de la formation « ' . $selectedEnrollment['course_title'] . ' », puis de poursuivre votre progression.',
            'course_completion_request',
            'student/progress/index.php'
        ]);

        auth_flash('success', 'La demande de complétion a été envoyée à l’étudiant.');

    } elseif ($action === 'request_retry') {

        $selectedActivity = trim((string) ($_POST['activity'] ?? ''));
        $activityParts = explode('-', $selectedActivity, 2);
        $activityType = $activityParts[0] ?? '';
        $activityId = isset($activityParts[1]) ? (int) $activityParts[1] : 0;
        $activityTitle = '';

        if ($activityId > 0 && $activityType === 'assignment') {
            $stmt = $pdo->prepare("
                SELECT a.title
                FROM assignments a
                INNER JOIN courses c ON c.id = a.course_id
                WHERE a.id = ? AND c.id = ? AND c.teacher_id = ?
                LIMIT 1
            ");
            $stmt->execute([$activityId, $selectedEnrollment['course_id'], $teacherId]);
            $activityTitle = (string) $stmt->fetchColumn();
        } elseif ($activityId > 0 && $activityType === 'quiz') {
            $stmt = $pdo->prepare("
                SELECT q.title
                FROM quizzes q
                INNER JOIN courses c ON c.id = q.course_id
                WHERE q.id = ? AND c.id = ? AND c.teacher_id = ?
                LIMIT 1
            ");
            $stmt->execute([$activityId, $selectedEnrollment['course_id'], $teacherId]);
            $activityTitle = (string) $stmt->fetchColumn();
        }

        if ($activityTitle === '') {
            auth_flash('error', 'Veuillez sélectionner un devoir ou un quiz valide pour cette formation.');
        } else {
            $activityLabel = $activityType === 'assignment' ? 'devoir' : 'quiz';
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, type, related_url)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $studentId,
                'Nouvelle tentative demandée',
                'Votre enseignant vous demande de refaire le ' . $activityLabel . ' « ' . $activityTitle . ' » dans la formation « ' . $selectedEnrollment['course_title'] . ' ». Veuillez consulter votre espace de formation.',
                'retry_request',
                null
            ]);

            auth_flash('success', 'La demande de nouvelle tentative a été envoyée.');
        }

    } else {
        auth_flash('error', 'Action non reconnue.');
    }

    auth_redirect('teacher/students/details.php?id=' . $studentId);
}

/*
|--------------------------------------------------------------------------
| Cours auxquels l'étudiant est inscrit chez ce professeur
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        c.id,
        c.title,
        c.level,
        c.status AS course_status,
        e.id AS enrollment_id,
        cert.id AS certificate_id,
        e.status AS enrollment_status,
        e.enrolled_at,
        e.completed_at,
       (
    SELECT COUNT(*)
    FROM lessons l
    INNER JOIN course_sections cs ON cs.id = l.section_id
    WHERE cs.course_id = c.id
) AS lessons_count,
       (
    SELECT COUNT(*)
    FROM lesson_progress lp
    INNER JOIN lessons l ON l.id = lp.lesson_id
    INNER JOIN course_sections cs ON cs.id = l.section_id
    WHERE lp.enrollment_id = e.id
      AND lp.is_completed = 1
      AND cs.course_id = c.id
) AS completed_lessons_count
    FROM enrollments e
    INNER JOIN courses c ON c.id = e.course_id
    LEFT JOIN certificates cert ON cert.enrollment_id = e.id
    WHERE e.student_id = ?
      AND c.teacher_id = ?
      AND e.status IN ('active', 'completed')
    ORDER BY e.enrolled_at DESC
");

$stmt->execute([$studentId, $teacherId]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

$courseIds = array_map('intval', array_column($courses, 'id'));

/*
|--------------------------------------------------------------------------
| Devoirs et travaux remis par l'étudiant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        a.id,
        a.course_id,
        a.title,
        a.max_score,
        a.due_at,
        a.status AS assignment_status,
        c.title AS course_title,
        s.id AS submission_id,
        s.status AS submission_status,
        s.score,
        s.submitted_at,
        s.graded_at,
        s.teacher_feedback
    FROM assignments a
    INNER JOIN courses c ON c.id = a.course_id
    LEFT JOIN assignment_submissions s
        ON s.assignment_id = a.id
       AND s.student_id = ?
    WHERE c.teacher_id = ?
      AND a.status IN ('published', 'closed')
      AND c.id IN (
          SELECT e.course_id
          FROM enrollments e
          WHERE e.student_id = ?
            AND e.status IN ('active', 'completed')
      )
    ORDER BY a.due_at DESC, a.created_at DESC
");

$stmt->execute([$studentId, $teacherId, $studentId]);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Tentatives et résultats des quiz
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        q.id AS quiz_id,
        q.course_id,
        q.title AS quiz_title,
        q.passing_score,
        c.title AS course_title,
        qa.id AS attempt_id,
        qa.started_at,
        qa.submitted_at,
        qa.score,
        qa.status AS attempt_status
    FROM quizzes q
    INNER JOIN courses c ON c.id = q.course_id
    LEFT JOIN quiz_attempts qa
        ON qa.quiz_id = q.id
       AND qa.student_id = ?
    WHERE c.teacher_id = ?
      AND q.status IN ('published', 'closed')
      AND c.id IN (
          SELECT e.course_id
          FROM enrollments e
          WHERE e.student_id = ?
            AND e.status IN ('active', 'completed')
      )
    ORDER BY q.title, qa.started_at DESC
");

$stmt->execute([$studentId, $teacherId, $studentId]);
$quizAttempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$totalAssignments = count($assignments);
$submittedAssignments = 0;
$gradedAssignments = 0;

foreach ($assignments as $assignment) {
    if (in_array($assignment['submission_status'], ['submitted', 'graded', 'late'], true)) {
        $submittedAssignments++;
    }

    if ($assignment['submission_status'] === 'graded') {
        $gradedAssignments++;
    }
}

$totalQuizAttempts = 0;
$gradedQuizAttempts = 0;

foreach ($quizAttempts as $attempt) {
    if (!empty($attempt['attempt_id'])) {
        $totalQuizAttempts++;
    }

    if ($attempt['attempt_status'] === 'graded') {
        $gradedQuizAttempts++;
    }
}

$studentName = trim($student['first_name'] . ' ' . $student['last_name']);
$studentInitial = strtoupper(substr($student['first_name'], 0, 1));

$formatDate = function ($date) {
    return $date ? date('d/m/Y à H:i', strtotime($date)) : '—';
};

$enrollmentLabels = [
    'active' => 'En cours',
    'completed' => 'Terminé'
];

$submissionLabels = [
    'draft' => 'Brouillon',
    'submitted' => 'Remis',
    'graded' => 'Corrigé',
    'late' => 'Remis en retard'
];

$attemptLabels = [
    'in_progress' => 'En cours',
    'submitted' => 'Envoyé',
    'graded' => 'Corrigé'
];

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro teacher-student-details-intro">
    <div>
        <a href="<?= e(url('teacher/students/index.php')) ?>"
           class="teacher-student-back">
            <i class="fa-solid fa-arrow-left"></i>
            Retour à la liste des étudiants
        </a>

        <h2>Fiche étudiant</h2>
        <p>Consultez les informations et les activités de cet étudiant.</p>
    </div>
</div>

<!-- Informations de l'étudiant -->
<section class="teacher-student-profile">

    <div class="teacher-student-profile-avatar">
        <?php if (!empty($student['profile_photo'])): ?>
            <img
                src="<?= e(url($student['profile_photo'])) ?>"
                alt="<?= e($studentName) ?>"
            >
        <?php else: ?>
            <?= e($studentInitial) ?>
        <?php endif; ?>
    </div>

    <div class="teacher-student-profile-info">
        <h2><?= e($studentName) ?></h2>
        <p>
            <i class="fa-regular fa-envelope"></i>
            <?= e($student['email']) ?>
        </p>

        <?php if (!empty($student['phone'])): ?>
            <p>
                <i class="fa-solid fa-phone"></i>
                <?= e($student['phone']) ?>
            </p>
        <?php endif; ?>

        <small>
            Étudiant depuis le <?= e(date('d/m/Y', strtotime($student['created_at']))) ?>
        </small>
    </div>

</section>

<?php if (!empty($student['bio'])): ?>
    <section class="teacher-panel teacher-student-bio">
        <h3>À propos de l'étudiant</h3>
        <p><?= nl2br(e($student['bio'])) ?></p>
    </section>
<?php endif; ?>

<!-- Statistiques -->
<div class="teacher-student-stats">

    <div class="teacher-student-stat-card">
        <span class="teacher-student-stat-icon">
            <i class="fa-solid fa-book-open"></i>
        </span>
        <div>
            <strong><?= count($courses) ?></strong>
            <span>Cours inscrits</span>
        </div>
    </div>

    <div class="teacher-student-stat-card">
        <span class="teacher-student-stat-icon">
            <i class="fa-solid fa-file-lines"></i>
        </span>
        <div>
            <strong><?= $submittedAssignments ?>/<?= $totalAssignments ?></strong>
            <span>Devoirs remis</span>
        </div>
    </div>

    <div class="teacher-student-stat-card">
        <span class="teacher-student-stat-icon">
            <i class="fa-solid fa-check-circle"></i>
        </span>
        <div>
            <strong><?= $gradedAssignments ?></strong>
            <span>Devoirs corrigés</span>
        </div>
    </div>

    <div class="teacher-student-stat-card">
        <span class="teacher-student-stat-icon">
            <i class="fa-solid fa-clipboard-question"></i>
        </span>
        <div>
            <strong><?= $totalQuizAttempts ?></strong>
            <span>Tentatives de quiz</span>
        </div>
    </div>

</div>

<!-- Cours -->
<section class="teacher-panel teacher-student-section">

    <div class="teacher-panel-header">
        <div>
            <h2>Cours de l'étudiant</h2>
            <p>Les formations auxquelles cet étudiant est inscrit.</p>
        </div>
    </div>

    <?php if (!$courses): ?>

        <div class="teacher-empty">
            Aucun cours trouvé.
        </div>

    <?php else: ?>

        <div class="teacher-table-wrapper">
            <table class="teacher-table">
                <thead>
                    <tr>
                        <th>Formation</th>
                        <th>Niveau</th>
                        <th>Leçons</th>
                        <th>Progression</th>
                        <th>Inscription</th>
                        <th>Statut</th>
                        <th>Décision de l'enseignant</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($courses as $course): ?>
                        <tr>
                            <td><strong><?= e($course['title']) ?></strong></td>
                            <td><?= e(ucfirst($course['level'])) ?></td>
                            <td><?= (int) $course['lessons_count'] ?></td>
                            <td>
                                <strong><?= (int) $course['completed_lessons_count'] ?>/<?= (int) $course['lessons_count'] ?></strong>
                                <small>leçons terminées</small>
                            </td>
                            <td><?= e(date('d/m/Y', strtotime($course['enrolled_at']))) ?></td>
                            <td>
                                <span class="teacher-student-status <?= e($course['enrollment_status']) ?>">
                                    <?= e($enrollmentLabels[$course['enrollment_status']] ?? $course['enrollment_status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="teacher-student-decision-actions" style="min-width:250px; display:grid; gap:8px;">
                                    <?php if (!empty($course['certificate_id'])): ?>
                                        <span class="teacher-student-status completed">Certificat délivré</span>
                                    <?php else: ?>
                                        <form method="post" onsubmit="return confirm('Confirmer la délivrance du certificat pour cette formation ?');">
                                            <input type="hidden" name="_csrf" value="<?= e(auth_csrf_token()) ?>">
                                            <input type="hidden" name="enrollment_id" value="<?= (int) $course['enrollment_id'] ?>">
                                            <input type="hidden" name="teacher_action" value="issue_certificate">
                                            <button type="submit" class="teacher-btn teacher-btn-primary">Délivrer le certificat</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="post" onsubmit="return confirm('Envoyer une demande pour compléter cette formation ?');">
                                        <input type="hidden" name="_csrf" value="<?= e(auth_csrf_token()) ?>">
                                        <input type="hidden" name="enrollment_id" value="<?= (int) $course['enrollment_id'] ?>">
                                        <input type="hidden" name="teacher_action" value="request_completion">
                                        <button type="submit" class="teacher-btn teacher-btn-secondary">Demander de compléter</button>
                                    </form>

                                    <?php
                                    $courseActivities = [];
                                    foreach ($assignments as $activity) {
                                        if ((int) $activity['course_id'] === (int) $course['id']) {
                                            $courseActivities['assignment-' . (int) $activity['id']] = 'Devoir : ' . $activity['title'];
                                        }
                                    }
                                    foreach ($quizAttempts as $activity) {
                                        if ((int) $activity['course_id'] === (int) $course['id']) {
                                            $courseActivities['quiz-' . (int) $activity['quiz_id']] = 'Quiz : ' . $activity['quiz_title'];
                                        }
                                    }
                                    ?>
                                    <?php if ($courseActivities): ?>
                                        <form method="post" style="display:grid; gap:6px;">
                                            <input type="hidden" name="_csrf" value="<?= e(auth_csrf_token()) ?>">
                                            <input type="hidden" name="enrollment_id" value="<?= (int) $course['enrollment_id'] ?>">
                                            <input type="hidden" name="teacher_action" value="request_retry">
                                            <select name="activity" required style="width:100%; padding:8px; border:1px solid #ddd; border-radius:6px;">
                                                <option value="">Choisir un devoir ou un quiz</option>
                                                <?php foreach ($courseActivities as $activityValue => $activityLabel): ?>
                                                    <option value="<?= e($activityValue) ?>"><?= e($activityLabel) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="teacher-btn teacher-btn-secondary">Demander une nouvelle tentative</button>
                                        </form>
                                    <?php else: ?>
                                        <small>Aucun devoir ou quiz disponible.</small>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</section>

<!-- Devoirs -->
<section class="teacher-panel teacher-student-section">

    <div class="teacher-panel-header">
        <div>
            <h2>Devoirs et travaux</h2>
            <p>Suivi des devoirs remis et des notes obtenues.</p>
        </div>
    </div>

    <?php if (!$assignments): ?>

        <div class="teacher-empty">
            Aucun devoir publié dans les cours de cet étudiant.
        </div>

    <?php else: ?>

        <div class="teacher-table-wrapper">
            <table class="teacher-table">
                <thead>
                    <tr>
                        <th>Devoir</th>
                        <th>Cours</th>
                        <th>Date de remise</th>
                        <th>Statut</th>
                        <th>Note</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($assignments as $assignment): ?>
                        <tr>
                            <td><strong><?= e($assignment['title']) ?></strong></td>
                            <td><?= e($assignment['course_title']) ?></td>
                            <td><?= e($formatDate($assignment['submitted_at'])) ?></td>
                            <td>
                                <?php if ($assignment['submission_status']): ?>
                                    <span class="teacher-student-status <?= e($assignment['submission_status']) ?>">
                                        <?= e($submissionLabels[$assignment['submission_status']] ?? $assignment['submission_status']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="teacher-student-status not-submitted">
                                        Non remis
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($assignment['score'] !== null): ?>
                                    <strong>
                                        <?= e($assignment['score']) ?>
                                        / <?= e($assignment['max_score']) ?>
                                    </strong>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>

                        <?php if (!empty($assignment['teacher_feedback'])): ?>
                            <tr class="teacher-student-feedback-row">
                                <td colspan="5">
                                    <strong>Commentaire du professeur :</strong>
                                    <?= nl2br(e($assignment['teacher_feedback'])) ?>
                                </td>
                            </tr>
                        <?php endif; ?>

                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</section>

<!-- Quiz -->
<section class="teacher-panel teacher-student-section">

    <div class="teacher-panel-header">
        <div>
            <h2>Résultats des quiz</h2>
            <p>Historique des tentatives et résultats de l'étudiant.</p>
        </div>
    </div>

    <?php if (!$quizAttempts): ?>

        <div class="teacher-empty">
            Aucun quiz publié dans les cours de cet étudiant.
        </div>

    <?php else: ?>

        <div class="teacher-table-wrapper">
            <table class="teacher-table">
                <thead>
                    <tr>
                        <th>Quiz</th>
                        <th>Cours</th>
                        <th>Date de tentative</th>
                        <th>Statut</th>
                        <th>Résultat</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($quizAttempts as $attempt): ?>
                        <tr>
                            <td><strong><?= e($attempt['quiz_title']) ?></strong></td>
                            <td><?= e($attempt['course_title']) ?></td>
                            <td>
                                <?= e($formatDate($attempt['started_at'])) ?>
                            </td>
                            <td>
                                <?php if ($attempt['attempt_id']): ?>
                                    <span class="teacher-student-status <?= e($attempt['attempt_status']) ?>">
                                        <?= e($attemptLabels[$attempt['attempt_status']] ?? $attempt['attempt_status']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="teacher-student-status not-submitted">
                                        Aucune tentative
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($attempt['score'] !== null): ?>
                                    <strong><?= e($attempt['score']) ?></strong>
                                    / <?= e($attempt['passing_score']) ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
