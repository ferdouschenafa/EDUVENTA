<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Gestion des évaluations';
$activePage = 'assessments';

$error = '';

/* Modifier le statut d'une évaluation */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {
        $id = (int) ($_POST['evaluation_id'] ?? 0);
        $type = $_POST['evaluation_type'] ?? '';
        $status = $_POST['status'] ?? '';

        $allowedStatuses = ['draft', 'published', 'closed'];

        if ($id <= 0 || !in_array($type, ['assignment', 'quiz'], true)
            || !in_array($status, $allowedStatuses, true)) {
            $error = 'Données invalides.';
        } else {
            $table = $type === 'assignment' ? 'assignments' : 'quizzes';

            $stmt = $pdo->prepare("UPDATE {$table} SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);

            header('Location: ' . url('admin/assessments/assignments.php?updated=1'));
            exit;
        }
    }
}

/* Récupérer les devoirs */
$assignments = $pdo->query("
    SELECT
        a.id,
        a.title,
        a.status,
        a.due_at,
        a.max_score,
        c.title AS course_title,
        u.first_name,
        u.last_name,
        (
            SELECT COUNT(*)
            FROM assignment_submissions s
            WHERE s.assignment_id = a.id
        ) AS submissions_count
    FROM assignments a
    INNER JOIN courses c ON c.id = a.course_id
    INNER JOIN users u ON u.id = a.teacher_id
    ORDER BY a.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* Récupérer les quiz */
$quizzes = $pdo->query("
    SELECT
        q.id,
        q.title,
        q.status,
        q.duration_minutes,
        q.passing_score,
        q.max_attempts,
        c.title AS course_title,
        u.first_name,
        u.last_name,
        (
            SELECT COUNT(*)
            FROM quiz_attempts qa
            WHERE qa.quiz_id = q.id
        ) AS attempts_count
    FROM quizzes q
    INNER JOIN courses c ON c.id = q.course_id
    INNER JOIN users u ON u.id = q.teacher_id
    ORDER BY q.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page">

    <?php if ($error): ?>
        <div class="admin-alert admin-alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <div class="admin-alert admin-alert-success">
            Statut de l'évaluation mis à jour.
        </div>
    <?php endif; ?>

    <div class="admin-panel">
        <div class="admin-panel-header">
            <div>
                <h2>Devoirs</h2>
                <p>Consulter les devoirs créés par les enseignants.</p>
            </div>
        </div>

        <div class="admin-table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Devoir</th>
                        <th>Cours</th>
                        <th>Enseignant</th>
                        <th>Soumissions</th>
                        <th>Date limite</th>
                        <th>Statut</th>
                        <th>Modifier</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$assignments): ?>
                        <tr><td colspan="7">Aucun devoir enregistré.</td></tr>
                    <?php else: ?>
                        <?php foreach ($assignments as $item): ?>
                            <tr>
                                <td>
                                    <strong><?= e($item['title']) ?></strong>
                                    <small>Note maximale : <?= e($item['max_score']) ?></small>
                                </td>

                                <td><?= e($item['course_title']) ?></td>

                                <td>
                                    <?= e($item['first_name'] . ' ' . $item['last_name']) ?>
                                </td>

                                <td><?= (int) $item['submissions_count'] ?></td>

                                <td>
                                    <?= $item['due_at']
                                        ? e(date('d/m/Y H:i', strtotime($item['due_at'])))
                                        : 'Aucune limite' ?>
                                </td>

                                <td>
                                    <span class="admin-status admin-status-<?= e($item['status']) ?>">
                                        <?= e(ucfirst($item['status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <form method="POST" class="admin-inline-form">
                                        <input type="hidden" name="csrf_token"
                                               value="<?= e(auth_csrf_token()) ?>">
                                        <input type="hidden" name="evaluation_id"
                                               value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="evaluation_type"
                                               value="assignment">

                                        <select name="status">
                                            <option value="draft" <?= $item['status'] === 'draft' ? 'selected' : '' ?>>Brouillon</option>
                                            <option value="published" <?= $item['status'] === 'published' ? 'selected' : '' ?>>Publié</option>
                                            <option value="closed" <?= $item['status'] === 'closed' ? 'selected' : '' ?>>Fermé</option>
                                        </select>

                                        <button class="admin-btn admin-btn-small" type="submit">
                                            Enregistrer
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-header">
            <div>
                <h2>Quiz</h2>
                <p>Consulter les quiz et les tentatives des étudiants.</p>
            </div>
        </div>

        <div class="admin-table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Quiz</th>
                        <th>Cours</th>
                        <th>Enseignant</th>
                        <th>Durée</th>
                        <th>Tentatives</th>
                        <th>Statut</th>
                        <th>Modifier</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$quizzes): ?>
                        <tr><td colspan="7">Aucun quiz enregistré.</td></tr>
                    <?php else: ?>
                        <?php foreach ($quizzes as $item): ?>
                            <tr>
                                <td>
                                    <strong><?= e($item['title']) ?></strong>
                                    <small>Note de passage : <?= e($item['passing_score']) ?></small>
                                </td>

                                <td><?= e($item['course_title']) ?></td>

                                <td>
                                    <?= e($item['first_name'] . ' ' . $item['last_name']) ?>
                                </td>

                                <td><?= (int) $item['duration_minutes'] ?> min</td>

                                <td><?= (int) $item['attempts_count'] ?></td>

                                <td>
                                    <span class="admin-status admin-status-<?= e($item['status']) ?>">
                                        <?= e(ucfirst($item['status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <form method="POST" class="admin-inline-form">
                                        <input type="hidden" name="csrf_token"
                                               value="<?= e(auth_csrf_token()) ?>">
                                        <input type="hidden" name="evaluation_id"
                                               value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="evaluation_type"
                                               value="quiz">

                                        <select name="status">
                                            <option value="draft" <?= $item['status'] === 'draft' ? 'selected' : '' ?>>Brouillon</option>
                                            <option value="published" <?= $item['status'] === 'published' ? 'selected' : '' ?>>Publié</option>
                                            <option value="closed" <?= $item['status'] === 'closed' ? 'selected' : '' ?>>Fermé</option>
                                        </select>

                                        <button class="admin-btn admin-btn-small" type="submit">
                                            Enregistrer
                                        </button>
                                    </form>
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