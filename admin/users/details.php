
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId) {
    auth_flash('error', 'Identifiant utilisateur invalide.');
    auth_redirect('admin/users/index.php');
}

$stmt = $pdo->prepare(
    "SELECT id, first_name, last_name, email, role,
            status, profile_photo, phone, bio, specialty,
            email_verified_at, last_login_at, created_at
     FROM users
     WHERE id = :id
     LIMIT 1"
);

$stmt->execute(['id' => $userId]);

$person = $stmt->fetch();

if (!$person) {
    auth_flash('error', 'Utilisateur introuvable.');
    auth_redirect('admin/users/index.php');
}

$pageTitle = 'Détails utilisateur';
$activePage = 'users';

require dirname(__DIR__) . '/_header.php';

?>

<div class="admin-page-intro">
    <div>
        <h2>Profil utilisateur</h2>
        <p>Consultez les informations du compte sélectionné.</p>
    </div>

    <a href="<?= e(url('admin/users/index.php')) ?>"
       class="admin-btn admin-btn-light">
        Retour
    </a>
</div>

<section class="admin-panel profile-admin-card">

    <div class="profile-admin-heading">

        <?php if (!empty($person['profile_photo'])): ?>

            <img
                src="<?= e(url($person['profile_photo'])) ?>"
                alt="Photo de profil"
                class="profile-admin-photo"
            >

        <?php else: ?>

            <div class="profile-admin-placeholder">
                <?= e(strtoupper(substr($person['first_name'], 0, 1))) ?>
            </div>

        <?php endif; ?>

        <div>
            <h2>
                <?= e($person['first_name'] . ' ' . $person['last_name']) ?>
            </h2>

            <p><?= e($person['email']) ?></p>

            <span class="status-badge status-<?= e($person['status']) ?>">
                <?= e(ucfirst($person['status'])) ?>
            </span>
        </div>

    </div>

    <div class="profile-admin-details">

        <div>
            <span>Identifiant</span>
            <strong><?= (int) $person['id'] ?></strong>
        </div>

        <div>
            <span>Rôle</span>
            <strong><?= e(ucfirst($person['role'])) ?></strong>
        </div>

        <div>
            <span>Téléphone</span>
            <strong><?= e($person['phone'] ?: 'Non renseigné') ?></strong>
        </div>

        <div>
            <span>Spécialité</span>
            <strong><?= e($person['specialty'] ?: 'Non renseignée') ?></strong>
        </div>

        <div>
            <span>E-mail vérifié</span>
            <strong>
                <?= $person['email_verified_at'] ? 'Oui' : 'Non' ?>
            </strong>
        </div>

        <div>
            <span>Dernière connexion</span>
            <strong>
                <?= $person['last_login_at']
                    ? e(date('d/m/Y H:i', strtotime($person['last_login_at'])))
                    : 'Aucune connexion' ?>
            </strong>
        </div>

        <div>
            <span>Date de création</span>
            <strong><?= e(date('d/m/Y', strtotime($person['created_at']))) ?></strong>
        </div>

    </div>

    <div class="profile-admin-bio">
        <h3>Biographie</h3>
        <p>
            <?= nl2br(e($person['bio'] ?: 'Aucune biographie renseignée.')) ?>
        </p>
    </div>

    <a href="<?= e(url('admin/users/edit.php?id=' . $person['id'])) ?>"
       class="admin-btn admin-btn-primary">
        Modifier le profil
    </a>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
