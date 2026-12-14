
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();
$admin = current_user();

$pageTitle = 'Gestion des utilisateurs';
$activePage = 'users';

$search = trim($_GET['search'] ?? '');
$role = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';

$sql = "
    SELECT id, first_name, last_name, email, role,
           status, phone, created_at
    FROM users
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            first_name LIKE :search1
            OR last_name LIKE :search2
            OR email LIKE :search3
        )
    ";

    $keyword = '%' . $search . '%';

    $params['search1'] = $keyword;
    $params['search2'] = $keyword;
    $params['search3'] = $keyword;
}

if (in_array($role, ['admin', 'teacher', 'student'], true)) {
    $sql .= " AND role = :role";
    $params['role'] = $role;
}

if (in_array($status, ['active', 'pending', 'suspended'], true)) {
    $sql .= " AND status = :status";
    $params['status'] = $status;
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$users = $stmt->fetchAll();

require dirname(__DIR__) . '/_header.php';

?>

<section class="admin-page-intro">
    <div>
        <h2>Utilisateurs de la plateforme</h2>
        <p>Consultez et gérez les comptes étudiants et enseignants.</p>
    </div>

    <span class="result-count">
        <?= count($users) ?> résultat(s)
    </span>
</section>


<section class="admin-panel">

    <form method="GET" class="admin-filter-form">

        <input
            type="search"
            name="search"
            placeholder="Rechercher un nom ou un e-mail..."
            value="<?= e($search) ?>"
        >

        <select name="role">
            <option value="">Tous les rôles</option>
            <option value="student" <?= $role === 'student' ? 'selected' : '' ?>>
                Étudiant
            </option>
            <option value="teacher" <?= $role === 'teacher' ? 'selected' : '' ?>>
                Enseignant
            </option>
            <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>
                Administrateur
            </option>
        </select>

        <select name="status">
            <option value="">Tous les statuts</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>
                Actif
            </option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>
                En attente
            </option>
            <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>
                Suspendu
            </option>
        </select>

        <button type="submit" class="admin-btn admin-btn-primary">
            Rechercher
        </button>

        <a href="<?= e(url('admin/users/index.php')) ?>"
           class="admin-btn admin-btn-light">
            Réinitialiser
        </a>

    </form>


    <div class="admin-table-wrapper">

        <table class="admin-table">

            <thead>
                <tr>
                    <th>Utilisateur</th>
                    <th>Rôle</th>
                    <th>Téléphone</th>
                    <th>Statut</th>
                    <th>Inscription</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($users): ?>

                <?php foreach ($users as $person): ?>

                    <tr>

                        <td>
                            <strong>
                                <?= e($person['first_name'] . ' ' . $person['last_name']) ?>
                            </strong>

                            <small><?= e($person['email']) ?></small>
                        </td>

                        <td>
                            <?= e(ucfirst($person['role'])) ?>
                        </td>

                        <td>
                            <?= e($person['phone'] ?: 'Non renseigné') ?>
                        </td>

                        <td>
                            <span class="status-badge status-<?= e($person['status']) ?>">
                                <?= e(ucfirst($person['status'])) ?>
                            </span>
                        </td>

                        <td>
                            <?= e(date('d/m/Y', strtotime($person['created_at']))) ?>
                        </td>

                        <td>
                            <div class="table-actions">

                                <a class="table-action"
                                   href="<?= e(url('admin/users/details.php?id=' . $person['id'])) ?>">
                                    Détails
                                </a>

                                <a class="table-action"
                                   href="<?= e(url('admin/users/edit.php?id=' . $person['id'])) ?>">
                                    Modifier
                                </a>

                                <?php if ((int) $person['id'] !== (int) $admin['id']): ?>

                                    <form method="POST"
                                          action="<?= e(url('admin/users/status.php')) ?>">

                                        <input type="hidden" name="_csrf"
                                               value="<?= e(auth_csrf_token()) ?>">

                                        <input type="hidden" name="user_id"
                                               value="<?= (int) $person['id'] ?>">

                                        <input type="hidden" name="new_status"
                                               value="<?= $person['status'] === 'active' ? 'suspended' : 'active' ?>">

                                        <button type="submit"
                                                class="table-action table-action-button"
                                                onclick="return confirm('Confirmer cette modification ?')">

                                            <?= $person['status'] === 'active' ? 'Suspendre' : 'Activer' ?>

                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="6" class="empty-state">
                        Aucun utilisateur trouvé.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
