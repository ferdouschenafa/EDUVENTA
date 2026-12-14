
<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');
$pdo = auth_db();

$pageTitle = 'Catégories';
$activePage = 'categories';

$errors = [];
$editCategory = null;

if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = :id");
    $stmt->execute(['id' => (int) $_GET['edit']]);
    $editCategory = $stmt->fetch();

    if (!$editCategory) {
        $editCategory = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(auth_csrf_token(), $_POST['_csrf'] ?? '')) {
        $errors[] = 'Session de sécurité invalide.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $status = $_POST['status'] ?? 'active';

            if ($name === '') {
                $errors[] = 'Le nom de la catégorie est obligatoire.';
            }

            if (!in_array($status, ['active', 'inactive'], true)) {
                $errors[] = 'Statut invalide.';
            }

            $slug = strtolower(trim($name));
            $slug = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug);
            $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
            $slug = trim($slug, '-');

            if (!$errors) {
                try {
                    if ($id > 0) {
                        $stmt = $pdo->prepare("
                            UPDATE categories
                            SET name = :name, slug = :slug,
                                description = :description, status = :status
                            WHERE id = :id
                        ");
                        $stmt->execute([
                            'name' => $name,
                            'slug' => $slug,
                            'description' => $description ?: null,
                            'status' => $status,
                            'id' => $id
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO categories (name, slug, description, status)
                            VALUES (:name, :slug, :description, :status)
                        ");
                        $stmt->execute([
                            'name' => $name,
                            'slug' => $slug,
                            'description' => $description ?: null,
                            'status' => $status
                        ]);
                    }

                    header('Location: ' . url('admin/courses/categories.php'));
                    exit;
                } catch (PDOException $e) {
                    $errors[] = 'Ce nom ou cette adresse existe déjà.';
                }
            }
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);

            // Les cours associés ne sont pas supprimés :
            // leur catégorie devient NULL grâce à la clé étrangère.
            $stmt = $pdo->prepare("DELETE FROM categories WHERE id = :id");
            $stmt->execute(['id' => $id]);

            header('Location: ' . url('admin/courses/categories.php'));
            exit;
        }
    }
}

$categories = $pdo->query("
    SELECT cat.*, COUNT(c.id) AS course_count
    FROM categories cat
    LEFT JOIN courses c ON c.category_id = cat.id
    GROUP BY cat.id
    ORDER BY cat.name
")->fetchAll();

require dirname(__DIR__) . '/_header.php';
?>

<section class="admin-page-intro">
    <div>
        <h2>Catégories des cours</h2>
        <p>Organisez les cours par domaine et spécialité.</p>
    </div>
</section>

<?php foreach ($errors as $error): ?>
    <div class="admin-alert admin-alert-error"><?= e($error) ?></div>
<?php endforeach; ?>

<section class="admin-panel">
    <h3><?= $editCategory ? 'Modifier une catégorie' : 'Ajouter une catégorie' ?></h3>

    <form method="POST" class="category-form">
        <input type="hidden" name="_csrf" value="<?= e(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editCategory['id'] ?? 0) ?>">

        <label for="name">Nom de la catégorie</label>
        <input id="name" name="name" type="text" maxlength="120" required
               value="<?= e($editCategory['name'] ?? '') ?>">

        <label for="description">Description</label>
        <textarea id="description" name="description" rows="3"><?= e($editCategory['description'] ?? '') ?></textarea>

        <label for="status">Statut</label>
        <select id="status" name="status">
            <option value="active" <?= ($editCategory['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= ($editCategory['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>

        <div class="category-form-actions">
            <button type="submit" class="admin-btn admin-btn-primary">
                <?= $editCategory ? 'Enregistrer les modifications' : 'Ajouter la catégorie' ?>
            </button>

            <?php if ($editCategory): ?>
                <a href="<?= e(url('admin/courses/categories.php')) ?>" class="admin-btn admin-btn-light">
                    Annuler
                </a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="admin-panel">
    <div class="panel-heading">
        <div>
            <h3>Liste des catégories</h3>
            <p><?= count($categories) ?> catégorie(s)</p>
        </div>
    </div>

    <div class="admin-table-wrapper">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Nom</th>
                    <th>Description</th>
                    <th>Nombre de cours</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($categories): ?>
                <?php foreach ($categories as $cat): ?>
                    <tr>
                        <td><strong><?= e($cat['name']) ?></strong></td>
                        <td><?= e($cat['description'] ?: 'Aucune description') ?></td>
                        <td><?= (int) $cat['course_count'] ?></td>
                        <td>
                            <span class="status-badge status-<?= e($cat['status']) ?>">
                                <?= $cat['status'] === 'active' ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <a class="table-action"
                                   href="<?= e(url('admin/courses/categories.php?edit=' . $cat['id'])) ?>">
                                    Modifier
                                </a>

                                <form method="POST" onsubmit="return confirm('Supprimer cette catégorie ?')">
                                    <input type="hidden" name="_csrf" value="<?= e(auth_csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                    <button class="table-action table-action-button" type="submit">
                                        Supprimer
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5" class="empty-state">Aucune catégorie enregistrée.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
