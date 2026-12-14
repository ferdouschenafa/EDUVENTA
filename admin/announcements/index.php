
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Gestion des annonces';
$activePage = 'announcements';

$admin = current_user();
$error = '';

/*
|--------------------------------------------------------------------------
| Publication et suppression
|--------------------------------------------------------------------------
| Une annonce est toujours associée à un cours.
| Les traitements POST sont exécutés avant l'affichage du header.
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $action = $_POST['action'] ?? '';

        /*
        | Publication
        */

        if ($action === 'create') {

            $courseId = (int) ($_POST['course_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');

            if ($courseId <= 0 || $title === '' || $content === '') {

                $error = 'Veuillez remplir tous les champs obligatoires.';

            } elseif (mb_strlen($title) > 200) {

                $error = 'Le titre ne doit pas dépasser 200 caractères.';

            } else {

                $check = $pdo->prepare("
                    SELECT id
                    FROM courses
                    WHERE id = :id
                    LIMIT 1
                ");

                $check->execute(['id' => $courseId]);

                if (!$check->fetchColumn()) {

                    $error = 'Le cours sélectionné n’existe pas.';

                } else {

                    try {

                        $insert = $pdo->prepare("
                            INSERT INTO course_announcements
                                (course_id, author_id, title, content)
                            VALUES
                                (:course_id, :author_id, :title, :content)
                        ");

                        $insert->execute([
                            'course_id' => $courseId,
                            'author_id' => (int) $admin['id'],
                            'title' => $title,
                            'content' => $content
                        ]);

                        header(
                            'Location: ' .
                            url('admin/announcements/index.php?created=1')
                        );
                        exit;

                    } catch (Throwable $e) {

                        error_log(
                            'Erreur publication annonce : ' . $e->getMessage()
                        );

                        $error = 'Impossible de publier cette annonce.';
                    }
                }
            }
        }

        /*
        | Suppression
        */

        elseif ($action === 'delete') {

            $announcementId = (int) ($_POST['announcement_id'] ?? 0);

            if ($announcementId <= 0) {

                $error = 'Annonce invalide.';

            } else {

                try {

                    $delete = $pdo->prepare("
                        DELETE FROM course_announcements
                        WHERE id = :id
                    ");

                    $delete->execute(['id' => $announcementId]);

                    if ($delete->rowCount() > 0) {

                        header(
                            'Location: ' .
                            url('admin/announcements/index.php?deleted=1')
                        );
                        exit;

                    } else {

                        $error = 'Cette annonce n’existe plus.';
                    }

                } catch (Throwable $e) {

                    error_log(
                        'Erreur suppression annonce : ' . $e->getMessage()
                    );

                    $error = 'Impossible de supprimer cette annonce.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Filtres et recherche
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');
$courseFilter = (int) ($_GET['course_id'] ?? 0);

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        a.title LIKE :search_title
        OR a.content LIKE :search_content
        OR c.title LIKE :search_course
        OR u.first_name LIKE :search_first
        OR u.last_name LIKE :search_last
    )";

    $term = '%' . $search . '%';

    $params['search_title'] = $term;
    $params['search_content'] = $term;
    $params['search_course'] = $term;
    $params['search_first'] = $term;
    $params['search_last'] = $term;
}

if ($courseFilter > 0) {
    $where[] = 'a.course_id = :course_id';
    $params['course_id'] = $courseFilter;
}

$whereSql = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

/*
|--------------------------------------------------------------------------
| Cours disponibles
|--------------------------------------------------------------------------
*/

$courses = $pdo->query("
    SELECT id, title
    FROM courses
    ORDER BY title ASC
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Liste des annonces
|--------------------------------------------------------------------------
*/

$listQuery = "
    SELECT
        a.id,
        a.course_id,
        a.title,
        a.content,
        a.created_at,

        c.title AS course_title,

        u.first_name,
        u.last_name

    FROM course_announcements a

    INNER JOIN courses c
        ON c.id = a.course_id

    INNER JOIN users u
        ON u.id = a.author_id

    $whereSql

    ORDER BY a.created_at DESC, a.id DESC
";

$listStmt = $pdo->prepare($listQuery);
$listStmt->execute($params);

$announcements = $listStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques générales
|--------------------------------------------------------------------------
*/

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COUNT(DISTINCT course_id) AS courses_count,
        COUNT(DISTINCT author_id) AS authors_count
    FROM course_announcements
")->fetch(PDO::FETCH_ASSOC);

$recentCount = (int) $pdo->query("
    SELECT COUNT(*)
    FROM course_announcements
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
")->fetchColumn();

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page announcement-page">

    <!-- INTRODUCTION -->

    <section class="announcement-page-intro">

        <div>
            <span class="announcement-eyebrow">
                COMMUNICATION
            </span>

            <h2>Gestion des annonces</h2>

            <p>
                Publiez des informations importantes destinées
                aux participants de vos cours.
            </p>
        </div>

        <div class="announcement-intro-icon">
            <span>✦</span>
        </div>

    </section>

    <!-- MESSAGES -->

    <?php if ($error): ?>

        <div class="admin-alert admin-alert-error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <?php if (isset($_GET['created'])): ?>

        <div class="admin-alert admin-alert-success">
            L'annonce a été publiée avec succès.
        </div>

    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>

        <div class="admin-alert admin-alert-success">
            L'annonce a été supprimée avec succès.
        </div>

    <?php endif; ?>


    <!-- STATISTIQUES -->

    <section class="announcement-stats">

        <div class="announcement-stat-card">
            <div class="announcement-stat-icon purple">▤</div>

            <div>
                <span>Total des annonces</span>
                <strong><?= (int) $stats['total'] ?></strong>
            </div>
        </div>

        <div class="announcement-stat-card">
            <div class="announcement-stat-icon blue">▣</div>

            <div>
                <span>Cours concernés</span>
                <strong><?= (int) $stats['courses_count'] ?></strong>
            </div>
        </div>

        <div class="announcement-stat-card">
            <div class="announcement-stat-icon green">◷</div>

            <div>
                <span>Publiées cette semaine</span>
                <strong><?= $recentCount ?></strong>
            </div>
        </div>

        <div class="announcement-stat-card">
            <div class="announcement-stat-icon orange">♙</div>

            <div>
                <span>Auteurs</span>
                <strong><?= (int) $stats['authors_count'] ?></strong>
            </div>
        </div>

    </section>


    <!-- FORMULAIRE DE PUBLICATION -->

    <section class="admin-panel announcement-create-panel">

        <div class="announcement-section-heading">

            <div class="announcement-heading-icon">＋</div>

            <div>
                <h3>Créer une annonce</h3>
                <p>
                    Rédigez une nouvelle annonce pour les participants
                    d'un cours.
                </p>
            </div>

        </div>

        <?php if (!$courses): ?>

            <div class="announcement-empty">
                <strong>Aucun cours disponible</strong>
                <p>
                    Vous devez disposer d'au moins un cours
                    pour publier une annonce.
                </p>
            </div>

        <?php else: ?>

            <form method="POST" class="announcement-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(auth_csrf_token()) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="create"
                >

                <div class="announcement-form-grid">

                    <div class="admin-form-group">
                        <label for="course_id">
                            Cours concerné <span>*</span>
                        </label>

                        <select
                            name="course_id"
                            id="course_id"
                            required
                        >
                            <option value="">Sélectionner un cours</option>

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

                    <div class="admin-form-group">
                        <label for="announcement_title">
                            Titre de l'annonce <span>*</span>
                        </label>

                        <input
                            type="text"
                            name="title"
                            id="announcement_title"
                            maxlength="200"
                            placeholder="Ex : Information importante"
                            value="<?= e($_POST['title'] ?? '') ?>"
                            required
                        >
                    </div>

                </div>

                <div class="admin-form-group">
                    <label for="announcement_content">
                        Contenu de l'annonce <span>*</span>
                    </label>

                    <textarea
                        name="content"
                        id="announcement_content"
                        rows="5"
                        placeholder="Rédigez votre annonce ici..."
                        required
                    ><?= e($_POST['content'] ?? '') ?></textarea>

                    <small>
                        Veillez à rédiger un message clair et compréhensible
                        pour les étudiants.
                    </small>
                </div>

                <div class="announcement-form-footer">

                    <span>
                        <span class="announcement-required">*</span>
                        Champs obligatoires
                    </span>

                    <button
                        type="submit"
                        class="admin-btn admin-btn-primary"
                    >
                        Publier l'annonce
                        <span>→</span>
                    </button>

                </div>

            </form>

        <?php endif; ?>

    </section>


    <!-- LISTE DES ANNONCES -->

    <section class="admin-panel announcement-list-panel">

        <div class="announcement-list-heading">

            <div>
                <h3>Annonces publiées</h3>
                <p>
                    <?= count($announcements) ?>
                    résultat(s) correspondant à votre recherche.
                </p>
            </div>

            <span class="announcement-total-badge">
                <?= (int) $stats['total'] ?> au total
            </span>

        </div>


        <!-- RECHERCHE -->

        <form method="GET" class="announcement-filter-form">

            <div class="announcement-search">
                <span>⌕</span>

                <input
                    type="search"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Rechercher une annonce, un cours ou un auteur..."
                >
            </div>

            <select name="course_id">

                <option value="">Tous les cours</option>

                <?php foreach ($courses as $course): ?>

                    <option
                        value="<?= (int) $course['id'] ?>"
                        <?= $courseFilter === (int) $course['id'] ? 'selected' : '' ?>
                    >
                        <?= e($course['title']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button
                type="submit"
                class="admin-btn admin-btn-primary"
            >
                Filtrer
            </button>

            <?php if ($search !== '' || $courseFilter > 0): ?>

                <a
                    href="<?= e(url('admin/announcements/index.php')) ?>"
                    class="announcement-reset-link"
                >
                    Réinitialiser
                </a>

            <?php endif; ?>

        </form>


        <!-- CARTES DES ANNONCES -->

        <?php if (!$announcements): ?>

            <div class="announcement-empty">
                <div class="announcement-empty-icon">▤</div>

                <strong>Aucune annonce trouvée</strong>

                <p>
                    Aucune annonce ne correspond à votre recherche.
                </p>
            </div>

        <?php else: ?>

            <div class="announcement-list">

                <?php foreach ($announcements as $announcement): ?>

                    <article class="announcement-card">

                        <div class="announcement-card-main">

                            <div class="announcement-card-top">

                                <span class="announcement-course-label">
                                    <?= e($announcement['course_title']) ?>
                                </span>

                                <span class="announcement-date">
                                    <?= e(date(
                                        'd/m/Y à H:i',
                                        strtotime($announcement['created_at'])
                                    )) ?>
                                </span>

                            </div>

                            <h4><?= e($announcement['title']) ?></h4>

                            <p class="announcement-card-content">
                                <?= nl2br(e($announcement['content'])) ?>
                            </p>

                            <div class="announcement-author">
                                <span class="announcement-author-avatar">
                                    <?= e(strtoupper(
                                        substr($announcement['first_name'], 0, 1)
                                    )) ?>
                                </span>

                                <span>
                                    Publiée par
                                    <strong>
                                        <?= e(
                                            $announcement['first_name'] . ' '
                                            . $announcement['last_name']
                                        ) ?>
                                    </strong>
                                </span>
                            </div>

                        </div>

                        <div class="announcement-card-actions">

                            <form
                                method="POST"
                                onsubmit="return confirm('Voulez-vous vraiment supprimer cette annonce ?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e(auth_csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="delete"
                                >

                                <input
                                    type="hidden"
                                    name="announcement_id"
                                    value="<?= (int) $announcement['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="announcement-delete-btn"
                                >
                                    <span>×</span>
                                    Supprimer
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
