
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Rapports et statistiques';
$activePage = 'reports';

/* =====================================================
   1. STATISTIQUES DES UTILISATEURS
===================================================== */

$users = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(role = 'student') AS students,
        SUM(role = 'teacher') AS teachers,
        SUM(role = 'admin') AS admins,
        SUM(status = 'active') AS active,
        SUM(status = 'pending') AS pending,
        SUM(status = 'suspended') AS suspended
    FROM users
")->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   2. STATISTIQUES DES COURS
===================================================== */

$courses = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'published') AS published,
        SUM(status = 'pending') AS pending,
        SUM(status = 'draft') AS draft,
        SUM(status = 'rejected') AS rejected,
        SUM(status = 'archived') AS archived
    FROM courses
")->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   3. STATISTIQUES DES INSCRIPTIONS
===================================================== */

$enrollments = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'active') AS active,
        SUM(status = 'completed') AS completed,
        SUM(status = 'cancelled') AS cancelled
    FROM enrollments
")->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   4. STATISTIQUES DES ÉVALUATIONS
===================================================== */

$assignments = $pdo->query("
    SELECT COUNT(*) AS total
    FROM assignments
")->fetch(PDO::FETCH_ASSOC);

$submissions = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'submitted') AS submitted,
        SUM(status = 'graded') AS graded,
        SUM(status = 'late') AS late
    FROM assignment_submissions
")->fetch(PDO::FETCH_ASSOC);

