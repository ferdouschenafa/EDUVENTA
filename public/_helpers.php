<?php
function public_level_label(string $level): string {
    return ['beginner'=>'Débutant','intermediate'=>'Intermédiaire','advanced'=>'Avancé','all_levels'=>'Tous niveaux'][$level] ?? $level;
}
function public_course_image(?string $path): string {
    if (!$path) return url('assets/images/courses/default-course.jpg');
    return url(ltrim($path, '/'));
}
function public_course_card(array $course): void { ?>
<article class="public-course-card">
  <a class="public-course-cover" href="<?= e(url('public/course_details.php?slug=' . urlencode($course['slug']))) ?>">
    <?php if (!empty($course['cover_image'])): ?><img src="<?= e(public_course_image($course['cover_image'])) ?>" alt="<?= e($course['title']) ?>" loading="lazy"><?php else: ?><span class="cover-placeholder">EDUVENTA</span><?php endif; ?>
    <span class="course-level"><?= e(public_level_label($course['level'])) ?></span>
  </a>
  <div class="public-course-body">
    <span class="course-category"><?= e($course['category_name'] ?: 'Formation') ?></span>
    <h3><a href="<?= e(url('public/course_details.php?slug=' . urlencode($course['slug']))) ?>"><?= e($course['title']) ?></a></h3>
    <p><?= e($course['short_description'] ?: 'Découvrez cette formation et développez vos compétences.') ?></p>
    <div class="course-teacher">Par <?= e(trim(($course['first_name'] ?? '') . ' ' . ($course['last_name'] ?? ''))) ?></div>
    <div class="course-card-bottom"><span class="course-rating">★ <?= number_format((float)($course['average_rating'] ?? 0), 1) ?> <small>(<?= (int)($course['review_count'] ?? 0) ?> avis)</small></span><strong><?= !empty($course['is_free']) || (float)$course['price'] <= 0 ? 'Gratuit' : number_format((float)$course['price'], 2, ',', ' ') . ' DA' ?></strong></div>
  </div>
</article>
<?php }
