<?php
/** @var ?array $term @var array $stats @var ?array $published @var ?array $freshness @var ?array $latest @var array $readiness
 *  @var array $todayEntries @var array $week @var string $today @var bool $mine */
use App\Scheduling\Days;
use App\Services\TimetableGrid;
use App\Support\View;

$user = \App\Auth\Auth::user();
$first = $user ? (preg_split('/\s+/', trim(preg_replace('/^(dr|prof|mr|mrs|ms|mx)\.?\s+/i', '', $user['name']) ?? ''))[0] ?? '') : '';
$hour = (int) date('G');
$cfgDays = $term ? explode(',', (string) $term['teaching_days']) : [];
$maxDay = $week ? max($week) : 0;
$axisMax = max(4, (int) ceil($maxDay / 4) * 4); // 'nice' chart scale: four whole-number steps
?>
<div class="page-head">
  <div>
    <h1>Dashboard</h1>
    <p class="sub"><?= $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening') ?>, <?= e($first ?: 'there') ?> &middot; <?= e(Days::LABELS[$today]) ?>, <?= e(date('j F Y')) ?></p>
  </div>
  <div class="head-actions"><?php View::partial('partials/term_picker', ['term' => $term]); ?></div>
</div>

<div class="stat-grid">
  <div class="stat c2"><span class="stat-label"><?= icon('book') ?>Courses</span><strong><?= (int) $stats['courses'] ?></strong></div>
  <div class="stat c1"><span class="stat-label"><?= icon('user') ?>Lecturers</span><strong><?= (int) $stats['lecturers'] ?></strong></div>
  <div class="stat c3"><span class="stat-label"><?= icon('building') ?>Active halls</span><strong><?= (int) $stats['halls'] ?></strong></div>
  <div class="stat c5"><span class="stat-label"><?= icon('layers') ?>Offerings this term</span><strong><?= (int) $stats['offerings'] ?></strong></div>
  <div class="stat c0"><span class="stat-label"><?= icon('calendar') ?>Weekly sessions</span><strong><?= (int) $stats['sessions'] ?></strong></div>
</div>

<?php if ($week): ?>
<section class="card chart-card" aria-labelledby="load-title">
  <div class="card-head">
    <h2 id="load-title">Weekly teaching load</h2>
    <div class="legend"><span><i></i>Sessions per day</span><span><i class="today"></i>Today</span></div>
  </div>
  <div class="bars">
    <div class="bars-axis" aria-hidden="true"><?php for ($t = 4; $t >= 0; $t--): ?><span><?= intdiv($axisMax * $t, 4) ?></span><?php endfor; ?></div>
    <div class="bars-plot" role="list">
      <?php foreach ($cfgDays as $d): $n = (int) ($week[$d] ?? 0); $h = (int) round(20 * $n / $axisMax); ?>
        <div class="bar bh-<?= $h ?><?= $d === $today ? ' today' : '' ?>" role="listitem" title="<?= e(Days::LABELS[$d] ?? $d) ?>: <?= $n ?> session(s)"><span class="bar-n"><?= $n ?></span><span class="sr-only"><?= e(Days::LABELS[$d] ?? $d) ?>: <?= $n ?> session(s)</span></div>
      <?php endforeach; ?>
    </div>
    <div class="bars-x" aria-hidden="true"><?php foreach ($cfgDays as $d): ?><span<?= $d === $today ? ' class="today"' : '' ?>><?= e($d) ?></span><?php endforeach; ?></div>
  </div>
</section>
<?php endif; ?>

