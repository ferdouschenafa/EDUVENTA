<?php
$publicActive = $publicActive ?? '';
$publicUser = current_user();
?>
<header class="public-header">
  <div class="container public-nav">
    <a class="public-brand" href="<?= e(url('public/index.php')) ?>"><span class="public-brand-mark">E</span><span>EDUVENTA</span></a>
    <nav class="public-links" aria-label="Navigation principale">
      <a class="<?= $publicActive === 'home' ? 'active' : '' ?>" href="<?= e(url('public/index.php')) ?>">Accueil</a>
      <a class="<?= $publicActive === 'courses' ? 'active' : '' ?>" href="<?= e(url('public/courses.php')) ?>">Formations</a>
      <a class="<?= $publicActive === 'teachers' ? 'active' : '' ?>" href="<?= e(url('public/teachers.php')) ?>">Enseignants</a>
      <a class="<?= $publicActive === 'about' ? 'active' : '' ?>" href="<?= e(url('public/about.php')) ?>">À propos</a>
      <a class="<?= $publicActive === 'contact' ? 'active' : '' ?>" href="<?= e(url('public/contact.php')) ?>">Contact</a>
    </nav>
    <div class="public-actions">
      <?php if ($publicUser): ?>
        <?php $rolePath = ['admin'=>'admin/dashboard.php','teacher'=>'teacher/dashboard.php','student'=>'student/dashboard.php']; ?>
        <a class="btn btn-primary" href="<?= e(url($rolePath[$publicUser['role']] ?? 'auth/login.php')) ?>">Mon espace</a>
      <?php else: ?>
        <a class="public-login" href="<?= e(url('auth/login.php')) ?>">Connexion</a>
        <a class="btn btn-primary" href="<?= e(url('auth/register.php')) ?>">S’inscrire</a>
      <?php endif; ?>
    </div>
  </div>
</header>
