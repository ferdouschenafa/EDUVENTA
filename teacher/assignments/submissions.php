
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();

$teacherId = (int) current_user()['id'];

$pageTitle = 'Rendus des étudiants';
$activePage = 'assignments';

$assignmentId = (int) ($_GET['id'] ?? 0);

/*
|--------------------------------------------------------------------------
| Vérifier que le devoir appartient au professeur
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        a.*,
        c.title AS course_title
    FROM assignments a
    INNER JOIN courses c ON c.id = a.course_id
    WHERE a.id = ?
      AND a.teacher_id = ?
    LIMIT 1
");

$stmt->execute([$assignmentId, $teacherId]);

$assignment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
    auth_flash('error', 'Ce devoir est introuvable ou inaccessible.');
    auth_redirect('teacher/assignments/index.php');
}

/*
|--------------------------------------------------------------------------
| Récupérer les rendus des étudiants
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        s.id,
        s.student_id,
        s.submission_text,
        s.file_path,
        s.submitted_at,
        s.score,
        s.teacher_feedback,
        s.graded_at,
        s.status,
        u.first_name,
        u.last_name,
        u.email
    FROM assignment_submissions s
    INNER JOIN users u ON u.id = s.student_id
    WHERE s.assignment_id = ?
      AND s.status IN ('submitted', 'late', 'graded')
    ORDER BY
        CASE
            WHEN s.status IN ('submitted', 'late') THEN 0
            ELSE 1
        END,
        s.submitted_at DESC
");

$stmt->execute([$assignmentId]);

$submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$totalSubmissions = count($submissions);
$toCorrect = 0;
$corrected = 0;
$late = 0;

foreach ($submissions as $submission) {

    if ($submission['status'] === 'submitted') {
        $toCorrect++;
    }

    if ($submission['status'] === 'late') {
        $toCorrect++;
        $late++;
    }

    if ($submission['status'] === 'graded') {
        $corrected++;
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <span class="teacher-page-eyebrow">ÉVALUATIONS</span>
        <h2>Rendus des étudiants</h2>
        <p>
            Consulte les travaux remis pour ce devoir et corrige-les.
        </p>
    </div>

    <a href="<?= e(url('teacher/assignments/index.php')) ?>"
       class="teacher-assignment-secondary-button">
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux devoirs
    </a>
</div>

<div class="teacher-assignment-context">
    <div>
        <span>Cours</span>
        <strong><?= e($assignment['course_title']) ?></strong>
    </div>

    <div>
        <span>Devoir</span>
        <strong><?= e($assignment['title']) ?></strong>
    </div>

    <div>
        <span>Note maximale</span>
        <strong><?= e($assignment['max_score']) ?> points</strong>
    </div>
</div>

<div class="teacher-assignment-stats">

    <div class="teacher-assignment-stat">
        <span class="teacher-assignment-stat-icon purple">
            <i class="fa-solid fa-users"></i>
        </span>
        <div>
            <strong><?= $totalSubmissions ?></strong>
            <span>Rendus reçus</span>
        </div>
    </div>

    <div class="teacher-assignment-stat">
        <span class="teacher-assignment-stat-icon orange">
            <i class="fa-solid fa-clock"></i>
        </span>
        <div>
            <strong><?= $toCorrect ?></strong>
            <span>À corriger</span>
        </div>
    </div>

    <div class="teacher-assignment-stat">
        <span class="teacher-assignment-stat-icon green">
            <i class="fa-solid fa-check-circle"></i>
        </span>
        <div>
            <strong><?= $corrected ?></strong>
            <span>Corrigés</span>
        </div>
    </div>

    <div class="teacher-assignment-stat">
        <span class="teacher-assignment-stat-icon red">
            <i class="fa-solid fa-hourglass-end"></i>
        </span>
        <div>
            <strong><?= $late ?></strong>
            <span>En retard</span>
        </div>
    </div>

</div>

<div class="teacher-assignment-submissions-panel">

    <div class="teacher-assignment-panel-heading">
        <div>
            <h3>Liste des rendus</h3>
            <p>Les travaux des étudiants inscrits à ce cours.</p>
        </div>
    </div>

    <?php if (empty($submissions)): ?>

        <div class="teacher-assignment-empty">
            <i class="fa-solid fa-inbox"></i>
            <h3>Aucun rendu pour le moment</h3>
            <p>
                Les rendus des étudiants apparaîtront ici lorsqu'ils auront
                remis leur travail.
            </p>
        </div>

    <?php else: ?>

        <div class="teacher-assignment-table-wrapper">

            <table class="teacher-assignment-table">

                <thead>
                    <tr>
                        <th>Étudiant</th>
                        <th>Date de remise</th>
                        <th>Statut</th>
                        <th>Note</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($submissions as $submission): ?>

                        <?php
                        $statusLabels = [
                            'submitted' => 'À corriger',
                            'late' => 'En retard',
                            'graded' => 'Corrigé'
                        ];

                        $statusClasses = [
                            'submitted' => 'pending',
                            'late' => 'late',
                            'graded' => 'graded'
                        ];
                        ?>

                        <tr>

                            <td>
                                <div class="teacher-assignment-student">
                                    <span class="teacher-assignment-student-avatar">
                                        <?= e(
                                            strtoupper(
                                                substr($submission['first_name'], 0, 1)
                                            )
                                        ) ?>
                                    </span>

                                    <div>
                                        <strong>
                                            <?= e(
                                                $submission['first_name'] . ' ' .
                                                $submission['last_name']
                                            ) ?>
                                        </strong>
                                        <small><?= e($submission['email']) ?></small>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <?= $submission['submitted_at']
                                    ? e(date(
                                        'd/m/Y à H:i',
                                        strtotime($submission['submitted_at'])
                                    ))
                                    : '—' ?>
                            </td>

                            <td>
                                <span class="teacher-assignment-status <?= e(
                                    $statusClasses[$submission['status']] ?? ''
                                ) ?>">
                                    <?= e(
                                        $statusLabels[$submission['status']] ?? $submission['status']
                                    ) ?>
                                </span>
                            </td>

                            <td>
                                <?php if ($submission['status'] === 'graded'): ?>
                                    <strong>
                                        <?= e($submission['score']) ?>
                                        / <?= e($assignment['max_score']) ?>
                                    </strong>
                                <?php else: ?>
                                    <span class="teacher-assignment-muted">Non noté</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <a
                                    href="<?= e(url(
                                        'teacher/assignments/correct.php?id=' .
                                        (int) $submission['id']
                                    )) ?>"
                                    class="teacher-assignment-action-button"
                                >
                                    <i class="fa-solid fa-pen-to-square"></i>

                                    <?= $submission['status'] === 'graded'
                                        ? 'Voir / modifier'
                                        : 'Corriger' ?>
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
