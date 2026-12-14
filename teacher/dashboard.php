
<?php

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();

$teacher = current_user();
$teacherId = (int) $teacher['id'];

$pageTitle = 'Tableau de bord';
$activePage = 'dashboard';

/*
|--------------------------------------------------------------------------
| 1. Statistiques des cours
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_courses,
        SUM(status = 'published') AS published_courses,
        SUM(status = 'pending') AS pending_courses
    FROM courses
    WHERE teacher_id = ?
");

$stmt->execute([$teacherId]);

$courseStats = $stmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| 2. Nombre d'étudiants inscrits
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT e.student_id)
    FROM enrollments e
    INNER JOIN courses c ON c.id = e.course_id
    WHERE c.teacher_id = ?
      AND e.status IN ('active', 'completed')
");

$stmt->execute([$teacherId]);

$totalStudents = (int) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| 3. Nombre de copies à corriger
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM assignment_submissions s
    INNER JOIN assignments a ON a.id = s.assignment_id
    INNER JOIN courses c ON c.id = a.course_id
    WHERE a.teacher_id = ?
      AND c.teacher_id = ?
      AND s.status IN ('submitted', 'late')
");

$stmt->execute([$teacherId, $teacherId]);

$pendingCorrections = (int) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| 4. Nombre de tentatives de quiz
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM quiz_attempts qa
    INNER JOIN quizzes q ON q.id = qa.quiz_id
    WHERE q.teacher_id = ?
");

$stmt->execute([$teacherId]);

$totalQuizAttempts = (int) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| 5. Derniers cours créés
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        c.id,
        c.title,
        c.status,
        c.created_at,
        cat.name AS category_name
    FROM courses c
    LEFT JOIN categories cat ON cat.id = c.category_id
    WHERE c.teacher_id = ?
    ORDER BY c.created_at DESC
    LIMIT 5
");

$stmt->execute([$teacherId]);

$recentCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| 6. Dernières soumissions des étudiants
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        s.id AS submission_id,
        s.status,
        s.submitted_at,
        a.title AS assignment_title,
        c.title AS course_title,
        u.first_name,
        u.last_name
    FROM assignment_submissions s
    INNER JOIN assignments a ON a.id = s.assignment_id
    INNER JOIN courses c ON c.id = a.course_id
    INNER JOIN users u ON u.id = s.student_id
    WHERE a.teacher_id = ?
      AND c.teacher_id = ?
      AND s.status IN ('submitted', 'late', 'graded')
    ORDER BY s.submitted_at DESC
    LIMIT 5
");

$stmt->execute([$teacherId, $teacherId]);

$recentSubmissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| 7. Dernières tentatives de quiz
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        qa.id,
        qa.quiz_id,
        qa.score,
        qa.status,
        qa.started_at,
        q.title AS quiz_title,
        u.first_name,
        u.last_name
    FROM quiz_attempts qa
    INNER JOIN quizzes q ON q.id = qa.quiz_id
    INNER JOIN courses c ON c.id = q.course_id
    INNER JOIN users u ON u.id = qa.student_id
    WHERE q.teacher_id = ?
      AND c.teacher_id = ?
    ORDER BY qa.started_at DESC
    LIMIT 5
");

$stmt->execute([$teacherId, $teacherId]);

$recentQuizAttempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Affichage
|--------------------------------------------------------------------------
*/

require __DIR__ . '/_header.php';

?>

<!-- INTRODUCTION -->

<div class="teacher-page-intro">

    <div>

        <h2>
            Bienvenue, <?= e($teacher['first_name']) ?> !
        </h2>

        <p>
            Voici un aperçu de votre activité pédagogique.
        </p>

    </div>

    <a
        href="<?= e(url('teacher/courses/add.php')) ?>"
        class="teacher-btn teacher-btn-primary"
    >
        <i class="fa-solid fa-plus"></i>
        Créer un cours
    </a>

</div>


<!-- STATISTIQUES -->

