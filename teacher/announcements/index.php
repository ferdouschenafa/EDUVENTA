
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Annonces';
$activePage = 'announcements';

$error = '';
$success = '';

/* =========================================
   1. AJOUTER UNE ANNONCE
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $error = 'Votre session a expiré. Veuillez réessayer.';

    } else {

        $courseId = (int) ($_POST['course_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');

        if ($courseId <= 0 || $title === '' || $content === '') {

            $error = 'Veuillez remplir tous les champs.';

        } elseif (mb_strlen($title) > 200) {

            $error = 'Le titre ne doit pas dépasser 200 caractères.';

        } else {

            // Vérifier que le cours appartient à l'enseignant
            // et qu'il est publié.
            $checkCourse = $pdo->prepare("
                SELECT id
                FROM courses
                WHERE id = ?
                  AND teacher_id = ?
                  AND status = 'published'
                LIMIT 1
            ");

            $checkCourse->execute([$courseId, $teacherId]);

            if (!$checkCourse->fetch()) {

                $error = 'Le cours sélectionné est invalide.';

            } else {

                $insert = $pdo->prepare("
                    INSERT INTO course_announcements
                        (course_id, author_id, title, content)
                    VALUES
                        (?, ?, ?, ?)
                ");

                $insert->execute([
                    $courseId,
                    $teacherId,
                    $title,
                    $content
                ]);

                header('Location: ' . url('teacher/announcements/index.php?created=1'));
                exit;
            }
        }
    }
}

/* =========================================
   2. RÉCUPÉRER LES COURS PUBLIÉS
========================================= */

