
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Détails du cours';
$activePage = 'courses';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    http_response_code(404);
    exit('Cours introuvable.');
}

$statusLabels = [
    'draft' => 'Brouillon',
    'pending' => 'En attente',
    'published' => 'Publié',
    'rejected' => 'Rejeté',
    'archived' => 'Archivé'
];

$lessonStatusLabels = [
    'draft' => 'Brouillon',
    'published' => 'Publiée'
];

$errors = [];
$rejectionReason = '';

/*
|--------------------------------------------------------------------------
| Récupération du cours
|--------------------------------------------------------------------------
*/

function getAdminCourse(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            c.*,
            u.first_name,
            u.last_name,
            u.email,
            cat.name AS category_name
        FROM courses c
        INNER JOIN users u ON u.id = c.teacher_id
        LEFT JOIN categories cat ON cat.id = c.category_id
        WHERE c.id = :id
        LIMIT 1
    ");

    $stmt->execute(['id' => $id]);

    $course = $stmt->fetch(PDO::FETCH_ASSOC);

    return $course ?: null;
}

$course = getAdminCourse($pdo, (int) $id);

if (!$course) {
    http_response_code(404);
    exit('Cours introuvable.');
}

/*
|--------------------------------------------------------------------------
| Changement du statut
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $rejectionReason = trim($_POST['rejection_reason'] ?? '');

    if (!hash_equals(auth_csrf_token(), $_POST['_csrf'] ?? '')) {

        $errors[] = 'Session de sécurité invalide. Actualisez la page.';

    } elseif (($_POST['action'] ?? '') !== 'update_status') {

        $errors[] = 'Action non reconnue.';

    } else {

        $newStatus = $_POST['status'] ?? '';

        if (!array_key_exists($newStatus, $statusLabels)) {

            $errors[] = 'Statut invalide.';

        } elseif ($newStatus === $course['status']) {

            $errors[] = 'Le cours possède déjà ce statut.';

        } elseif ($newStatus === 'rejected' && $rejectionReason === '') {

            $errors[] = 'Veuillez indiquer le motif du rejet.';

        } else {

            try {

                $pdo->beginTransaction();

                $reason = ($newStatus === 'rejected')
                    ? $rejectionReason
                    : null;

                $update = $pdo->prepare("
                    UPDATE courses
                    SET
                        status = :status,
                        rejection_reason = :reason,
                        published_at = CASE
                            WHEN :published_status = 'published'
                            THEN COALESCE(published_at, NOW())
                            ELSE NULL
                        END
                    WHERE id = :id
                    AND status = :old_status
                ");

                $update->execute([
                    ':status' => $newStatus,
                    ':reason' => $reason,
                    ':published_status' => $newStatus,
                    ':id' => $id,
                    ':old_status' => $course['status']
                ]);

                if ($update->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Le statut du cours a changé. Actualisez la page.'
                    );
                }

                $notificationData = [
                    'draft' => [
                        'title' => 'Cours remis en brouillon',
                        'type' => 'course_draft',
                        'message' => 'Votre cours « ' . $course['title']
                            . ' » a été remis en brouillon par l’administrateur.'
                    ],

                    'pending' => [
                        'title' => 'Cours en attente',
                        'type' => 'course_pending',
                        'message' => 'Votre cours « ' . $course['title']
                            . ' » a été placé en attente par l’administrateur.'
                    ],

                    'published' => [
                        'title' => 'Cours publié',
                        'type' => 'course_approved',
                        'message' => 'Félicitations ! Votre cours « '
                            . $course['title']
                            . ' » a été publié par l’administrateur.'
                    ],

                    'rejected' => [
                        'title' => 'Cours refusé',
                        'type' => 'course_rejected',
                        'message' => 'Votre cours « ' . $course['title']
                            . ' » a été rejeté. Motif : ' . $rejectionReason
                    ],

                    'archived' => [
                        'title' => 'Cours archivé',
                        'type' => 'course_archived',
                        'message' => 'Votre cours « ' . $course['title']
                            . ' » a été archivé par l’administrateur.'
                    ]
                ];

                $notificationInfo = $notificationData[$newStatus];

                $notification = $pdo->prepare("
                    INSERT INTO notifications
                        (user_id, title, message, type, related_url)
                    VALUES
                        (:user_id, :title, :message, :type, :related_url)
                ");

                $notification->execute([
                    ':user_id' => $course['teacher_id'],
                    ':title' => $notificationInfo['title'],
                    ':message' => $notificationInfo['message'],
                    ':type' => $notificationInfo['type'],
                    ':related_url' => 'teacher/courses/details.php?id=' . $id
                ]);

                $pdo->commit();

                header(
                    'Location: ' . url(
                        'admin/courses/details.php?id=' . $id . '&updated=1'
                    )
                );
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Erreur changement statut cours : ' . $e->getMessage()
                );

                $errors[] = 'Impossible de modifier le statut. '
                    . 'Veuillez réessayer.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Actualiser le cours après le traitement du formulaire
|--------------------------------------------------------------------------
*/

