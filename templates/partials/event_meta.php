<?php
/** Shared body of a session card (grid cell or agenda item). @var array $en @var bool $compact */
$lects = array_map(static fn($x) => (string) $x['lecturer_name'], $en['lecturers']);
$cohs = array_map(static fn($x) => (string) $x['cohort_name'], $en['cohorts']);
?>
<span class="ev-title"><strong><?= e($en['course_code']) ?></strong> <span class="ev-name"><?= e($en['course_title']) ?></span></span>
<span class="ev-meta"><?= icon('clock') ?><?= e(short_time((int) $en['start_minute']) . ' – ' . short_time((int) $en['end_minute'])) ?></span>
<span class="ev-meta"><?= icon('pin') ?><?= e($en['hall_name']) ?></span>
<?php if ($cohs): ?><span class="ev-meta ev-cohorts"><?= icon('users') ?><?= e(implode(', ', $cohs)) ?></span><?php endif; ?>
<span class="ev-foot">
  <span class="avatars" title="<?= e(implode(', ', $lects)) ?>">
    <?php foreach (array_slice($lects, 0, 3) as $l): ?><span class="avatar xs"><?= e(initials($l)) ?></span><?php endforeach; ?>
    <?php if (count($lects) > 3): ?><span class="avatar xs more">+<?= count($lects) - 3 ?></span><?php endif; ?>
    <span class="sr-only">Lecturers: <?= e(implode(', ', $lects)) ?></span>
  </span>
  <span class="tag"><?= e(ucfirst($en['session_type'])) ?></span>
</span>