$quizzes = $pdo->query("
    SELECT COUNT(*) AS total
    FROM quizzes
")->fetch(PDO::FETCH_ASSOC);

$attempts = $pdo->query("
    SELECT COUNT(*) AS total
    FROM quiz_attempts
")->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   5. ÉVOLUTION DES INSCRIPTIONS SUR SIX MOIS
===================================================== */

$monthlyData = $pdo->query("
    SELECT
        DATE_FORMAT(enrolled_at, '%Y-%m') AS month_key,
        COUNT(*) AS total
    FROM enrollments
    WHERE enrolled_at >= DATE_FORMAT(
        DATE_SUB(CURDATE(), INTERVAL 5 MONTH),
        '%Y-%m-01'
    )
    GROUP BY DATE_FORMAT(enrolled_at, '%Y-%m')
    ORDER BY month_key ASC
")->fetchAll(PDO::FETCH_KEY_PAIR);

$months = [
    'January' => 'Janvier',
    'February' => 'Février',
    'March' => 'Mars',
    'April' => 'Avril',
    'May' => 'Mai',
    'June' => 'Juin',
    'July' => 'Juillet',
    'August' => 'Août',
    'September' => 'Septembre',
    'October' => 'Octobre',
    'November' => 'Novembre',
    'December' => 'Décembre'
];

$monthlyEnrollments = [];
$maxMonthlyEnrollments = 0;

$currentMonth = new DateTimeImmutable('first day of this month');

for ($i = 5; $i >= 0; $i--) {
    $date = $currentMonth->modify("-$i months");
    $key = $date->format('Y-m');

    $total = (int) ($monthlyData[$key] ?? 0);

    $monthlyEnrollments[] = [
        'label' => $months[$date->format('F')],
        'total' => $total
    ];

    if ($total > $maxMonthlyEnrollments) {
        $maxMonthlyEnrollments = $total;
    }
}

/* =====================================================
   6. COURS LES PLUS SUIVIS
===================================================== */

$topCourses = $pdo->query("
    SELECT
        c.id,
        c.title,
        c.status,
        COUNT(e.id) AS enrollment_count
    FROM courses c
    LEFT JOIN enrollments e ON e.course_id = c.id
    GROUP BY c.id, c.title, c.status
    ORDER BY enrollment_count DESC, c.title ASC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   7. ENSEIGNANTS LES PLUS ACTIFS
===================================================== */

$topTeachers = $pdo->query("
    SELECT
        u.id,
        u.first_name,
        u.last_name,
        COUNT(c.id) AS published_courses
    FROM users u
    LEFT JOIN courses c
        ON c.teacher_id = u.id
        AND c.status = 'published'
    WHERE u.role = 'teacher'
    GROUP BY u.id, u.first_name, u.last_name
    ORDER BY published_courses DESC, u.last_name ASC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   8. DERNIERS COURS PUBLIÉS
===================================================== */

$recentCourses = $pdo->query("
    SELECT
        c.title,
        c.published_at,
        u.first_name,
        u.last_name
    FROM courses c
    INNER JOIN users u ON u.id = c.teacher_id
    WHERE c.status = 'published'
    ORDER BY c.published_at DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   9. CALCUL DES POURCENTAGES
===================================================== */

$courseTotal = (int) ($courses['total'] ?? 0);

$coursePercentages = [
    'published' => $courseTotal > 0
        ? round(((int) $courses['published'] / $courseTotal) * 100)
        : 0,
    'pending' => $courseTotal > 0
        ? round(((int) $courses['pending'] / $courseTotal) * 100)
        : 0,
    'draft' => $courseTotal > 0
        ? round(((int) $courses['draft'] / $courseTotal) * 100)
        : 0,
    'rejected' => $courseTotal > 0
        ? round(((int) $courses['rejected'] / $courseTotal) * 100)
        : 0,
    'archived' => $courseTotal > 0
        ? round(((int) $courses['archived'] / $courseTotal) * 100)
        : 0
];

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page admin-reports-page">

    <!-- INTRODUCTION -->
    <div class="reports-intro">
        <div>
            <h2>Vue d'ensemble de EDUVENTA</h2>
            <p>
                Consultez les performances et l'activité générale
                de votre plateforme.
            </p>
        </div>
        <div class="reports-date">
            <span>Rapport généré le</span>
            <strong><?= date('d/m/Y') ?></strong>
        </div>
    </div>

    <!-- INDICATEURS PRINCIPAUX -->
    <div class="admin-stats-grid reports-stats-grid">

        <div class="admin-stat-card">
            <div class="report-stat-icon purple">U</div>
            <p>Utilisateurs</p>
            <strong><?= (int) $users['total'] ?></strong>
            <span><?= (int) $users['students'] ?> étudiants inscrits</span>
        </div>

        <div class="admin-stat-card">
            <div class="report-stat-icon blue">C</div>
            <p>Cours créés</p>
            <strong><?= (int) $courses['total'] ?></strong>
            <span><?= (int) $courses['published'] ?> cours publiés</span>
        </div>

        <div class="admin-stat-card">
            <div class="report-stat-icon green">I</div>
            <p>Inscriptions</p>
            <strong><?= (int) $enrollments['total'] ?></strong>
            <span><?= (int) $enrollments['active'] ?> inscriptions actives</span>
        </div>

        <div class="admin-stat-card">
            <div class="report-stat-icon orange">E</div>
            <p>Évaluations</p>
            <strong>
                <?= (int) $assignments['total'] + (int) $quizzes['total'] ?>
            </strong>
            <span>
                <?= (int) $assignments['total'] ?> devoirs ·
                <?= (int) $quizzes['total'] ?> quiz
            </span>
        </div>

    </div>

    <!-- GRAPHIQUE DES INSCRIPTIONS -->
    <div class="admin-panel reports-panel">

        <div class="admin-panel-header">
            <div>
                <h2>Évolution des inscriptions</h2>
                <p>Nombre de nouvelles inscriptions par mois.</p>
            </div>
            <span class="reports-period">6 derniers mois</span>
        </div>

        <div class="enrollment-chart">

            <?php foreach ($monthlyEnrollments as $month): ?>

                <?php
                    $height = $maxMonthlyEnrollments > 0
                        ? ($month['total'] / $maxMonthlyEnrollments) * 100
                        : 0;

                    if ($month['total'] > 0 && $height < 5) {
                        $height = 5;
                    }
                ?>

                <div class="enrollment-chart-column">

                    <div class="enrollment-chart-value">
                        <?= $month['total'] ?>
                    </div>

                    <div class="enrollment-chart-track">
                        <div
                            class="enrollment-chart-bar"
                            style="height: <?= $height ?>%;"
                        ></div>
                    </div>

                    <span><?= e($month['label']) ?></span>

                </div>

            <?php endforeach; ?>

        </div>

        <?php if ((int) $enrollments['total'] === 0): ?>
            <p class="reports-empty-note">
                Aucune inscription enregistrée pour le moment.
            </p>
        <?php endif; ?>

    </div>

    <!-- RÉPARTITION DES COURS -->
    <div class="reports-two-columns">

        <div class="admin-panel reports-panel">

            <div class="admin-panel-header">
                <div>
                    <h2>État des cours</h2>
                    <p>Répartition selon le statut des cours.</p>
                </div>
            </div>

            <?php
            $courseStatuses = [
                ['label' => 'Publiés', 'key' => 'published', 'class' => 'published'],
                ['label' => 'En attente', 'key' => 'pending', 'class' => 'pending'],
                ['label' => 'Brouillons', 'key' => 'draft', 'class' => 'draft'],
                ['label' => 'Rejetés', 'key' => 'rejected', 'class' => 'rejected'],
                ['label' => 'Archivés', 'key' => 'archived', 'class' => 'archived']
            ];
            ?>

            <div class="course-status-list">

                <?php foreach ($courseStatuses as $status): ?>

                    <div class="course-status-item">

                        <div class="course-status-info">
                            <span>
                                <i class="status-dot <?= e($status['class']) ?>"></i>
                                <?= e($status['label']) ?>
                            </span>

                            <strong>
                                <?= (int) $courses[$status['key']] ?>
                            </strong>
                        </div>

                        <div class="course-status-track">
                            <div
                                class="course-status-bar <?= e($status['class']) ?>"
                                style="width: <?= $coursePercentages[$status['key']] ?>%;"
                            ></div>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

        <!-- STATISTIQUES UTILISATEURS -->
        <div class="admin-panel reports-panel">

            <div class="admin-panel-header">
                <div>
                    <h2>Comptes utilisateurs</h2>
                    <p>Répartition des comptes de la plateforme.</p>
                </div>
            </div>

            <div class="user-report-list">

                <div class="user-report-item">
                    <div class="user-report-symbol students">E</div>
                    <div>
                        <strong>Étudiants</strong>
                        <span>Comptes étudiants</span>
                    </div>
                    <b><?= (int) $users['students'] ?></b>
                </div>

                <div class="user-report-item">
                    <div class="user-report-symbol teachers">P</div>
                    <div>
                        <strong>Enseignants</strong>
                        <span>Comptes enseignants</span>
                    </div>
                    <b><?= (int) $users['teachers'] ?></b>
                </div>

                <div class="user-report-item">
                    <div class="user-report-symbol admins">A</div>
                    <div>
                        <strong>Administrateurs</strong>
                        <span>Comptes administrateurs</span>
                    </div>
                    <b><?= (int) $users['admins'] ?></b>
                </div>

                <div class="user-report-divider"></div>

                <div class="user-report-summary">
                    <span>Comptes actifs</span>
                    <strong><?= (int) $users['active'] ?></strong>
                </div>

                <div class="user-report-summary">
                    <span>En attente</span>
                    <strong><?= (int) $users['pending'] ?></strong>
                </div>

                <div class="user-report-summary">
                    <span>Suspendus</span>
                    <strong><?= (int) $users['suspended'] ?></strong>
                </div>

            </div>

        </div>

    </div>

    <!-- COURS LES PLUS SUIVIS -->
    <div class="admin-panel reports-panel">

        <div class="admin-panel-header">
            <div>
                <h2>Les cours les plus suivis</h2>
                <p>Classement des cinq cours ayant le plus d'inscriptions.</p>
            </div>
        </div>

        <div class="admin-table-wrapper">
            <table class="admin-table reports-table">
                <thead>
                    <tr>
                        <th>Rang</th>
                        <th>Nom du cours</th>
                        <th>Statut</th>
                        <th>Inscriptions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$topCourses): ?>
                        <tr>
                            <td colspan="4">Aucun cours disponible.</td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($topCourses as $index => $course): ?>
                            <tr>
                                <td>
                                    <span class="report-rank">
                                        <?= $index + 1 ?>
                                    </span>
                                </td>

                                <td>
                                    <strong><?= e($course['title']) ?></strong>
                                </td>

                                <td>
                                    <span class="report-status <?= e($course['status']) ?>">
                                        <?= e(ucfirst($course['status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= (int) $course['enrollment_count'] ?>
                                    </strong>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>
            </table>
        </div>

    </div>

    <!-- ENSEIGNANTS LES PLUS ACTIFS -->
    <div class="admin-panel reports-panel">

        <div class="admin-panel-header">
            <div>
                <h2>Enseignants les plus actifs</h2>
                <p>Classement selon le nombre de cours publiés.</p>
            </div>
        </div>

        <div class="admin-table-wrapper">
            <table class="admin-table reports-table">
                <thead>
                    <tr>
                        <th>Rang</th>
                        <th>Enseignant</th>
                        <th>Cours publiés</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$topTeachers): ?>
                        <tr>
                            <td colspan="3">Aucun enseignant disponible.</td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($topTeachers as $index => $teacher): ?>
                            <tr>
                                <td>
                                    <span class="report-rank">
                                        <?= $index + 1 ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($teacher['first_name'] . ' ' . $teacher['last_name']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <strong>
                                        <?= (int) $teacher['published_courses'] ?>
                                    </strong>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>
            </table>
        </div>

    </div>

    <!-- STATISTIQUES DES ÉVALUATIONS -->
    <div class="admin-panel reports-panel">

        <div class="admin-panel-header">
            <div>
                <h2>Activité des évaluations</h2>
                <p>Résumé des devoirs, soumissions et quiz.</p>
            </div>
        </div>

        <div class="evaluation-report-grid">

            <div class="evaluation-report-card">
                <span>Devoirs créés</span>
                <strong><?= (int) $assignments['total'] ?></strong>
            </div>

            <div class="evaluation-report-card">
                <span>Total des soumissions</span>
                <strong><?= (int) $submissions['total'] ?></strong>
            </div>

            <div class="evaluation-report-card">
                <span>Soumissions à corriger</span>
                <strong><?= (int) $submissions['submitted'] ?></strong>
            </div>

            <div class="evaluation-report-card">
                <span>Soumissions corrigées</span>
                <strong><?= (int) $submissions['graded'] ?></strong>
            </div>

            <div class="evaluation-report-card">
                <span>Soumissions en retard</span>
                <strong><?= (int) $submissions['late'] ?></strong>
            </div>

            <div class="evaluation-report-card">
                <span>Quiz créés</span>
                <strong><?= (int) $quizzes['total'] ?></strong>
            </div>

            <div class="evaluation-report-card">
                <span>Tentatives de quiz</span>
                <strong><?= (int) $attempts['total'] ?></strong>
            </div>

        </div>

    </div>

    <!-- DERNIERS COURS PUBLIÉS -->
    <div class="admin-panel reports-panel">

        <div class="admin-panel-header">
            <div>
                <h2>Derniers cours publiés</h2>
                <p>Les cinq dernières publications sur EDUVENTA.</p>
            </div>
        </div>

        <div class="admin-table-wrapper">
            <table class="admin-table reports-table">
                <thead>
                    <tr>
                        <th>Cours</th>
                        <th>Enseignant</th>
                        <th>Date de publication</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$recentCourses): ?>
                        <tr>
                            <td colspan="3">Aucun cours publié.</td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($recentCourses as $course): ?>
                            <tr>
                                <td>
                                    <strong><?= e($course['title']) ?></strong>
                                </td>

                                <td>
                                    <?= e($course['first_name'] . ' ' . $course['last_name']) ?>
                                </td>

                                <td>
                                    <?= $course['published_at']
                                        ? e(date('d/m/Y', strtotime($course['published_at'])))
                                        : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>
            </table>
        </div>

    </div>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