$course = getAdminCourse($pdo, (int) $id);

if (!$course) {
    http_response_code(404);
    exit('Cours introuvable.');
}

/*
|--------------------------------------------------------------------------
| Récupérer les sections et les leçons du cours
|--------------------------------------------------------------------------
*/

$sections = [];

$sectionQuery = $pdo->prepare("
    SELECT *
    FROM course_sections
    WHERE course_id = :course_id
    ORDER BY sort_order ASC, id ASC
");

$sectionQuery->execute(['course_id' => $id]);

$sections = $sectionQuery->fetchAll(PDO::FETCH_ASSOC);

$totalLessons = 0;
$totalResources = 0;

foreach ($sections as &$section) {

    $lessonQuery = $pdo->prepare("
        SELECT *
        FROM lessons
        WHERE section_id = :section_id
        ORDER BY sort_order ASC, id ASC
    ");

    $lessonQuery->execute([
        'section_id' => $section['id']
    ]);

    $section['lessons'] = $lessonQuery->fetchAll(PDO::FETCH_ASSOC);

    $totalLessons += count($section['lessons']);

    foreach ($section['lessons'] as &$lesson) {

        $resourceQuery = $pdo->prepare("
            SELECT *
            FROM lesson_resources
            WHERE lesson_id = :lesson_id
            ORDER BY id ASC
        ");

        $resourceQuery->execute([
            'lesson_id' => $lesson['id']
        ]);

        $lesson['resources'] = $resourceQuery->fetchAll(PDO::FETCH_ASSOC);

        $totalResources += count($lesson['resources']);
    }

    unset($lesson);
}

unset($section);

$totalSections = count($sections);

require dirname(__DIR__) . '/_header.php';
?>

<!-- INTRODUCTION -->

<section class="admin-page-intro">
    <div>
        <h2><?= e($course['title']) ?></h2>
        <p>
            Consultez les informations et examinez le contenu pédagogique
            avant de prendre une décision.
        </p>
    </div>

    <a class="admin-btn admin-btn-light"
       href="<?= e(url('admin/courses/index.php')) ?>">
        Retour aux cours
    </a>
</section>

<?php if (isset($_GET['updated'])): ?>
    <div class="admin-alert admin-alert-success">
        Le statut du cours a été modifié avec succès.
        Une notification a été envoyée à l'enseignant.
    </div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="admin-alert admin-alert-error">
        <?= e($error) ?>
    </div>
<?php endforeach; ?>


<!-- INFORMATIONS GÉNÉRALES -->

<section class="admin-panel course-detail-panel">

    <div class="course-section-heading">
        <div>
            <h3>Informations générales</h3>
            <p>Informations principales sur le cours et son enseignant.</p>
        </div>

        <span class="course-status-badge status-<?= e($course['status']) ?>">
            <?= e($statusLabels[$course['status']] ?? $course['status']) ?>
        </span>
    </div>

    <div class="course-detail-grid">

        <div>
            <span>Titre du cours</span>
            <strong><?= e($course['title']) ?></strong>
        </div>

        <div>
            <span>Enseignant</span>
            <strong>
                <?= e($course['first_name'] . ' ' . $course['last_name']) ?>
            </strong>
        </div>

        <div>
            <span>Adresse e-mail</span>
            <strong><?= e($course['email']) ?></strong>
        </div>

        <div>
            <span>Catégorie</span>
            <strong>
                <?= e($course['category_name'] ?? 'Sans catégorie') ?>
            </strong>
        </div>

        <div>
            <span>Niveau</span>
            <strong><?= e($course['level']) ?></strong>
        </div>

        <div>
            <span>Langue</span>
            <strong><?= e($course['language']) ?></strong>
        </div>

        <div>
            <span>Prix</span>
            <strong>
                <?= (int) $course['is_free'] === 1
                    ? 'Gratuit'
                    : number_format((float) $course['price'], 2, ',', ' ') . ' DA' ?>
            </strong>
        </div>

        <div>
            <span>Date de création</span>
            <strong>
                <?= !empty($course['created_at'])
                    ? date('d/m/Y à H:i', strtotime($course['created_at']))
                    : 'Non disponible' ?>
            </strong>
        </div>

    </div>

    <div class="course-description-block">
        <h4>Description courte</h4>

        <p>
            <?= nl2br(e(
                $course['short_description'] ?? 'Aucune description courte.'
            )) ?>
        </p>
    </div>

    <div class="course-description-block">
        <h4>Description complète</h4>

        <p>
            <?= nl2br(e(
                $course['description'] ?? 'Aucune description.'
            )) ?>
        </p>
    </div>

    <?php if (!empty($course['rejection_reason'])): ?>
        <div class="course-rejection-reason">
            <h4>Motif du rejet précédent</h4>

            <p><?= nl2br(e($course['rejection_reason'])) ?></p>
        </div>
    <?php endif; ?>

</section>


<!-- RÉSUMÉ DU PROGRAMME -->

<section class="admin-panel course-program-panel">

    <div class="course-section-heading">
        <div>
            <h3>Programme pédagogique</h3>
            <p>
                Examinez les sections, les leçons et les ressources
                ajoutées par l'enseignant.
            </p>
        </div>
    </div>

    <div class="course-program-stats">

        <div class="course-program-stat">
            <span class="course-program-stat-icon">▤</span>
            <div>
                <strong><?= $totalSections ?></strong>
                <small>Sections</small>
            </div>
        </div>

        <div class="course-program-stat">
            <span class="course-program-stat-icon">▶</span>
            <div>
                <strong><?= $totalLessons ?></strong>
                <small>Leçons</small>
            </div>
        </div>

        <div class="course-program-stat">
            <span class="course-program-stat-icon">▧</span>
            <div>
                <strong><?= $totalResources ?></strong>
                <small>Ressources</small>
            </div>
        </div>

    </div>

    <?php if (empty($sections)): ?>

        <div class="course-empty-program">
            <div class="course-empty-icon">▤</div>
            <h4>Aucune section disponible</h4>
            <p>
                L'enseignant n'a pas encore ajouté de sections
                à ce cours.
            </p>
        </div>

    <?php else: ?>

        <div class="course-curriculum">

            <?php foreach ($sections as $sectionIndex => $section): ?>

                <article class="course-curriculum-section">

                    <div class="curriculum-section-header">

                        <div class="curriculum-section-number">
                            <?= $sectionIndex + 1 ?>
                        </div>

                        <div class="curriculum-section-info">
                            <h4><?= e($section['title']) ?></h4>

                            <p>
                                <?= count($section['lessons']) ?>
                                leçon(s)
                            </p>
                        </div>

                    </div>

                    <?php if (!empty($section['description'])): ?>
                        <div class="curriculum-section-description">
                            <?= nl2br(e($section['description'])) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($section['lessons'])): ?>

                        <div class="curriculum-empty-lessons">
                            Aucune leçon dans cette section.
                        </div>

                    <?php else: ?>

                        <div class="curriculum-lessons">

                            <?php foreach ($section['lessons'] as $lessonIndex => $lesson): ?>

                                <div class="curriculum-lesson">

                                    <div class="curriculum-lesson-main">

                                        <div class="curriculum-lesson-icon">
                                            ▶
                                        </div>

                                        <div class="curriculum-lesson-info">

                                            <h5>
                                                <?= ($lessonIndex + 1) ?>.
                                                <?= e($lesson['title']) ?>
                                            </h5>

                                            <div class="curriculum-lesson-meta">

                                                <span>
                                                    <?= (int) $lesson['duration_minutes'] ?>
                                                    min
                                                </span>

                                                <span class="lesson-status lesson-status-<?= e($lesson['status']) ?>">
                                                    <?= e(
                                                        $lessonStatusLabels[$lesson['status']]
                                                        ?? $lesson['status']
                                                    ) ?>
                                                </span>

                                                <?php if ((int) $lesson['is_preview'] === 1): ?>
                                                    <span class="lesson-preview-badge">
                                                        Aperçu gratuit
                                                    </span>
                                                <?php endif; ?>

                                                <?php if (!empty($lesson['video_url'])): ?>
                                                    <span class="lesson-video-badge">
                                                        Vidéo disponible
                                                    </span>
                                                <?php endif; ?>

                                            </div>

                                        </div>

                                    </div>

                                    <?php if (!empty($lesson['description'])): ?>
                                        <div class="curriculum-lesson-description">
                                            <?= nl2br(e($lesson['description'])) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($lesson['content'])): ?>
                                        <details class="curriculum-content-details">
                                            <summary>Consulter le contenu de la leçon</summary>

                                            <div class="curriculum-content-text">
                                                <?= nl2br(e($lesson['content'])) ?>
                                            </div>
                                        </details>
                                    <?php endif; ?>

                                    <?php if (!empty($lesson['video_url'])): ?>
                                        <div class="curriculum-video-info">
                                            <strong>Adresse de la vidéo :</strong>
                                            <span><?= e($lesson['video_url']) ?></span>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($lesson['resources'])): ?>

                                        <div class="curriculum-resources">

                                            <strong>
                                                Ressources
                                                (<?= count($lesson['resources']) ?>)
                                            </strong>

                                            <?php foreach ($lesson['resources'] as $resource): ?>

                                                <div class="curriculum-resource">

                                                    <span class="resource-file-icon">
                                                        ▤
                                                    </span>

                                                    <div class="resource-file-info">
                                                        <strong>
                                                            <?= e($resource['title']) ?>
                                                        </strong>

                                                        <small>
                                                            <?= e(
                                                                $resource['file_type']
                                                                ?? 'Type non précisé'
                                                            ) ?>

                                                            <?php if (!empty($resource['file_size_bytes'])): ?>
                                                                ·
                                                                <?= number_format(
                                                                    (float) $resource['file_size_bytes'] / 1024,
                                                                    1,
                                                                    ',',
                                                                    ' '
                                                                ) ?>
                                                                Ko
                                                            <?php endif; ?>
                                                        </small>
                                                    </div>

                                                </div>

                                            <?php endforeach; ?>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>


