
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Annonces';
$activePage = 'announcements';

$courseId = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);

/*
|--------------------------------------------------------------------------
| Formations suivies par l'étudiant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT DISTINCT c.id, c.title
    FROM enrollments e
    INNER JOIN courses c ON c.id = e.course_id
    WHERE e.student_id = ?
      AND e.status IN ('active', 'completed')
    ORDER BY c.title ASC
");

$stmt->execute([$studentId]);

$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Récupérer les annonces des formations suivies
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT DISTINCT
        ca.id,
        ca.title,
        ca.content,
        ca.created_at,
        c.id AS course_id,
        c.title AS course_title,
        u.first_name,
        u.last_name
    FROM course_announcements ca

    INNER JOIN courses c
        ON c.id = ca.course_id

    INNER JOIN users u
        ON u.id = ca.author_id

    INNER JOIN enrollments e
        ON e.course_id = c.id
       AND e.student_id = ?
       AND e.status IN ('active', 'completed')
";

$params = [$studentId];

if ($courseId) {
    $sql .= " AND c.id = ?";
    $params[] = $courseId;
}

$sql .= " ORDER BY ca.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Marquer les annonces affichées comme consultées
|--------------------------------------------------------------------------
|
| INSERT IGNORE évite d'enregistrer plusieurs fois
| la consultation d'une même annonce par un étudiant.
|
*/

if (!empty($announcements)) {

    $readStmt = $pdo->prepare("
        INSERT IGNORE INTO student_announcement_reads
            (student_id, announcement_id, read_at)
        VALUES (?, ?, NOW())
    ");

    foreach ($announcements as $announcement) {

        $readStmt->execute([
            $studentId,
            (int) $announcement['id']
        ]);
    }
}

/*
|--------------------------------------------------------------------------
| Afficher la page
|--------------------------------------------------------------------------
*/

require __DIR__ . '/../_header.php';

?>

<div class="student-announcements-page">

    <!-- INTRODUCTION -->
    <div class="student-announcements-intro">

        <div class="student-announcements-intro-icon">
            <i class="fa-solid fa-bullhorn"></i>
        </div>

        <div>
            <h2>Actualités et annonces</h2>

            <p>
                Retrouvez ici les informations importantes communiquées
                par vos enseignants concernant vos formations.
            </p>
        </div>

    </div>


    <!-- STATISTIQUES -->
    <div class="student-announcements-summary">

        <div class="student-announcements-summary-icon">
            <i class="fa-solid fa-bell"></i>
        </div>

        <div>

            <strong><?= count($announcements) ?></strong>

            <span>
                <?= count($announcements) > 1
                    ? 'Annonces disponibles'
                    : 'Annonce disponible' ?>
            </span>

        </div>

    </div>


    <!-- FILTRE -->
    <form method="GET" class="student-announcements-filter">

        <div class="student-announcements-filter-field">

            <i class="fa-solid fa-book-open"></i>

            <select name="course">

                <option value="">Toutes mes formations</option>

                <?php foreach ($myCourses as $course): ?>

                    <option
                        value="<?= (int) $course['id'] ?>"
                        <?= $courseId == $course['id'] ? 'selected' : '' ?>
                    >
                        <?= e($course['title']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>


        <button type="submit" class="teacher-btn teacher-btn-primary">

            <i class="fa-solid fa-filter"></i>

            Filtrer

        </button>


        <?php if ($courseId): ?>

            <a
                href="<?= e(url('student/announcements/index.php')) ?>"
                class="teacher-btn teacher-btn-secondary"
            >

                <i class="fa-solid fa-rotate-left"></i>

                Réinitialiser

            </a>

        <?php endif; ?>

    </form>


    <!-- TITRE DE LA LISTE -->
    <div class="student-announcements-section-heading">

        <div>

            <h2>Les annonces de mes enseignants</h2>

            <p>
                Les publications les plus récentes apparaissent en premier.
            </p>

        </div>

    </div>


    <!-- LISTE DES ANNONCES -->
    <?php if (empty($announcements)): ?>

        <div class="student-announcements-empty">

            <div class="student-announcements-empty-icon">
                <i class="fa-regular fa-bell-slash"></i>
            </div>

            <h3>Aucune annonce pour le moment</h3>

            <p>
                Lorsqu'un enseignant publiera une annonce dans l'une de
                vos formations, elle apparaîtra ici.
            </p>

        </div>

    <?php else: ?>

        <div class="student-announcements-list">

            <?php foreach ($announcements as $announcement): ?>

                <?php

                $teacherName = trim(
                    ($announcement['first_name'] ?? '') . ' ' .
                    ($announcement['last_name'] ?? '')
                );

                if ($teacherName === '') {
                    $teacherName = 'Enseignant';
                }

                $announcementTimestamp = strtotime(
                    $announcement['created_at']
                );

                if (!$announcementTimestamp) {
                    $announcementTimestamp = time();
                }

                ?>

                <article class="student-announcement-card">

                    <!-- BANDEAU FORMATION -->
                    <div class="student-announcement-card-header">

                        <div class="student-announcement-course-label">

                            <i class="fa-solid fa-book-open"></i>

                            <span>
                                <?= e($announcement['course_title']) ?>
                            </span>

                        </div>


                        <div class="student-announcement-date">

                            <i class="fa-regular fa-clock"></i>

                            <time datetime="<?= e(date('c', $announcementTimestamp)) ?>">

                                <?= e(date('d/m/Y', $announcementTimestamp)) ?>

                                à

                                <?= e(date('H:i', $announcementTimestamp)) ?>

                            </time>

                        </div>

                    </div>


                    <!-- CONTENU -->
                    <div class="student-announcement-card-body">

                        <div class="student-announcement-title-row">

                            <div class="student-announcement-title-icon">
                                <i class="fa-solid fa-bullhorn"></i>
                            </div>

                            <div>

                                <span class="student-announcement-label">
                                    ANNONCE DE L'ENSEIGNANT
                                </span>

                                <h3>
                                    <?= e($announcement['title']) ?>
                                </h3>

                            </div>

                        </div>


                        <!-- MESSAGE -->
                        <div class="student-announcement-message">

                            <div class="student-announcement-message-label">

                                <i class="fa-solid fa-circle-info"></i>

                                Message important

                            </div>

                            <p>
                                <?= nl2br(e($announcement['content'])) ?>
                            </p>

                        </div>


                        <!-- ENSEIGNANT -->
                        <div class="student-announcement-author">

                            <div class="student-announcement-author-avatar">

                                <i class="fa-solid fa-user-tie"></i>

                            </div>

                            <div>

                                <span>Publié par</span>

                                <strong>
                                    <?= e($teacherName) ?>
                                </strong>

                            </div>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../_footer.php'; ?>
