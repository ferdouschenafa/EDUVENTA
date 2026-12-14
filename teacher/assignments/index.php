
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Gestion des devoirs';
$activePage = 'assignments';

$error = '';

/*
|--------------------------------------------------------------------------
| Modifier le statut d'un devoir
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {

        $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
        $newStatus = $_POST['status'] ?? '';

        if (
            !$assignmentId ||
            !in_array($newStatus, ['draft', 'published', 'closed'], true)
        ) {
            $error = 'Les informations envoyées sont invalides.';
        } else {

            $check = $pdo->prepare("
                SELECT a.id
                FROM assignments a
                INNER JOIN courses c ON c.id = a.course_id
                WHERE a.id = ?
                AND a.teacher_id = ?
                AND c.teacher_id = ?
                LIMIT 1
            ");

            $check->execute([
                $assignmentId,
                $teacherId,
                $teacherId
            ]);

            if (!$check->fetch()) {
                $error = 'Ce devoir est introuvable ou ne vous appartient pas.';
            } else {

                $update = $pdo->prepare("
                    UPDATE assignments
                    SET status = ?
                    WHERE id = ?
                    AND teacher_id = ?
                ");

                $update->execute([
                    $newStatus,
                    $assignmentId,
                    $teacherId
                ]);

                auth_flash('success', 'Le statut du devoir a été mis à jour.');

                auth_redirect('teacher/assignments/index.php');
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Récupérer les devoirs de l'enseignant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        a.*,
        c.title AS course_title,

        (
            SELECT COUNT(*)
            FROM assignment_submissions s
            WHERE s.assignment_id = a.id
            AND s.status IN ('submitted', 'late', 'graded')
        ) AS submissions_count,

        (
            SELECT COUNT(*)
            FROM assignment_submissions s
            WHERE s.assignment_id = a.id
            AND s.status IN ('submitted', 'late')
        ) AS to_correct_count

    FROM assignments a

    INNER JOIN courses c ON c.id = a.course_id

    WHERE a.teacher_id = ?
    AND c.teacher_id = ?

    ORDER BY a.created_at DESC
");

$stmt->execute([$teacherId, $teacherId]);

$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$stats = [
    'total' => count($assignments),
    'draft' => 0,
    'published' => 0,
    'closed' => 0,
    'to_correct' => 0
];

foreach ($assignments as $assignment) {

    if (isset($stats[$assignment['status']])) {
        $stats[$assignment['status']]++;
    }

    $stats['to_correct'] += (int) $assignment['to_correct_count'];
}

$statusLabels = [
    'draft' => 'Brouillon',
    'published' => 'Publié',
    'closed' => 'Fermé'
];

$statusClasses = [
    'draft' => 'draft',
    'published' => 'published',
    'closed' => 'closed'
];

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">

    <div>
        <h2>Gestion des devoirs</h2>

        <p>
            Créez des devoirs, suivez les travaux remis
            et corrigez les soumissions des étudiants.
        </p>
    </div>

    <a
        class="teacher-btn teacher-btn-primary"
        href="<?= e(url('teacher/assignments/add.php')) ?>"
    >
        <i class="fa-solid fa-plus"></i>
        Créer un devoir
    </a>

</div>

<?php if ($error): ?>

    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<!-- Statistiques -->

<section class="teacher-assignment-stats">

    <article>
        <span>Total des devoirs</span>
        <strong><?= $stats['total'] ?></strong>
    </article>

    <article>
        <span>Brouillons</span>
        <strong><?= $stats['draft'] ?></strong>
    </article>

    <article>
        <span>Publiés</span>
        <strong><?= $stats['published'] ?></strong>
    </article>

    <article>
        <span>À corriger</span>
        <strong><?= $stats['to_correct'] ?></strong>
    </article>

</section>

<?php if (empty($assignments)): ?>

    <section class="teacher-assignment-empty">

        <div class="teacher-assignment-empty-icon">
            <i class="fa-solid fa-file-pen"></i>
        </div>

        <h3>Aucun devoir pour le moment</h3>

        <p>
            Créez votre premier devoir pour commencer
            à recevoir les travaux des étudiants.
        </p>

        <a
            class="teacher-btn teacher-btn-primary"
            href="<?= e(url('teacher/assignments/add.php')) ?>"
        >
            <i class="fa-solid fa-plus"></i>
            Créer mon premier devoir
        </a>

    </section>

<?php else: ?>

    <div class="teacher-assignment-list">

        <?php foreach ($assignments as $assignment): ?>

            <?php
            $status = $assignment['status'];
            ?>

            <article class="teacher-assignment-card">

                <div class="teacher-assignment-card-main">

                    <div class="teacher-assignment-card-heading">

                        <span class="teacher-assignment-course">
                            <i class="fa-solid fa-book"></i>
                            <?= e($assignment['course_title']) ?>
                        </span>

                        <span class="teacher-assignment-status <?= e($statusClasses[$status] ?? 'draft') ?>">
                            <?= e($statusLabels[$status] ?? $status) ?>
                        </span>

                    </div>

                    <h3>
                        <?= e($assignment['title']) ?>
                    </h3>

                    <p>
                        <?= e(
                            mb_strimwidth(
                                trim(strip_tags($assignment['instructions'])),
                                0,
                                190,
                                '…',
                                'UTF-8'
                            )
                        ) ?>
                    </p>

                    <div class="teacher-assignment-meta">

                        <span>
                            <i class="fa-solid fa-star"></i>
                            Note maximale :
                            <?= e($assignment['max_score']) ?>
                        </span>

                        <span>
                            <i class="fa-solid fa-calendar"></i>
                            Échéance :

                            <?php if ($assignment['due_at']): ?>

                                <?= e(date(
                                    'd/m/Y à H:i',
                                    strtotime($assignment['due_at'])
                                )) ?>

                            <?php else: ?>

                                Aucune

                            <?php endif; ?>
                        </span>

                        <span>
                            <i class="fa-solid fa-paper-plane"></i>
                            <?= (int) $assignment['submissions_count'] ?>
                            remise(s)
                        </span>

                    </div>

                </div>

                <div class="teacher-assignment-card-actions">

                    <a
                        class="teacher-assignment-action"
                        href="<?= e(url(
                            'teacher/assignments/submissions.php?id=' .
                            (int) $assignment['id']
                        )) ?>"
                    >
                        <i class="fa-solid fa-inbox"></i>
                        Voir les soumissions

                        <?php if ((int) $assignment['to_correct_count'] > 0): ?>

                            <span class="teacher-assignment-count">
                                <?= (int) $assignment['to_correct_count'] ?>
                            </span>

                        <?php endif; ?>

                    </a>

                    <form
                        method="post"
                        class="teacher-assignment-status-form"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(auth_csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="assignment_id"
                            value="<?= (int) $assignment['id'] ?>"
                        >

                        <label for="status-<?= (int) $assignment['id'] ?>">
                            Statut du devoir
                        </label>

                        <select
                            id="status-<?= (int) $assignment['id'] ?>"
                            name="status"
                        >

                            <?php foreach ($statusLabels as $value => $label): ?>

                                <option
                                    value="<?= e($value) ?>"
                                    <?= $status === $value ? 'selected' : '' ?>
                                >
                                    <?= e($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button
                            type="submit"
                            class="teacher-assignment-small-button"
                        >
                            Enregistrer
                        </button>

                    </form>

                </div>

            </article>

        <?php endforeach; ?>

    </div>

<?php endif; ?>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
