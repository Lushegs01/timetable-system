<?php
/** @var ?array $term @var array $stats @var ?array $published @var ?array $freshness @var ?array $latest @var array $readiness */
?>
<div class="page-head">
  <h1>Dashboard</h1>
  <?php \App\Support\View::partial('partials/term_picker', ['term' => $term]); ?>
</div>

<div class="stats">
  <div><strong><?= (int) $stats['courses'] ?></strong><span>Courses</span></div>
  <div><strong><?= (int) $stats['lecturers'] ?></strong><span>Lecturers</span></div>
  <div><strong><?= (int) $stats['halls'] ?></strong><span>Active halls</span></div>
  <div><strong><?= (int) $stats['offerings'] ?></strong><span>Offerings this term</span></div>
  <div><strong><?= (int) $stats['sessions'] ?></strong><span>Weekly sessions required</span></div>
</div>

<section class="next">
<?php if (!$term): ?>
  <h2>Set up an academic term first</h2>
  <p>Timetables are generated per academic term, using that term's teaching days and hours.</p>
  <?php if (can('terms.manage')): ?><a class="btn" href="<?= e(url('terms.php')) ?>">Create a term</a><?php endif; ?>
<?php elseif ($published): ?>
  <h2>Published timetable for <?= e($term['label']) ?></h2>
  <p>Version #<?= (int) $published['id'] ?>, published <?= e($published['published_at'] ?? '') ?> UTC &middot;
     <?= (int) $published['scheduled_sessions'] ?> sessions.</p>
  <?php if ($freshness && $freshness['stale']): ?>
    <p class="<?= $freshness['valid_now'] ? 'warn' : 'bad' ?>">
      <?= $freshness['valid_now']
          ? 'Scheduling data changed since this timetable was validated, but it still satisfies every hard constraint.'
          : 'Scheduling data changed since publication and this timetable now violates hard constraints. Generate and publish a new version.' ?>
    </p>
  <?php endif; ?>
  <a class="btn" href="<?= e(url('view.php', ['term' => (int) $term['id']])) ?>">View timetable</a>
  <?php if (can('timetable.generate')): ?><a class="btn ghost" href="<?= e(url('generate.php', ['term' => (int) $term['id']])) ?>">Generate a new version</a><?php endif; ?>
<?php elseif (can('timetable.generate')): ?>
  <?php if (!$stats['sessions']): ?>
    <h2>Add course offerings for <?= e($term['label']) ?></h2>
    <p>Choose which courses run this term, who teaches them, which cohorts attend and how many sessions they need.</p>
    <a class="btn" href="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>">Manage course offerings</a>
  <?php elseif ($readiness): ?>
    <h2>Fix <?= count($readiness) ?> problem(s) before generating</h2>
    <ul class="diag"><?php foreach (array_slice($readiness, 0, 5) as $d): ?><li><?= e($d->message) ?></li><?php endforeach; ?></ul>
    <a class="btn" href="<?= e(url('generate.php', ['term' => (int) $term['id']])) ?>">See all checks</a>
  <?php else: ?>
    <h2>Your data is ready</h2>
    <p><?= (int) $stats['sessions'] ?> weekly sessions are ready to be scheduled.
       <?= $latest ? 'Latest run: #' . (int) $latest['id'] . ' (' . e($latest['status']) . ').' : '' ?></p>
    <a class="btn" href="<?= e(url('generate.php', ['term' => (int) $term['id']])) ?>">Generate timetable</a>
  <?php endif; ?>
<?php else: ?>
  <h2>No timetable has been published for <?= e($term['label']) ?> yet</h2>
  <p>Please check back later.</p>
<?php endif; ?>
</section>
