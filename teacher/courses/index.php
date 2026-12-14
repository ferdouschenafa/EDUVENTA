
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Mes cours';
$activePage = 'courses';

// Filtres de la liste des cours
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$categoryFilter = trim($_GET['category'] ?? '');
$levelFilter = trim($_GET['level'] ?? '');
$showAll = isset($_GET['all']) && $_GET['all'] === '1';

// Récupérer les cours de l'enseignant avec les évaluations
$stmt = $pdo->prepare("
    SELECT
        c.*,
        cat.name AS category_name,

        (
            SELECT COUNT(*)
            FROM course_sections s
            WHERE s.course_id = c.id
        ) AS sections_count,

        COALESCE(review_stats.total_reviews, 0) AS total_reviews,
        COALESCE(review_stats.average_rating, 0) AS average_rating

    FROM courses c

    LEFT JOIN categories cat
        ON cat.id = c.category_id

    LEFT JOIN (
        SELECT
            course_id,
            COUNT(*) AS total_reviews,
            AVG(rating) AS average_rating
        FROM reviews
        WHERE status = 'visible'
        GROUP BY course_id
    ) review_stats
        ON review_stats.course_id = c.id

    WHERE c.teacher_id = ?

    ORDER BY c.created_at DESC
");

$stmt->execute([$teacherId]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Traduction des statuts
$statusLabels = [
    'draft' => 'Brouillon',
    'pending' => 'En attente',
    'published' => 'Publié',
    'rejected' => 'Refusé',
    'archived' => 'Archivé'
];

// Niveaux disponibles pour les cours
$levels = [
    'beginner' => 'Débutant',
    'intermediate' => 'Intermédiaire',
    'advanced' => 'Avancé',
    'all_levels' => 'Tous niveaux'
];

// Calcul des statistiques
$statistics = [
    'total' => count($courses),
    'draft' => 0,
    'pending' => 0,
    'published' => 0,
    'rejected' => 0,
    'archived' => 0
];

foreach ($courses as $course) {
    $status = $course['status'];

    if (isset($statistics[$status])) {
        $statistics[$status]++;
    }
}

// Préparer les catégories disponibles dans les cours du professeur
$categories = [];

foreach ($courses as $course) {
    $categoryName = trim((string) ($course['category_name'] ?? ''));

    if ($categoryName !== '' && !in_array($categoryName, $categories, true)) {
        $categories[] = $categoryName;
    }
}

sort($categories, SORT_NATURAL | SORT_FLAG_CASE);

// Appliquer les filtres sans modifier les statistiques générales
$filteredCourses = array_values(array_filter($courses, function ($course) use ($search, $statusFilter, $categoryFilter, $levelFilter) {

    if ($search !== '') {
        $searchableText = (string) ($course['title'] ?? '') . ' '
            . (string) ($course['short_description'] ?? '') . ' '
            . (string) ($course['category_name'] ?? '');

        if (stripos($searchableText, $search) === false) {
            return false;
        }
    }

    if ($statusFilter !== '' && ($course['status'] ?? '') !== $statusFilter) {
        return false;
    }

    if ($categoryFilter !== '' && (string) ($course['category_name'] ?? '') !== $categoryFilter) {
        return false;
    }

    if ($levelFilter !== '' && (string) ($course['level'] ?? '') !== $levelFilter) {
        return false;
    }

    return true;
}));

$filteredCount = count($filteredCourses);
$initialDisplayLimit = 6;

$displayedCourses = $showAll
    ? $filteredCourses
    : array_slice($filteredCourses, 0, $initialDisplayLimit);

$hasActiveFilters = $search !== ''
    || $statusFilter !== ''
    || $categoryFilter !== ''
    || $levelFilter !== '';

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <h2>Mes cours</h2>
        <p>Gérez vos formations et leur contenu pédagogique.</p>
    </div>

    <a href="<?= e(url('teacher/courses/add.php')) ?>"
       class="teacher-btn teacher-btn-primary">
        + Créer un cours
    </a>
</div>

<!-- Statistiques -->
<div class="teacher-courses-summary">

    <div class="teacher-summary-card">
        <span>Total des cours</span>
        <strong><?= $statistics['total'] ?></strong>
    </div>

    <div class="teacher-summary-card">
        <span>Brouillons</span>
        <strong><?= $statistics['draft'] ?></strong>
    </div>

    <div class="teacher-summary-card">
        <span>En attente</span>
        <strong><?= $statistics['pending'] ?></strong>
    </div>

    <div class="teacher-summary-card">
        <span>Cours publiés</span>
        <strong><?= $statistics['published'] ?></strong>
    </div>

    <div class="teacher-summary-card">
        <span>Cours refusés</span>
        <strong><?= $statistics['rejected'] ?></strong>
    </div>

</div>

<!-- Messages -->
<?php if (isset($_GET['deleted'])): ?>
    <div class="teacher-alert teacher-alert-success">
        Le cours a été supprimé.
    </div>
<?php endif; ?>

<?php if (isset($_GET['restored'])): ?>
    <div class="teacher-alert teacher-alert-success">
        Le cours a été restauré.
    </div>
<?php endif; ?>

<?php if (isset($_GET['created'])): ?>
    <div class="teacher-alert teacher-alert-success">
        Votre cours a été créé avec succès. Vous pouvez maintenant le compléter et le soumettre à validation.
    </div>
<?php endif; ?>

<?php if (isset($_GET['submitted'])): ?>
    <div class="teacher-alert teacher-alert-success">
        Votre cours a été envoyé à l'administrateur pour validation.
    </div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
    <div class="teacher-alert teacher-alert-error">
        Une erreur est survenue. Veuillez réessayer.
    </div>
<?php endif; ?>

<?php if (empty($courses)): ?>

    <div class="teacher-empty-state">

        <div class="teacher-empty-icon">
            <i class="fa-solid fa-book-open"></i>
        </div>

        <h3>Vous n'avez pas encore de cours</h3>

        <p>
            Commencez par créer votre première formation.
            Elle apparaîtra ici.
        </p>

        <a href="<?= e(url('teacher/courses/add.php')) ?>"
           class="teacher-btn teacher-btn-primary">
            Créer mon premier cours
        </a>

    </div>

<?php else: ?>

    <!-- Recherche et filtres des cours -->
    <section class="teacher-course-filter-panel">

        <form method="GET" class="teacher-course-filters">

            <div class="teacher-form-group">
                <label for="course-search">Rechercher un cours</label>

                <input
                    type="search"
                    id="course-search"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Titre, description ou catégorie..."
                >
            </div>

            <div class="teacher-form-group">
                <label for="course-status">Statut</label>

                <select id="course-status" name="status">
                    <option value="">Tous les statuts</option>

                    <?php foreach ($statusLabels as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $statusFilter === $value ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="teacher-form-group">
                <label for="course-category">Catégorie</label>

                <select id="course-category" name="category">
                    <option value="">Toutes les catégories</option>

                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category) ?>" <?= $categoryFilter === $category ? 'selected' : '' ?>>
                            <?= e($category) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="teacher-form-group">
                <label for="course-level">Niveau</label>

                <select id="course-level" name="level">
                    <option value="">Tous les niveaux</option>

                    <?php foreach ($levels as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $levelFilter === $value ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="teacher-course-filter-buttons">

                <button type="submit" class="teacher-btn teacher-btn-primary">
                    <i class="fa-solid fa-magnifying-glass"></i> Filtrer
                </button>

                <?php if ($hasActiveFilters): ?>
                    <a href="<?= e(url('teacher/courses/index.php')) ?>"
                       class="teacher-btn teacher-btn-secondary">
                        Réinitialiser
                    </a>
                <?php endif; ?>

            </div>

        </form>

        <div class="teacher-course-results-info">

            <span>
                <strong><?= $filteredCount ?></strong>
                cours trouvé(s)

                <?php if ($hasActiveFilters): ?>
                    <span class="teacher-course-filtered-label">(résultats filtrés)</span>
                <?php endif; ?>
            </span>

            <span>
                Affichage de <?= count($displayedCourses) ?> sur <?= $filteredCount ?>
            </span>

        </div>

    </section>

    <?php if (empty($filteredCourses)): ?>

        <div class="teacher-empty-state">

            <div class="teacher-empty-icon">
                <i class="fa-solid fa-magnifying-glass"></i>
            </div>

            <h3>Aucun cours trouvé</h3>

            <p>Essayez de modifier votre recherche ou vos filtres.</p>

            <a href="<?= e(url('teacher/courses/index.php')) ?>"
               class="teacher-btn teacher-btn-secondary">
                Réinitialiser les filtres
            </a>

        </div>

    <?php else: ?>

        <div class="teacher-courses-grid">

            <?php foreach ($displayedCourses as $course): ?>

                <?php
                $status = $course['status'];
                $statusClass = 'status-' . $status;
                $averageRating = (float) $course['average_rating'];
                $totalReviews = (int) $course['total_reviews'];
                ?>

                <article class="teacher-course-card">

                    <!-- Image et statut -->
                    <div class="teacher-course-cover">

                        <?php if (!empty($course['cover_image'])): ?>

                            <img
                                src="<?= e(url($course['cover_image'])) ?>"
                                alt="<?= e($course['title']) ?>"
                            >

                        <?php else: ?>

                            <div class="teacher-course-no-cover">
                                <i class="fa-solid fa-book-open"></i>
                                <span>Pas d'image de couverture</span>
                            </div>

                        <?php endif; ?>

                        <span class="teacher-course-status <?= e($statusClass) ?>">
                            <?= e($statusLabels[$status] ?? $status) ?>
                        </span>

                    </div>

                    <!-- Informations du cours -->
                    <div class="teacher-course-content">

                        <div class="teacher-course-category">
                            <?= e($course['category_name'] ?? 'Sans catégorie') ?>
                        </div>

                        <h3><?= e($course['title']) ?></h3>

                        <p class="teacher-course-description">
                            <?= e(
                                $course['short_description']
                                ?: 'Aucune description disponible.'
                            ) ?>
                        </p>

                        <!-- Motif de refus -->
                        <?php if ($status === 'rejected' && !empty($course['rejection_reason'])): ?>

                            <div class="teacher-alert teacher-alert-error">
                                <strong>Motif du refus :</strong>
                                <p><?= nl2br(e($course['rejection_reason'])) ?></p>
                            </div>

                        <?php endif; ?>

                        <!-- Informations complémentaires -->
                        <div class="teacher-course-meta">

                            <span>
                                <i class="fa-solid fa-layer-group"></i>
                                <?= (int) $course['sections_count'] ?> section(s)
                            </span>

                            <span>
                                <i class="fa-solid fa-signal"></i>
                                <?= e($levels[$course['level']] ?? $course['level']) ?>
                            </span>

                        </div>

                        <!-- Évaluation moyenne -->
                        <div style="display:flex;align-items:center;gap:8px;margin-top:12px;font-size:14px;">

                            <?php if ($totalReviews > 0): ?>

                                <span style="color:#f5a623;">
                                    <i class="fa-solid fa-star"></i>
                                    <strong><?= number_format($averageRating, 1, ',', ' ') ?>/5</strong>
                                </span>

                                <span style="color:#667085;">
                                    (<?= $totalReviews ?> avis)
                                </span>

                            <?php else: ?>

                                <span style="color:#98a2b3;">
                                    <i class="fa-regular fa-star"></i>
                                    Aucun avis pour le moment
                                </span>

                            <?php endif; ?>

                        </div>

                        <!-- Prix et actions -->
                        <div class="teacher-course-bottom">

                            <strong class="teacher-course-price">

                                <?php if ((int) $course['is_free'] === 1): ?>

                                    Gratuit

                                <?php else: ?>

                                    <?= number_format(
                                        (float) $course['price'],
                                        0,
                                        ',',
                                        ' '
                                    ) ?> DA

                                <?php endif; ?>

                            </strong>

                            <div class="teacher-course-actions">

                                <!-- Voir les détails -->
                                <a
                                    href="<?= e(url('teacher/courses/details.php?id=' . (int) $course['id'])) ?>"
                                    class="teacher-course-action"
                                    title="Voir les détails"
                                >
                                    <i class="fa-solid fa-eye"></i>
                                </a>

                                <!-- Modifier -->
                                <?php if (in_array($status, ['draft', 'rejected'], true)): ?>

                                    <a
                                        href="<?= e(url('teacher/courses/edit.php?id=' . (int) $course['id'])) ?>"
                                        class="teacher-course-action"
                                        title="Modifier"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                    </a>

                                <?php endif; ?>

                                <?php if (in_array($status, ['draft', 'rejected'], true)): ?>

                                    <form method="POST"
                                          action="<?= e(url('teacher/courses/delete.php')) ?>"
                                          onsubmit="return confirm('Supprimer définitivement ce cours et tout son contenu ?');">

                                        <input type="hidden" name="csrf_token" value="<?= e(auth_csrf_token()) ?>">
                                        <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">

                                        <button type="submit" class="teacher-course-action" title="Supprimer le cours">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </div>

                        <!-- Action selon le statut -->
                        <div class="teacher-course-submission">

                            <?php if (in_array($status, ['draft', 'rejected'], true)): ?>

                                <form
                                    method="POST"
                                    action="<?= e(url('teacher/courses/submit.php')) ?>"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(auth_csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="course_id"
                                        value="<?= (int) $course['id'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="teacher-btn teacher-btn-primary"
                                    >
                                        <i class="fa-solid fa-paper-plane"></i>

                                        <?= $status === 'rejected'
                                            ? 'Soumettre à nouveau'
                                            : 'Soumettre pour validation' ?>
                                    </button>

                                </form>

                            <?php elseif ($status === 'pending'): ?>

                                <p>
                                    <i class="fa-solid fa-clock"></i>
                                    Votre cours est en cours d'examen par l'administrateur.
                                </p>

                            <?php elseif ($status === 'published'): ?>

                                <p>
                                    <i class="fa-solid fa-circle-check"></i>
                                    Votre cours est publié et accessible aux étudiants.
                                </p>

                                <!-- Archiver un cours publié -->
                                <form
                                    method="POST"
                                    action="<?= e(url('teacher/courses/archive.php')) ?>"
                                    onsubmit="return confirm('Voulez-vous vraiment archiver ce cours ? Il ne sera plus accessible aux étudiants.');"
                                    style="margin-top: 12px;"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(auth_csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="course_id"
                                        value="<?= (int) $course['id'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="teacher-btn teacher-btn-light"
                                    >
                                        <i class="fa-solid fa-box-archive"></i>
                                        Archiver le cours
                                    </button>

                                </form>

                            <?php elseif ($status === 'archived'): ?>

                                <p>
                                    <i class="fa-solid fa-box-archive"></i>
                                    Cours archivé : les anciens éléments sont protégés.
                                </p>

                                <form method="POST"
                                      action="<?= e(url('teacher/courses/restore.php')) ?>"
                                      onsubmit="return confirm('Restaurer ce cours et le remettre en publication ?');">

                                    <input type="hidden" name="csrf_token" value="<?= e(auth_csrf_token()) ?>">
                                    <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">

                                    <button type="submit" class="teacher-btn teacher-btn-primary">
                                        <i class="fa-solid fa-rotate-left"></i>
                                        Restaurer le cours
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

        <?php if ($filteredCount > $initialDisplayLimit): ?>

            <div class="teacher-course-view-more">

                <?php if (!$showAll): ?>

                    <a href="<?= e(url('teacher/courses/index.php?' . http_build_query(array_filter([
                        'search' => $search,
                        'status' => $statusFilter,
                        'category' => $categoryFilter,
                        'level' => $levelFilter,
                        'all' => '1'
                    ], static function ($value) {
                        return $value !== '';
                    })))) ?>"
                       class="teacher-btn teacher-btn-secondary">

                        Voir tous les cours (<?= $filteredCount ?>)
                        <i class="fa-solid fa-chevron-down"></i>

                    </a>

                <?php else: ?>

                    <a href="<?= e(url('teacher/courses/index.php?' . http_build_query(array_filter([
                        'search' => $search,
                        'status' => $statusFilter,
                        'category' => $categoryFilter,
                        'level' => $levelFilter
                    ], static function ($value) {
                        return $value !== '';
                    })))) ?>"
                       class="teacher-btn teacher-btn-secondary">

                        Voir moins
                        <i class="fa-solid fa-chevron-up"></i>

                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    <?php endif; ?>

<?php endif; ?>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