$stmt = $pdo->prepare("
    SELECT id, title
    FROM courses
    WHERE teacher_id = ?
      AND status = 'published'
    ORDER BY title ASC
");

$stmt->execute([$teacherId]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   3. FILTRER LES ANNONCES
========================================= */

$courseFilter = (int) ($_GET['course_id'] ?? 0);

$sql = "
    SELECT
        a.id,
        a.course_id,
        a.title,
        a.content,
        a.created_at,
        c.title AS course_title,
        (
            SELECT COUNT(*)
            FROM enrollments en
            WHERE en.course_id = c.id
              AND en.status = 'active'
        ) AS students_count
    FROM course_announcements a
    INNER JOIN courses c ON c.id = a.course_id
    WHERE a.author_id = ?
      AND c.teacher_id = ?
";

$params = [$teacherId, $teacherId];

if ($courseFilter > 0) {
    $sql .= " AND a.course_id = ?";
    $params[] = $courseFilter;
}

$sql .= " ORDER BY a.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   4. STATISTIQUES
========================================= */

$totalAnnouncements = count($announcements);

$totalStudents = 0;

foreach ($announcements as $announcement) {
    $totalStudents += (int) $announcement['students_count'];
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-announcements-page">

    <!-- INTRODUCTION -->
    <div class="teacher-page-intro">
        <div>
            <h2>Mes annonces</h2>
            <p>
                Communiquez avec les étudiants inscrits à vos cours.
            </p>
        </div>
    </div>

    <!-- MESSAGES -->
    <?php if ($error): ?>
        <div class="teacher-alert teacher-alert-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['created'])): ?>
        <div class="teacher-alert teacher-alert-success">
            Votre annonce a été publiée avec succès.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="teacher-alert teacher-alert-success">
            L'annonce a été supprimée.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <div class="teacher-alert teacher-alert-error">
            Impossible de supprimer cette annonce.
        </div>
    <?php endif; ?>

    <!-- STATISTIQUES -->
    <div class="teacher-announcement-stats">

        <div class="teacher-announcement-stat">
            <div class="teacher-announcement-stat-icon">
                <i class="fa-solid fa-bullhorn"></i>
            </div>
            <div>
                <span>Annonces affichées</span>
                <strong><?= $totalAnnouncements ?></strong>
            </div>
        </div>

        <div class="teacher-announcement-stat">
            <div class="teacher-announcement-stat-icon">
                <i class="fa-solid fa-book-open"></i>
            </div>
            <div>
                <span>Cours publiés</span>
                <strong><?= count($courses) ?></strong>
            </div>
        </div>

        <div class="teacher-announcement-stat">
            <div class="teacher-announcement-stat-icon">
                <i class="fa-solid fa-users"></i>
            </div>
            <div>
                <span>Étudiants concernés</span>
                <strong><?= $totalStudents ?></strong>
            </div>
        </div>

    </div>

    <!-- FORMULAIRE -->
    <section class="teacher-announcement-panel">

        <div class="teacher-announcement-panel-heading">
            <div>
                <h2>Créer une annonce</h2>
                <p>
                    Publiez une information importante pour vos étudiants.
                </p>
            </div>

            <span class="teacher-announcement-heading-icon">
                <i class="fa-solid fa-pen-to-square"></i>
            </span>
        </div>

        <?php if (empty($courses)): ?>

            <div class="teacher-announcement-empty">
                <i class="fa-solid fa-circle-info"></i>

                <div>
                    <strong>Aucun cours publié</strong>
                    <p>
                        Vous devez avoir au moins un cours publié
                        pour pouvoir créer une annonce.
                    </p>
                </div>
            </div>

        <?php else: ?>

            <form method="POST" class="teacher-announcement-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(auth_csrf_token()) ?>"
                >

                <div class="teacher-form-group">
                    <label for="course_id">Cours concerné</label>

                    <select name="course_id" id="course_id" required>
                        <option value="">Choisir un cours</option>

                        <?php foreach ($courses as $course): ?>
                            <option
                                value="<?= (int) $course['id'] ?>"
                                <?= (int) ($_POST['course_id'] ?? 0) === (int) $course['id'] ? 'selected' : '' ?>
                            >
                                <?= e($course['title']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="teacher-form-group">
                    <label for="title">Titre de l'annonce</label>

                    <input
                        type="text"
                        id="title"
                        name="title"
                        maxlength="200"
                        placeholder="Exemple : Changement de date du prochain cours"
                        value="<?= e($_POST['title'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="teacher-form-group">
                    <label for="content">Contenu de l'annonce</label>

                    <textarea
                        id="content"
                        name="content"
                        rows="5"
                        placeholder="Écrivez votre message aux étudiants..."
                        required
                    ><?= e($_POST['content'] ?? '') ?></textarea>
                </div>

                <div class="teacher-announcement-form-footer">
                    <p>
                        <i class="fa-solid fa-circle-info"></i>
                        L'annonce sera associée au cours sélectionné.
                    </p>

                    <button
                        type="submit"
                        class="teacher-btn teacher-btn-primary"
                    >
                        <i class="fa-solid fa-paper-plane"></i>
                        Publier l'annonce
                    </button>
                </div>

            </form>

        <?php endif; ?>

    </section>

    <!-- LISTE DES ANNONCES -->
    <section class="teacher-announcement-panel">

        <div class="teacher-announcement-panel-heading">
            <div>
                <h2>Historique des annonces</h2>
                <p>
                    Retrouvez les annonces que vous avez publiées.
                </p>
            </div>
        </div>

        <!-- FILTRE -->
        <form method="GET" class="teacher-announcement-filter">

            <div class="teacher-form-group">
                <label for="filter_course">Filtrer par cours</label>

                <select name="course_id" id="filter_course">
                    <option value="">Tous mes cours</option>

                    <?php foreach ($courses as $course): ?>
                        <option
                            value="<?= (int) $course['id'] ?>"
                            <?= $courseFilter === (int) $course['id'] ? 'selected' : '' ?>
                        >
                            <?= e($course['title']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <button type="submit" class="teacher-btn teacher-btn-secondary">
                <i class="fa-solid fa-filter"></i>
                Filtrer
            </button>

            <?php if ($courseFilter > 0): ?>
                <a
                    href="<?= e(url('teacher/announcements/index.php')) ?>"
                    class="teacher-announcement-reset"
                >
                    Réinitialiser
                </a>
            <?php endif; ?>

        </form>

        <!-- CARTES -->
        <?php if (empty($announcements)): ?>

            <div class="teacher-announcement-empty-list">
                <div class="teacher-announcement-empty-icon">
                    <i class="fa-regular fa-bell"></i>
                </div>

                <h3>Aucune annonce pour le moment</h3>

                <p>
                    Les annonces que vous publierez apparaîtront ici.
                </p>
            </div>

        <?php else: ?>

            <div class="teacher-announcement-list">

                <?php foreach ($announcements as $announcement): ?>

                    <article class="teacher-announcement-card">

                        <div class="teacher-announcement-card-top">

                            <div class="teacher-announcement-card-icon">
                                <i class="fa-solid fa-bullhorn"></i>
                            </div>

                            <div class="teacher-announcement-card-title">
                                <span class="teacher-announcement-course">
                                    <?= e($announcement['course_title']) ?>
                                </span>

                                <h3><?= e($announcement['title']) ?></h3>

                                <span class="teacher-announcement-date">
                                    <i class="fa-regular fa-calendar"></i>
                                    <?= e(date('d/m/Y à H:i', strtotime($announcement['created_at']))) ?>
                                </span>
                            </div>

                            <form
                                method="POST"
                                action="<?= e(url('teacher/announcements/delete.php')) ?>"
                                onsubmit="return confirm('Voulez-vous vraiment supprimer cette annonce ?');"
                            >
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e(auth_csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="announcement_id"
                                    value="<?= (int) $announcement['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="teacher-announcement-delete"
                                    title="Supprimer l'annonce"
                                    aria-label="Supprimer l'annonce"
                                >
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>

                        </div>

                        <div class="teacher-announcement-card-content">
                            <?= nl2br(e($announcement['content'])) ?>
                        </div>

                        <div class="teacher-announcement-card-footer">
                            <span>
                                <i class="fa-solid fa-users"></i>
                                <?= (int) $announcement['students_count'] ?>
                                étudiant(s) inscrit(s)
                            </span>
                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