<div class="teacher-stats-grid">

    <div class="teacher-stat-card">

        <span>
            <i class="fa-solid fa-book"></i>
            Total des cours
        </span>

        <strong>
            <?= (int) ($courseStats['total_courses'] ?? 0) ?>
        </strong>

    </div>


    <div class="teacher-stat-card">

        <span>
            <i class="fa-solid fa-circle-check"></i>
            Cours publiés
        </span>

        <strong>
            <?= (int) ($courseStats['published_courses'] ?? 0) ?>
        </strong>

    </div>


    <div class="teacher-stat-card">

        <span>
            <i class="fa-solid fa-users"></i>
            Étudiants inscrits
        </span>

        <strong>
            <?= $totalStudents ?>
        </strong>

    </div>


    <div class="teacher-stat-card">

        <span>
            <i class="fa-solid fa-clipboard-check"></i>
            Copies à corriger
        </span>

        <strong>
            <?= $pendingCorrections ?>
        </strong>

    </div>

</div>


<!-- INFORMATIONS RAPIDES -->

<div class="teacher-dashboard-shortcuts">

    <a
        href="<?= e(url('teacher/assignments/to_correct.php')) ?>"
        class="teacher-dashboard-shortcut"
    >

        <span class="teacher-dashboard-shortcut-icon">
            <i class="fa-solid fa-file-pen"></i>
        </span>

        <span>
            <strong>Corrections en attente</strong>
            <small>
                <?= $pendingCorrections ?>
                copie(s) à traiter
            </small>
        </span>

        <i class="fa-solid fa-arrow-right"></i>

    </a>


    <a
        href="<?= e(url('teacher/quizzes/index.php')) ?>"
        class="teacher-dashboard-shortcut"
    >

        <span class="teacher-dashboard-shortcut-icon">
            <i class="fa-solid fa-square-poll-vertical"></i>
        </span>

        <span>
            <strong>Quiz et évaluations</strong>
            <small>
                <?= $totalQuizAttempts ?>
                tentative(s) enregistrée(s)
            </small>
        </span>

        <i class="fa-solid fa-arrow-right"></i>

    </a>


    <a
        href="<?= e(url('teacher/students/index.php')) ?>"
        class="teacher-dashboard-shortcut"
    >

        <span class="teacher-dashboard-shortcut-icon">
            <i class="fa-solid fa-user-graduate"></i>
        </span>

        <span>
            <strong>Mes étudiants</strong>
            <small>
                Consulter les étudiants inscrits
            </small>
        </span>

        <i class="fa-solid fa-arrow-right"></i>

    </a>

</div>


<!-- DERNIERS COURS -->

<section class="teacher-panel">

    <div class="teacher-panel-header">

        <div>

            <h2>Mes derniers cours</h2>

            <p>
                Les cours que vous avez récemment créés.
            </p>

        </div>

        <a
            href="<?= e(url('teacher/courses/index.php')) ?>"
            class="teacher-btn teacher-btn-light"
        >
            Voir tous les cours
        </a>

    </div>


    <?php if (empty($recentCourses)): ?>

        <div class="teacher-empty">

            <i class="fa-solid fa-book-open"></i>

            <p>
                Vous n'avez pas encore créé de cours.
            </p>

            <a
                href="<?= e(url('teacher/courses/add.php')) ?>"
                class="teacher-btn teacher-btn-primary"
            >
                Créer mon premier cours
            </a>

        </div>

    <?php else: ?>

        <div class="teacher-table-wrapper">

            <table class="teacher-table">

                <thead>

                    <tr>
                        <th>Cours</th>
                        <th>Catégorie</th>
                        <th>Statut</th>
                        <th>Date de création</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($recentCourses as $course): ?>

                        <tr>

                            <td>
                                <strong>
                                    <?= e($course['title']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e(
                                    $course['category_name']
                                    ?? 'Sans catégorie'
                                ) ?>
                            </td>

                            <td>

                                <span class="teacher-status teacher-status-<?= e($course['status']) ?>">
                                    <?= e(ucfirst($course['status'])) ?>
                                </span>

                            </td>

                            <td>
                                <?= e(
                                    date(
                                        'd/m/Y',
                                        strtotime($course['created_at'])
                                    )
                                ) ?>
                            </td>

                            <td>

                                <a
                                    href="<?= e(url(
                                        'teacher/courses/details.php?id=' .
                                        (int) $course['id']
                                    )) ?>"
                                >
                                    Détails
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</section>


<!-- DERNIÈRES SOUMISSIONS -->

