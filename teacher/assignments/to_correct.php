
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Copies à corriger';
$activePage = 'to_correct';

/*
|--------------------------------------------------------------------------
| Récupérer les copies qui attendent une correction
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        s.id AS submission_id,
        s.submitted_at,
        s.status,
        s.submission_text,
        s.file_path,
        a.id AS assignment_id,
        a.title AS assignment_title,
        a.max_score,
        c.title AS course_title,
        u.first_name,
        u.last_name,
        u.email
    FROM assignment_submissions s
    INNER JOIN assignments a ON a.id = s.assignment_id
    INNER JOIN courses c ON c.id = a.course_id
    INNER JOIN users u ON u.id = s.student_id
    WHERE a.teacher_id = ?
      AND c.teacher_id = ?
      AND s.status IN ('submitted', 'late')
    ORDER BY
        CASE WHEN s.status = 'late' THEN 0 ELSE 1 END,
        s.submitted_at ASC
");

$stmt->execute([$teacherId, $teacherId]);
$submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$totalToCorrect = count($submissions);
$totalLate = 0;

foreach ($submissions as $submission) {
    if ($submission['status'] === 'late') {
        $totalLate++;
    }
}

$totalNormal = $totalToCorrect - $totalLate;

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <span class="teacher-page-eyebrow">ÉVALUATIONS</span>
        <h2>Copies à corriger</h2>
        <p>
            Retrouvez ici tous les travaux remis par vos étudiants
            qui attendent encore une correction.
        </p>
    </div>

    <a href="<?= e(url('teacher/assignments/index.php')) ?>"
       class="teacher-assignment-secondary-button">
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux devoirs
    </a>
</div>

<section class="teacher-assignment-stats">

    <div class="teacher-assignment-stat">
        <span class="teacher-assignment-stat-icon purple">
            <i class="fa-solid fa-inbox"></i>
        </span>
        <div>
            <strong><?= $totalToCorrect ?></strong>
            <span>Total à corriger</span>
        </div>
    </div>

    <div class="teacher-assignment-stat">
        <span class="teacher-assignment-stat-icon orange">
            <i class="fa-solid fa-clock"></i>
        </span>
        <div>
            <strong><?= $totalNormal ?></strong>
            <span>Rendus à temps</span>
        </div>
    </div>

    <div class="teacher-assignment-stat">
        <span class="teacher-assignment-stat-icon red">
            <i class="fa-solid fa-hourglass-end"></i>
        </span>
        <div>
            <strong><?= $totalLate ?></strong>
            <span>Rendus en retard</span>
        </div>
    </div>

</section>

<section class="teacher-assignment-submissions-panel">

    <div class="teacher-assignment-panel-heading">
        <div>
            <h3>Travaux en attente</h3>
            <p>
                <?= $totalToCorrect ?>
                copie(s) nécessitent votre attention.
            </p>
        </div>
    </div>

    <?php if (empty($submissions)): ?>

        <div class="teacher-assignment-empty">
            <div class="teacher-assignment-empty-icon">
                <i class="fa-solid fa-circle-check"></i>
            </div>

            <h3>Aucune copie à corriger</h3>

            <p>
                Tous les travaux remis ont été corrigés.
                Les nouveaux rendus apparaîtront ici.
            </p>
        </div>

    <?php else: ?>

        <div class="teacher-assignment-table-wrapper">

            <table class="teacher-assignment-table">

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

                    <?php foreach ($submissions as $submission): ?>

                        <?php
                        $isLate = $submission['status'] === 'late';
                        ?>

                        <tr>

                            <td>
                                <div class="teacher-assignment-student">

                                    <div class="teacher-assignment-student-avatar">
                                        <?= e(strtoupper(
                                            substr($submission['first_name'], 0, 1)
                                        )) ?>
                                    </div>

                                    <div>
                                        <strong>
                                            <?= e(
                                                $submission['first_name'] . ' ' .
                                                $submission['last_name']
                                            ) ?>
                                        </strong>

                                        <small>
                                            <?= e($submission['email']) ?>
                                        </small>
                                    </div>

                                </div>
                            </td>

                            <td>
                                <strong>
                                    <?= e($submission['assignment_title']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e($submission['course_title']) ?>
                            </td>

                            <td>
                                <?= $submission['submitted_at']
                                    ? e(date(
                                        'd/m/Y à H:i',
                                        strtotime($submission['submitted_at'])
                                    ))
                                    : 'Date inconnue' ?>
                            </td>

                            <td>
                                <span class="teacher-assignment-status <?= $isLate ? 'late' : 'pending' ?>">
                                    <?= $isLate ? 'En retard' : 'À corriger' ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    href="<?= e(url(
                                        'teacher/assignments/correct.php?id=' .
                                        (int) $submission['submission_id']
                                    )) ?>"
                                    class="teacher-assignment-action"
                                >
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    Corriger
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
