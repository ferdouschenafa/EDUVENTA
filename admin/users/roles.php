
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Gestion des rôles';
$activePage = 'roles';

$currentAdmin = current_user();
$currentAdminId = (int) ($currentAdmin['id'] ?? 0);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {

        auth_flash('error', 'Votre session a expiré. Veuillez réessayer.');
        auth_redirect('admin/users/roles.php');

    }

    $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $newRole = $_POST['new_role'] ?? '';

    if (
        !$userId ||
        !in_array($newRole, ['admin', 'teacher', 'student'], true)
    ) {
        auth_flash('error', 'Les informations envoyées sont invalides.');
        auth_redirect('admin/users/roles.php');
    }

    if ((int) $userId === $currentAdminId) {
        auth_flash('error', 'Vous ne pouvez pas modifier votre propre rôle.');
        auth_redirect('admin/users/roles.php');
    }

    $stmt = $pdo->prepare(
        "SELECT id, role, status
         FROM users
         WHERE id = :id
         LIMIT 1"
    );

    $stmt->execute(['id' => $userId]);

    $targetUser = $stmt->fetch();

    if (!$targetUser) {

        auth_flash('error', 'Utilisateur introuvable.');
        auth_redirect('admin/users/roles.php');
    }

    if ($targetUser['role'] === 'admin' && $newRole !== 'admin') {

        $countAdmins = $pdo->query(
            "SELECT COUNT(*)
             FROM users
             WHERE role = 'admin'
             AND status = 'active'"
        )->fetchColumn();

        if ((int) $countAdmins <= 1 && $targetUser['status'] === 'active') {

            auth_flash(
                'error',
                'Impossible de retirer le rôle du dernier administrateur actif.'
            );

            auth_redirect('admin/users/roles.php');
        }
    }

    if ($targetUser['role'] === $newRole) {

        auth_flash('info', 'Cet utilisateur possède déjà ce rôle.');
        auth_redirect('admin/users/roles.php');
    }

    $stmt = $pdo->prepare(
        "UPDATE users
         SET role = :role,
             status = CASE
                 WHEN :admin_role = 'admin' THEN 'active'
                 ELSE status
             END
         WHERE id = :id"
    );

    $stmt->execute([
        'role' => $newRole,
        'admin_role' => $newRole,
        'id' => $userId
    ]);

    auth_flash('success', 'Le rôle de l’utilisateur a été modifié.');
    auth_redirect('admin/users/roles.php');
}

/* Recherche et filtres */

$search = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? '';

$sql = "
    SELECT id, first_name, last_name, email, role, status, created_at
    FROM users
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            first_name LIKE :first_name
            OR last_name LIKE :last_name
            OR email LIKE :email
        )
    ";

    $keyword = '%' . $search . '%';

    $params['first_name'] = $keyword;
    $params['last_name'] = $keyword;
    $params['email'] = $keyword;
}

if (in_array($roleFilter, ['admin', 'teacher', 'student'], true)) {
    $sql .= " AND role = :role";
    $params['role'] = $roleFilter;
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$users = $stmt->fetchAll();

/* Statistiques */

$roleStats = $pdo->query(
    "SELECT
        SUM(role = 'admin') AS admins,
        SUM(role = 'teacher') AS teachers,
        SUM(role = 'student') AS students
     FROM users"
)->fetch();

require dirname(__DIR__) . '/_header.php';

?>

<section class="admin-page-intro">
    <div>
        <h2>Rôles et permissions</h2>
        <p>Consultez les rôles et gérez les accès des utilisateurs.</p>
    </div>
</section>

<section class="admin-role-stats">

    <div class="admin-role-stat">
        <span>Administrateurs</span>
        <strong><?= (int) ($roleStats['admins'] ?? 0) ?></strong>
    </div>

    <div class="admin-role-stat">
        <span>Enseignants</span>
        <strong><?= (int) ($roleStats['teachers'] ?? 0) ?></strong>
    </div>

    <div class="admin-role-stat">
        <span>Étudiants</span>
        <strong><?= (int) ($roleStats['students'] ?? 0) ?></strong>
    </div>

</section>

<section class="admin-panel">

    <div class="admin-panel-heading">
        <div>
            <h3>Liste des utilisateurs</h3>
            <p>Modifiez le rôle d'un compte depuis la dernière colonne.</p>
        </div>

        <a href="<?= e(url('admin/users/add.php')) ?>"
           class="admin-btn admin-btn-primary">
            Ajouter un utilisateur
        </a>
    </div>

    <form method="GET" class="admin-filter-form">

        <input
            type="search"
            name="search"
            placeholder="Rechercher un utilisateur..."
            value="<?= e($search) ?>"
        >

        <select name="role">
            <option value="">Tous les rôles</option>
            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>
                Administrateur
            </option>
            <option value="teacher" <?= $roleFilter === 'teacher' ? 'selected' : '' ?>>
                Enseignant
            </option>
            <option value="student" <?= $roleFilter === 'student' ? 'selected' : '' ?>>
                Étudiant
            </option>
        </select>

        <button type="submit" class="admin-btn admin-btn-primary">
            Filtrer
        </button>

        <a href="<?= e(url('admin/users/roles.php')) ?>"
           class="admin-btn admin-btn-light">
            Réinitialiser
        </a>

    </form>

    <div class="admin-table-wrapper">

        <table class="admin-table">

            <thead>
                <tr>
                    <th>Utilisateur</th>
                    <th>Rôle actuel</th>
                    <th>Statut</th>
                    <th>Date d'inscription</th>
                    <th>Modifier le rôle</th>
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
                                <span class="admin-role-badge role-<?= e($person['role']) ?>">
                                    <?php
                                    echo match ($person['role']) {
                                        'admin' => 'Administrateur',
                                        'teacher' => 'Enseignant',
                                        default => 'Étudiant'
                                    };
                                    ?>
                                </span>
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

                                <?php if ((int) $person['id'] === $currentAdminId): ?>

                                    <span class="admin-role-protected">
                                        Votre compte
                                    </span>

                                <?php else: ?>

                                    <form method="POST"
                                          class="admin-role-change-form"
                                          onsubmit="return confirm('Confirmer le changement de rôle ?');">

                                        <input type="hidden" name="_csrf"
                                               value="<?= e(auth_csrf_token()) ?>">

                                        <input type="hidden" name="user_id"
                                               value="<?= (int) $person['id'] ?>">

                                        <select name="new_role" required>

                                            <option value="student"
                                                <?= $person['role'] === 'student' ? 'selected' : '' ?>>
                                                Étudiant
                                            </option>

                                            <option value="teacher"
                                                <?= $person['role'] === 'teacher' ? 'selected' : '' ?>>
                                                Enseignant
                                            </option>

                                            <option value="admin"
                                                <?= $person['role'] === 'admin' ? 'selected' : '' ?>>
                                                Administrateur
                                            </option>

                                        </select>

                                        <button type="submit"
                                                class="admin-btn admin-btn-primary admin-role-save">
                                            Enregistrer
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty-state">
                            Aucun utilisateur trouvé.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