<section class="teacher-panel">

    <div class="teacher-panel-header">

        <div>

            <h2>Dernières soumissions</h2>

            <p>
                Les derniers travaux envoyés par vos étudiants.
            </p>

        </div>

        <a
            href="<?= e(url('teacher/assignments/to_correct.php')) ?>"
            class="teacher-btn teacher-btn-light"
        >
            Voir les copies à corriger
        </a>

    </div>


    <?php if (empty($recentSubmissions)): ?>

        <div class="teacher-empty">
            Aucune soumission pour le moment.
        </div>

    <?php else: ?>

        <div class="teacher-table-wrapper">

            <table class="teacher-table">

                <thead>

                    <tr>
                        <th>Étudiant</th>
                        <th>Devoir</th>
                        <th>Cours</th>
                        <th>Date de remise</th>
                        <th>Statut</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($recentSubmissions as $submission): ?>

                        <tr>

                            <td>
                                <?= e(
                                    $submission['first_name'] . ' ' .
                                    $submission['last_name']
                                ) ?>
                            </td>

                            <td>
                                <?= e($submission['assignment_title']) ?>
                            </td>

                            <td>
                                <?= e($submission['course_title']) ?>
                            </td>

                            <td>
                                <?= $submission['submitted_at']
                                    ? e(date(
                                        'd/m/Y H:i',
                                        strtotime($submission['submitted_at'])
                                    ))
                                    : 'Non renseignée' ?>
                            </td>

                            <td>

                                <span class="teacher-status teacher-status-<?= e($submission['status']) ?>">

                                    <?php
                                    $submissionLabels = [
                                        'submitted' => 'Soumis',
                                        'late' => 'En retard',
                                        'graded' => 'Corrigé'
                                    ];
                                    ?>

                                    <?= e(
                                        $submissionLabels[$submission['status']]
                                        ?? $submission['status']
                                    ) ?>

                                </span>

                            </td>

                            <td>

                                <a
                                    href="<?= e(url(
                                        'teacher/assignments/correct.php?id=' .
                                        (int) $submission['submission_id']
                                    )) ?>"
                                >
                                    Consulter
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</section>


<!-- DERNIÈRES TENTATIVES DE QUIZ -->

<section class="teacher-panel">

    <div class="teacher-panel-header">

        <div>

            <h2>Activité récente des quiz</h2>

            <p>
                Les dernières tentatives effectuées par vos étudiants.
            </p>

        </div>

        <a
            href="<?= e(url('teacher/quizzes/index.php')) ?>"
            class="teacher-btn teacher-btn-light"
        >
            Gérer les quiz
        </a>

    </div>


    <?php if (empty($recentQuizAttempts)): ?>

        <div class="teacher-empty">
            Aucune tentative de quiz pour le moment.
        </div>

    <?php else: ?>

        <div class="teacher-table-wrapper">

            <table class="teacher-table">

                <thead>

                    <tr>
                        <th>Étudiant</th>
                        <th>Quiz</th>
                        <th>Date</th>
                        <th>Note</th>
                        <th>Statut</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($recentQuizAttempts as $attempt): ?>

                        <tr>

                            <td>
                                <?= e(
                                    $attempt['first_name'] . ' ' .
                                    $attempt['last_name']
                                ) ?>
                            </td>

                            <td>
                                <?= e($attempt['quiz_title']) ?>
                            </td>

                            <td>
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($attempt['started_at'])
                                )) ?>
                            </td>

                            <td>
                                <?= $attempt['score'] !== null
                                    ? e($attempt['score'])
                                    : '—' ?>
                            </td>

                            <td>

                                <?php
                                $quizStatusLabels = [
                                    'in_progress' => 'En cours',
                                    'submitted' => 'Soumis',
                                    'graded' => 'Corrigé'
                                ];
                                ?>

                                <span class="teacher-status teacher-status-<?= e($attempt['status']) ?>">
                                    <?= e(
                                        $quizStatusLabels[$attempt['status']]
                                        ?? $attempt['status']
                                    ) ?>
                                </span>

                            </td>

                            <td>

                                <a
                                    href="<?= e(url(
                                        'teacher/quizzes/results.php?id=' .
                                        (int) $attempt['quiz_id']
                                    )) ?>"
                                >
                                    Résultats
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</section>


<?php require __DIR__ . '/_footer.php'; ?>
