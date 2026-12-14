
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Détails de l’inscription';
$activePage = 'enrollments';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    http_response_code(404);
    exit('Inscription introuvable.');
}

$error = '';

$statusLabels = [
    'active' => 'Active',
    'completed' => 'Terminée',
    'cancelled' => 'Annulée'
];

/*
|--------------------------------------------------------------------------
| Récupérer les informations de l'inscription
|--------------------------------------------------------------------------
*/

function getEnrollmentDetails(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            e.*,

            student.first_name AS student_first_name,
            student.last_name AS student_last_name,
            student.email AS student_email,
            student.phone AS student_phone,
            student.status AS student_status,

            c.title AS course_title,
            c.short_description,
            c.description AS course_description,
            c.level,
            c.language,
            c.price,
            c.is_free,
            c.status AS course_status,

            teacher.first_name AS teacher_first_name,
            teacher.last_name AS teacher_last_name,

            cat.name AS category_name

        FROM enrollments e

        INNER JOIN users student
            ON student.id = e.student_id

        INNER JOIN courses c
            ON c.id = e.course_id

        INNER JOIN users teacher
            ON teacher.id = c.teacher_id

        LEFT JOIN categories cat
            ON cat.id = c.category_id

        WHERE e.id = :id
        LIMIT 1
    ");

    $stmt->execute(['id' => $id]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    return $result ?: null;
}

$enrollment = getEnrollmentDetails($pdo, (int) $id);

if (!$enrollment) {
    http_response_code(404);
    exit('Inscription introuvable.');
}

/*
|--------------------------------------------------------------------------
| Modifier le statut
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $newStatus = $_POST['status'] ?? '';

        if (!array_key_exists($newStatus, $statusLabels)) {

            $error = 'Statut invalide.';

        } else {

            try {

                $update = $pdo->prepare("
                    UPDATE enrollments
                    SET
                        status = :status,
                        completed_at = CASE
                            WHEN :completed_status = 'completed'
                            THEN COALESCE(completed_at, NOW())
                            ELSE NULL
                        END
                    WHERE id = :id
                ");

                $update->execute([
                    ':status' => $newStatus,
                    ':completed_status' => $newStatus,
                    ':id' => $id
                ]);

                header(
                    'Location: ' . url(
                        'admin/enrollments/details.php?id='
                        . $id . '&updated=1'
                    )
                );
                exit;

            } catch (Throwable $e) {

                error_log(
                    'Erreur modification inscription : ' . $e->getMessage()
                );

                $error = 'Impossible de modifier cette inscription.';
            }
        }
    }

    $enrollment = getEnrollmentDetails($pdo, (int) $id);
}

/*
|--------------------------------------------------------------------------
| Progression globale
|--------------------------------------------------------------------------
*/

$progressQuery = $pdo->prepare("
    SELECT
        COUNT(l.id) AS total_lessons,

        COUNT(
            CASE
                WHEN lp.is_completed = 1 THEN 1
            END
        ) AS completed_lessons

    FROM course_sections s

    INNER JOIN lessons l
        ON l.section_id = s.id
        AND l.status = 'published'

    LEFT JOIN lesson_progress lp
        ON lp.lesson_id = l.id
        AND lp.enrollment_id = :enrollment_id

    WHERE s.course_id = :course_id
");

$progressQuery->execute([
    ':enrollment_id' => $id,
    ':course_id' => $enrollment['course_id']
]);

$progress = $progressQuery->fetch(PDO::FETCH_ASSOC);

$totalLessons = (int) ($progress['total_lessons'] ?? 0);
$completedLessons = (int) ($progress['completed_lessons'] ?? 0);

$progressPercentage = $totalLessons > 0
    ? (int) round(($completedLessons / $totalLessons) * 100)
    : 0;

/*
|--------------------------------------------------------------------------
| Récupérer le programme et la progression par leçon
|--------------------------------------------------------------------------
*/

$sectionQuery = $pdo->prepare("
    SELECT *
    FROM course_sections
    WHERE course_id = :course_id
    ORDER BY sort_order ASC, id ASC
");

$sectionQuery->execute([
    ':course_id' => $enrollment['course_id']
]);

$sections = $sectionQuery->fetchAll(PDO::FETCH_ASSOC);

foreach ($sections as &$section) {

    $lessonQuery = $pdo->prepare("
        SELECT
            l.id,
            l.title,
            l.duration_minutes,
            l.status,

            COALESCE(lp.is_completed, 0) AS is_completed,
            lp.completed_at

        FROM lessons l

        LEFT JOIN lesson_progress lp
            ON lp.lesson_id = l.id
            AND lp.enrollment_id = :enrollment_id

        WHERE l.section_id = :section_id
        AND l.status = 'published'

        ORDER BY l.sort_order ASC, l.id ASC
    ");

    $lessonQuery->execute([
        ':enrollment_id' => $id,
        ':section_id' => $section['id']
    ]);

    $section['lessons'] = $lessonQuery->fetchAll(PDO::FETCH_ASSOC);
}

unset($section);

/*
|--------------------------------------------------------------------------
| Certificat éventuel
|--------------------------------------------------------------------------
*/

$certificateQuery = $pdo->prepare("
    SELECT *
    FROM certificates
    WHERE enrollment_id = :enrollment_id
    LIMIT 1
");

$certificateQuery->execute([
    ':enrollment_id' => $id
]);

$certificate = $certificateQuery->fetch(PDO::FETCH_ASSOC);

require dirname(__DIR__) . '/_header.php';
?>

<section class="admin-page-intro enrollment-detail-intro">

    <div>
        <h2>Détails de l'inscription</h2>
        <p>
            Consultez les informations de l'étudiant et sa progression
            dans le cours.
        </p>
    </div>

    <a
        href="<?= e(url('admin/enrollments/index.php')) ?>"
        class="admin-btn admin-btn-light"
    >
        Retour aux inscriptions
    </a>

</section>

<?php if (isset($_GET['updated'])): ?>
    <div class="admin-alert admin-alert-success">
        Le statut de l'inscription a été modifié avec succès.
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="admin-alert admin-alert-error">
        <?= e($error) ?>
    </div>
<?php endif; ?>


<!-- INFORMATIONS DE L'INSCRIPTION -->

<section class="admin-panel enrollment-detail-panel">

    <div class="enrollment-detail-heading">
        <div>
            <span class="enrollment-detail-label">
                Inscription N° <?= (int) $enrollment['id'] ?>
            </span>

            <h3>
                <?= e(
                    $enrollment['student_first_name'] . ' '
                    . $enrollment['student_last_name']
                ) ?>
            </h3>

            <p><?= e($enrollment['student_email']) ?></p>
        </div>

        <span class="enrollment-status status-<?= e($enrollment['status']) ?>">
            <?= e($statusLabels[$enrollment['status']]) ?>
        </span>
    </div>

    <div class="enrollment-information-grid">

        <div>
            <span>Date d'inscription</span>
            <strong>
                <?= e(date(
                    'd/m/Y à H:i',
                    strtotime($enrollment['enrolled_at'])
                )) ?>
            </strong>
        </div>

        <div>
            <span>Date de fin</span>
            <strong>
                <?= !empty($enrollment['completed_at'])
                    ? e(date(
                        'd/m/Y à H:i',
                        strtotime($enrollment['completed_at'])
                    ))
                    : 'Non terminée' ?>
            </strong>
        </div>

        <div>
            <span>Téléphone</span>
            <strong>
                <?= e($enrollment['student_phone'] ?: 'Non renseigné') ?>
            </strong>
        </div>

        <div>
            <span>Statut du compte étudiant</span>
            <strong><?= e(ucfirst($enrollment['student_status'])) ?></strong>
        </div>

    </div>

</section>


<!-- COURS SUIVI -->

<section class="admin-panel enrollment-detail-panel">

    <div class="enrollment-panel-heading">
        <div>
            <h3>Cours suivi</h3>
            <p>Informations sur le cours auquel l'étudiant est inscrit.</p>
        </div>
    </div>

    <div class="enrollment-information-grid">

        <div>
            <span>Nom du cours</span>
            <strong><?= e($enrollment['course_title']) ?></strong>
        </div>

        <div>
            <span>Enseignant</span>
            <strong>
                <?= e(
                    $enrollment['teacher_first_name'] . ' '
                    . $enrollment['teacher_last_name']
                ) ?>
            </strong>
        </div>

        <div>
            <span>Catégorie</span>
            <strong>
                <?= e($enrollment['category_name'] ?? 'Sans catégorie') ?>
            </strong>
        </div>

        <div>
            <span>Niveau</span>
            <strong><?= e($enrollment['level']) ?></strong>
        </div>

        <div>
            <span>Langue</span>
            <strong><?= e($enrollment['language']) ?></strong>
        </div>

        <div>
            <span>Prix</span>
            <strong>
                <?= (int) $enrollment['is_free'] === 1
                    ? 'Gratuit'
                    : number_format(
                        (float) $enrollment['price'],
                        2,
                        ',',
                        ' '
                    ) . ' DA' ?>
            </strong>
        </div>

    </div>

    <?php if (!empty($enrollment['short_description'])): ?>
        <div class="enrollment-course-description">
            <?= nl2br(e($enrollment['short_description'])) ?>
        </div>
    <?php endif; ?>

</section>


<!-- PROGRESSION -->

<section class="admin-panel enrollment-detail-panel">

    <div class="enrollment-panel-heading">
        <div>
            <h3>Progression de l'étudiant</h3>
            <p>Avancement enregistré dans les leçons publiées du cours.</p>
        </div>
    </div>

    <div class="enrollment-progress-summary">

        <div class="enrollment-progress-number">
            <strong><?= $progressPercentage ?>%</strong>
            <span>Progression</span>
        </div>

        <div class="enrollment-progress-details">

            <div class="enrollment-progress-bar">
                <div style="width: <?= $progressPercentage ?>%"></div>
            </div>

            <p>
                <strong><?= $completedLessons ?></strong>
                leçon(s) terminée(s) sur
                <strong><?= $totalLessons ?></strong>
                leçon(s) publiée(s).
            </p>

        </div>

    </div>

    <div class="enrollment-curriculum">

        <?php if (!$sections): ?>

            <p class="enrollment-no-data">
                Aucune section disponible dans ce cours.
            </p>

        <?php else: ?>

            <?php foreach ($sections as $sectionIndex => $section): ?>

                <div class="enrollment-section">

                    <div class="enrollment-section-heading">
                        <span><?= $sectionIndex + 1 ?></span>
                        <strong><?= e($section['title']) ?></strong>
                    </div>

                    <?php if (!$section['lessons']): ?>

                        <p class="enrollment-no-data">
                            Aucune leçon publiée dans cette section.
                        </p>

                    <?php else: ?>

                        <?php foreach ($section['lessons'] as $lesson): ?>

                            <div class="enrollment-lesson-row">

                                <div>
                                    <strong><?= e($lesson['title']) ?></strong>

                                    <small>
                                        <?= (int) $lesson['duration_minutes'] ?>
                                        minute(s)
                                    </small>
                                </div>

                                <?php if ((int) $lesson['is_completed'] === 1): ?>

                                    <span class="lesson-progress-completed">
                                        ✓ Terminée
                                    </span>

                                <?php else: ?>

                                    <span class="lesson-progress-pending">
                                        Non terminée
                                    </span>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</section>


<!-- CERTIFICAT -->

<section class="admin-panel enrollment-detail-panel">

    <div class="enrollment-panel-heading">
        <div>
            <h3>Certificat</h3>
            <p>État du certificat associé à cette inscription.</p>
        </div>
    </div>

    <?php if ($certificate): ?>

        <div class="enrollment-certificate">

            <div class="certificate-icon">★</div>

            <div>
                <strong>Certificat délivré</strong>

                <p>
                    Code :
                    <?= e($certificate['certificate_code']) ?>
                </p>

                <small>
                    Délivré le
                    <?= e(date(
                        'd/m/Y à H:i',
                        strtotime($certificate['issued_at'])
                    )) ?>
                </small>
            </div>

        </div>

    <?php else: ?>

        <div class="enrollment-no-certificate">
            Aucun certificat n'a été délivré pour cette inscription.
        </div>

    <?php endif; ?>

</section>


<!-- MODIFICATION DU STATUT -->

<section class="admin-panel enrollment-detail-panel">

    <div class="enrollment-panel-heading">
        <div>
            <h3>Gestion du statut</h3>
            <p>Modifier le statut administratif de cette inscription.</p>
        </div>
    </div>

    <form method="POST" class="enrollment-status-form">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(auth_csrf_token()) ?>"
        >

        <div class="admin-form-group">
            <label for="status">Statut de l'inscription</label>

            <select name="status" id="status" required>

                <?php foreach ($statusLabels as $value => $label): ?>

                    <option
                        value="<?= e($value) ?>"
                        <?= $enrollment['status'] === $value ? 'selected' : '' ?>
                    >
                        <?= e($label) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </div>

        <button type="submit" class="admin-btn admin-btn-primary">
            Enregistrer le statut
        </button>

    </form>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
