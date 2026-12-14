
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Mes devoirs';
$activePage = 'assignments';

$statusLabels = [
    'draft' => 'Brouillon',
    'submitted' => 'Envoyé',
    'graded' => 'Corrigé',
    'late' => 'Envoyé en retard'
];

$stmt = $pdo->prepare("
    SELECT
        a.id,
        a.title,
        a.instructions,
        a.due_at,
        a.max_score,
        a.created_at,
        c.title AS course_title,
        s.id AS submission_id,
        s.status AS submission_status,
        s.score,
        s.submitted_at,
        s.graded_at
    FROM assignments a
    INNER JOIN courses c
        ON c.id = a.course_id
    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
    LEFT JOIN assignment_submissions s
        ON s.assignment_id = a.id
       AND s.student_id = ?
    WHERE a.status = 'published'
    ORDER BY
        CASE
            WHEN a.due_at IS NULL THEN 1
            ELSE 0
        END,
        a.due_at ASC,
        a.created_at DESC
");

$stmt->execute([$studentId, $studentId]);

$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Statistiques */
$stats = [
    'total' => count($assignments),
    'pending' => 0,
    'submitted' => 0,
    'graded' => 0,
    'late' => 0
];

foreach ($assignments as $assignment) {

    $status = $assignment['submission_status'];

    if ($status === null || $status === 'draft') {
        $stats['pending']++;
    } elseif ($status === 'submitted') {
        $stats['submitted']++;
    } elseif ($status === 'graded') {
        $stats['graded']++;
    } elseif ($status === 'late') {
        $stats['late']++;
    }
}

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Mes devoirs</h2>
        <p>
            Consultez les consignes, envoyez vos travaux et suivez vos résultats.
        </p>
    </div>

</div>

<section class="student-stats-grid">

    <article class="student-stat-card">
        <div class="student-stat-icon purple">
            <i class="fa-solid fa-file-lines"></i>
        </div>
        <div>
            <span>Total des devoirs</span>
            <strong><?= $stats['total'] ?></strong>
            <small>Devoirs disponibles</small>
        </div>
    </article>

    <article class="student-stat-card">
        <div class="student-stat-icon orange">
            <i class="fa-solid fa-hourglass-half"></i>
        </div>
        <div>
            <span>À rendre</span>
            <strong><?= $stats['pending'] ?></strong>
            <small>En attente d'envoi</small>
        </div>
    </article>

    <article class="student-stat-card">
        <div class="student-stat-icon blue">
            <i class="fa-solid fa-paper-plane"></i>
        </div>
        <div>
            <span>Envoyés</span>
            <strong><?= $stats['submitted'] + $stats['late'] ?></strong>
            <small>Travaux transmis</small>
        </div>
    </article>

    <article class="student-stat-card">
        <div class="student-stat-icon green">
            <i class="fa-solid fa-circle-check"></i>
        </div>
        <div>
            <span>Corrigés</span>
            <strong><?= $stats['graded'] ?></strong>
            <small>Résultats disponibles</small>
        </div>
    </article>

</section>

<section class="student-catalog-section">

    <div class="student-section-heading">

        <div>
            <h2>Liste des devoirs</h2>
            <p>Les devoirs associés à vos formations.</p>
        </div>

        <span class="student-result-count">
            <?= count($assignments) ?> devoir(s)
        </span>

    </div>

    <?php if (!$assignments): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-file-circle-check"></i>

            <h3>Aucun devoir disponible</h3>

            <p>
                Les devoirs publiés par vos enseignants apparaîtront ici.
            </p>

        </div>

    <?php else: ?>

        <div class="student-assignment-list">

            <?php foreach ($assignments as $assignment): ?>

                <?php

                $status = $assignment['submission_status'];

                if ($status === null || $status === 'draft') {
                    $statusClass = 'pending';
                    $statusText = 'À rendre';
                } else {
                    $statusClass = $status;
                    $statusText = $statusLabels[$status] ?? $status;
                }

                $isExpired = $assignment['due_at']
                    && strtotime($assignment['due_at']) < time();

                ?>

                <article class="student-assignment-card">

                    <div class="student-assignment-icon">
                        <i class="fa-solid fa-file-lines"></i>
                    </div>

                    <div class="student-assignment-content">

                        <span class="student-assignment-course">
                            <?= e($assignment['course_title']) ?>
                        </span>

                        <h3><?= e($assignment['title']) ?></h3>

                        <div class="student-assignment-meta">

                            <span>
                                <i class="fa-solid fa-star"></i>
                                <?= e($assignment['max_score']) ?> points
                            </span>

                            <span>
                                <i class="fa-regular fa-calendar"></i>

                                <?php if ($assignment['due_at']): ?>

                                    Date limite :
                                    <?= e(date(
                                        'd/m/Y à H:i',
                                        strtotime($assignment['due_at'])
                                    )) ?>

                                <?php else: ?>

                                    Sans date limite

                                <?php endif; ?>

                            </span>

                        </div>

                    </div>

                    <div class="student-assignment-side">

                        <span class="student-assignment-status <?= e($statusClass) ?>">
                            <?= e($statusText) ?>
                        </span>

                        <?php if ($status === 'graded' && $assignment['score'] !== null): ?>

                            <strong class="student-assignment-score">
                                <?= e($assignment['score']) ?>
                                / <?= e($assignment['max_score']) ?>
                            </strong>

                        <?php endif; ?>

                        <a
                            href="<?= e(url('student/assignments/details.php?id=' . (int) $assignment['id'])) ?>"
                            class="teacher-btn teacher-btn-primary"
                        >
                            Consulter
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