<div class="dash-cols">
<section class="card today-card">
  <div class="card-head">
    <h2><?= $mine ? 'Your sessions today' : 'Today' ?></h2>
    <?php if ($published): ?><a class="btn light small" href="<?= e(url('view.php', ['term' => (int) $term['id']])) ?>"><?= icon('calendar') ?>Full timetable</a><?php endif; ?>
  </div>
  <?php if (!$published): ?>
    <p class="muted">Today's sessions appear here once a timetable is published.</p>
  <?php elseif (!$todayEntries): ?>
    <div class="empty slim"><?= icon('check', 'ic big') ?><p><?= in_array($today, $cfgDays, true) ? 'No sessions scheduled today.' : 'Today is not a teaching day.' ?></p></div>
  <?php else: ?>
    <div class="agenda always">
      <?php foreach ($todayEntries as $en): ?>
        <article class="ag-item">
          <div class="ag-time"><strong><?= e(short_time((int) $en['start_minute'])) ?></strong><span><?= e(short_time((int) $en['end_minute'])) ?></span></div>
          <div class="ev ev-card <?= TimetableGrid::colorClass($en) ?>"><?php View::partial('partials/event_meta', ['en' => $en]); ?></div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="card next">
<?php if (!$term): ?>
  <span class="next-ic"><?= icon('term') ?></span>
  <h2>Set up an academic term first</h2>
  <p>Timetables are generated per academic term, using that term's teaching days and hours.</p>
  <?php if (can('terms.manage')): ?><a class="btn" href="<?= e(url('terms.php')) ?>"><?= icon('plus') ?>Create a term</a><?php endif; ?>
<?php elseif ($published): ?>
  <span class="next-ic good"><?= icon('check') ?></span>
  <h2>Published timetable</h2>
  <p><?= e($term['label']) ?> &middot; version #<?= (int) $published['id'] ?> &middot; <?= (int) $published['scheduled_sessions'] ?> sessions<br>
    <span class="muted">Published <?= e($published['published_at'] ?? '') ?> UTC</span></p>
  <?php if ($freshness && $freshness['stale']): ?>
    <p class="flash <?= $freshness['valid_now'] ? 'flash-info' : 'flash-error' ?>"><?= icon('alert') ?><span>
      <?= $freshness['valid_now']
          ? 'Scheduling data changed since this timetable was validated, but it still satisfies every hard constraint.'
          : 'Scheduling data changed since publication and this timetable now violates hard constraints. Generate and publish a new version.' ?></span>
    </p>
  <?php endif; ?>
  <div class="actions">
    <a class="btn" href="<?= e(url('view.php', ['term' => (int) $term['id']])) ?>"><?= icon('calendar') ?>View timetable</a>
    <?php if (can('timetable.generate')): ?><a class="btn ghost" href="<?= e(url('generate.php', ['term' => (int) $term['id']])) ?>">Generate a new version</a><?php endif; ?>
  </div>
<?php elseif (can('timetable.generate')): ?>
  <?php if (!$stats['sessions']): ?>
    <span class="next-ic"><?= icon('layers') ?></span>
    <h2>Add course offerings for <?= e($term['label']) ?></h2>
    <p>Choose which courses run this term, who teaches them, which cohorts attend and how many sessions they need.</p>
    <a class="btn" href="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>"><?= icon('plus') ?>Manage course offerings</a>
  <?php elseif ($readiness): ?>
    <span class="next-ic bad"><?= icon('alert') ?></span>
    <h2>Fix <?= count($readiness) ?> problem(s) before generating</h2>
    <ul class="diag"><?php foreach (array_slice($readiness, 0, 5) as $d): ?><li class="bad"><?= e($d->message) ?></li><?php endforeach; ?></ul>
    <a class="btn" href="<?= e(url('generate.php', ['term' => (int) $term['id']])) ?>">See all checks</a>
  <?php else: ?>
    <span class="next-ic"><?= icon('spark') ?></span>
    <h2>Your data is ready</h2>
    <p><?= (int) $stats['sessions'] ?> weekly sessions are ready to be scheduled.
       <?= $latest ? 'Latest run: #' . (int) $latest['id'] . ' (' . e(str_replace('_', ' ', $latest['status'])) . ').' : '' ?></p>
    <a class="btn" href="<?= e(url('generate.php', ['term' => (int) $term['id']])) ?>"><?= icon('spark') ?>Generate timetable</a>
  <?php endif; ?>
<?php else: ?>
  <span class="next-ic"><?= icon('clock') ?></span>
  <h2>No timetable has been published for <?= e($term['label']) ?> yet</h2>
  <p>Please check back later.</p>
<?php endif; ?>
</section>
</div>