<!-- GESTION DU STATUT -->

<section class="admin-panel course-review-panel">

    <div class="course-section-heading">
        <div>
            <h3>Décision de l'administrateur</h3>
            <p>
                Modifiez le statut du cours après avoir examiné
                ses informations et son programme.
            </p>
        </div>
    </div>

    <form method="POST">

        <input
            type="hidden"
            name="_csrf"
            value="<?= e(auth_csrf_token()) ?>"
        >

        <input
            type="hidden"
            name="action"
            value="update_status"
        >

        <div class="admin-form-group">

            <label for="status">Nouveau statut</label>

            <select id="status" name="status" required>

                <?php foreach ($statusLabels as $value => $label): ?>

                    <option
                        value="<?= e($value) ?>"
                        <?= $course['status'] === $value ? 'selected' : '' ?>
                    >
                        <?= e($label) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="admin-form-group">

            <label for="rejection_reason">
                Motif du rejet
                <span>(obligatoire uniquement si le statut est Rejeté)</span>
            </label>

            <textarea
                id="rejection_reason"
                name="rejection_reason"
                rows="4"
                placeholder="Expliquez à l'enseignant les éléments à corriger..."
            ><?= e(
                $rejectionReason
                ?: ($course['rejection_reason'] ?? '')
            ) ?></textarea>

        </div>

        <div class="course-review-actions">

            <button
                class="admin-btn admin-btn-primary"
                type="submit"
                onclick="return confirm('Confirmer le changement de statut de ce cours ?')"
            >
                Enregistrer le nouveau statut
            </button>

        </div>

    </form>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
