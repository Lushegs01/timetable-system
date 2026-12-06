<?php
/**
 * @var \App\Controllers\TimetableSelection $sel @var array $entries @var ?\App\Services\TimetableGrid $grid @var array $days @var array $byDay
 * @var string $mode @var ?array $fresh @var string $today @var array $termDays @var string $focusDay @var ?string $prevDay @var ?string $nextDay
 * @var array $lecturers @var array $cohorts @var array $halls @var array $courses @var array $dayLabels
 */
use App\Services\TimetableGrid;
use App\Support\View;

$f = $sel->filters;
$gen = $sel->generation;
$names = static fn(array $e, string $k, string $n) => implode(', ', array_map(static fn($x) => (string) $x[$n], $e[$k]));
$base = $sel->query(['all' => 1]);
$link = static fn(array $q) => url('view.php', $q);
$noDay = array_diff_key($base, ['day' => 1, 'view' => 1]);
$exportQ = $sel->query(isset($_GET['all']) ? ['all' => 1] : []);
$activeFilters = count(array_diff_key($f, ['day' => 1]));
$user = \App\Auth\Auth::user();
?>
<div class="page-head">
  <div>
    <h1>Timetable</h1>
    <p class="sub">
      <?php if ($gen): ?>
        <?= e($sel->term['label'] ?? '') ?> &middot; version #<?= (int) $gen['id'] ?>
        <?= $sel->isPublished ? '<span class="badge good">Published</span>' : '<span class="badge warn">Draft – not visible to students or lecturers</span>' ?>
      <?php elseif ($sel->term): ?><?= e($sel->term['label']) ?><?php endif; ?>
    </p>
  </div>
  <div class="head-actions">
    <?php if (!isset($_GET['generation'])): View::partial('partials/term_picker', ['term' => $sel->term]); endif; ?>
    <?php if ($gen && !$sel->isPublished && can('timetable.generate')): ?>
      <a class="btn" href="<?= e(url('generate.php', ['id' => (int) $gen['id']])) ?>"><?= icon('check') ?>Review &amp; publish</a>
    <?php elseif ($sel->term && can('timetable.generate')): ?>
      <a class="btn" href="<?= e(url('generate.php', ['term' => (int) $sel->term['id']])) ?>"><?= icon('plus') ?>New version</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($sel->notice): ?><p class="flash flash-info" role="status"><?= icon('clock') ?><span><?= e($sel->notice) ?></span></p><?php endif; ?>
<?php if ($fresh && $fresh['stale']): ?>
  <p class="flash <?= $fresh['valid_now'] === false ? 'flash-error' : 'flash-info' ?>" role="status"><?= icon('alert') ?><span>
    <?php if ($fresh['valid_now'] === false): ?>
      Scheduling data has changed and this timetable now has <?= (int) $fresh['report']['summary']['violations'] ?> clash(es) or rule violation(s) with the current data. It should be regenerated.
    <?php else: ?>
      Scheduling data has changed since this timetable was produced, so it may not include the latest changes.
    <?php endif; ?></span>
  </p>
<?php endif; ?>

<?php if (!$sel->term): ?>
  <div class="empty"><?= icon('calendar', 'ic big') ?><p>No academic term has been set up yet.</p></div>
<?php elseif (!$gen): ?>
  <div class="empty"><?= icon('calendar', 'ic big') ?><p>No timetable has been published for <?= e($sel->term['label']) ?> yet.</p>
    <?php if (can('timetable.generate')): ?><a class="btn" href="<?= e(url('generate.php', ['term' => (int) $sel->term['id']])) ?>">Generate one</a><?php endif; ?></div>
<?php else: ?>

<div class="cal-toolbar no-print">
  <?php if ($mode === 'day' && $prevDay): ?>
    <div class="pager-btns" role="group" aria-label="Change day">
      <a class="icon-btn light" href="<?= e($link(['day' => $prevDay] + $noDay)) ?>" title="Previous day"><?= icon('left') ?><span class="sr-only">Previous day</span></a>
      <a class="btn light small" href="<?= e($link(['day' => in_array($today, $termDays, true) ? $today : $focusDay] + $noDay)) ?>">Today</a>
      <a class="icon-btn light" href="<?= e($link(['day' => $nextDay] + $noDay)) ?>" title="Next day"><?= icon('right') ?><span class="sr-only">Next day</span></a>
    </div>
  <?php endif; ?>
  <nav class="segmented" aria-label="Layout">
    <a href="<?= e($link(['day' => $focusDay] + $noDay)) ?>" class="<?= $mode === 'day' ? 'on' : '' ?>"<?= $mode === 'day' ? ' aria-current="true"' : '' ?>>Day</a>
    <a href="<?= e($link($noDay)) ?>" class="<?= $mode === 'week' ? 'on' : '' ?>"<?= $mode === 'week' ? ' aria-current="true"' : '' ?>>Week</a>
    <a href="<?= e($link(['view' => 'list'] + array_diff_key($base, ['view' => 1]))) ?>" class="<?= $mode === 'list' ? 'on' : '' ?>"<?= $mode === 'list' ? ' aria-current="true"' : '' ?>>List</a>
  </nav>
  <span class="count"><?= count($entries) ?> session(s)</span>
  <div class="tool-btns">
    <?php if (can('timetable.export')): ?>
      <a class="btn light small" href="<?= e(url('export.php', $exportQ + ['format' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
      <a class="btn light small" href="<?= e(url('export.php', $exportQ + ['format' => 'xlsx'])) ?>"><?= icon('download') ?>Excel</a>
      <a class="btn light small" href="<?= e(url('export.php', $exportQ + ['format' => 'pdf'])) ?>"><?= icon('download') ?>PDF</a>
    <?php endif; ?>
    <button type="button" class="btn light small" data-print><?= icon('printer') ?>Print</button>
  </div>
</div>

<details class="filter-panel no-print"<?= $activeFilters ? ' open' : '' ?>>
  <summary><?= icon('filter') ?>Filters<?= $activeFilters ? ' <span class="pill">' . $activeFilters . '</span>' : '' ?></summary>
  <form method="get" action="<?= e(url('view.php')) ?>" class="filters" aria-label="Filter timetable">
    <?php if (!$sel->isPublished): ?><input type="hidden" name="generation" value="<?= (int) $gen['id'] ?>"><?php else: ?><input type="hidden" name="term" value="<?= (int) $sel->term['id'] ?>"><?php endif; ?>
    <input type="hidden" name="all" value="1">
    <?php if ($mode === 'list'): ?><input type="hidden" name="view" value="list"><?php endif; ?>
    <?php foreach (['lecturer_id' => ['Lecturer', $lecturers], 'cohort_id' => ['Cohort', $cohorts], 'hall_id' => ['Hall', $halls], 'course_id' => ['Course', $courses]] as $k => [$label, $opts]): ?>
      <span class="field"><label for="f-<?= $k ?>"><?= $label ?></label>
        <select id="f-<?= $k ?>" name="<?= $k ?>"><option value="">All</option>
          <?php foreach ($opts as $o): ?><option value="<?= (int) $o['id'] ?>" <?= ($f[$k] ?? null) === (int) $o['id'] ? 'selected' : '' ?>><?= e(isset($o['code']) ? $o['code'] . ' ' . $o['title'] : $o['name']) ?></option><?php endforeach; ?>
        </select></span>
    <?php endforeach; ?>
    <span class="field"><label for="f-day">Day</label>
      <select id="f-day" name="day"><option value="">Whole week</option>
        <?php foreach ($termDays as $d): ?><option value="<?= $d ?>" <?= ($f['day'] ?? '') === $d ? 'selected' : '' ?>><?= e($dayLabels[$d]) ?></option><?php endforeach; ?>
      </select></span>
    <div class="actions">
      <button type="submit">Apply</button>
      <a class="btn ghost" href="<?= e(url('view.php', array_filter(['generation' => $sel->isPublished ? null : (int) $gen['id'], 'term' => $sel->isPublished ? (int) $sel->term['id'] : null, 'all' => 1]))) ?>">Clear</a>
    </div>
  </form>
</details>
<?php if ($sel->mine): ?><p class="hint no-print"><?= icon('user') ?> Showing your own teaching schedule. <a href="<?= e(url('view.php', ['all' => 1] + array_diff_key($sel->query(), ['lecturer_id' => 1]))) ?>">Show the whole timetable</a></p><?php endif; ?>

<?php if (!$entries): ?>
  <div class="empty"><?= icon('calendar', 'ic big') ?><p>No sessions match these filters.</p></div>
<?php else: ?>

<?php if ($mode === 'list'): ?>
<div class="table-wrap desktop-only"><table>
  <caption class="sr-only">Timetable sessions</caption>
  <thead><tr><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Course</th><th scope="col">Type</th><th scope="col">Hall</th><th scope="col">Lecturer(s)</th><th scope="col">Cohort(s)</th><th scope="col">Students</th></tr></thead>
  <tbody><?php foreach ($entries as $en): ?>
    <tr><td><?= e($dayLabels[$en['day']]) ?></td><td class="nowrap"><?= e(minutes_to_time((int) $en['start_minute']) . '–' . minutes_to_time((int) $en['end_minute'])) ?></td>
      <td><span class="swatch <?= TimetableGrid::colorClass($en) ?>"></span><strong><?= e($en['course_code']) ?></strong> <?= e($en['course_title']) ?></td>
      <td><span class="tag <?= TimetableGrid::colorClass($en) ?>"><?= e(ucfirst($en['session_type'])) ?></span></td><td><?= e($en['hall_name']) ?></td>
      <td><?= e($names($en, 'lecturers', 'lecturer_name')) ?></td><td><?= e($names($en, 'cohorts', 'cohort_name')) ?></td><td><?= (int) $en['attendance'] ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php else: ?>
<div class="cal-wrap desktop-only">
<table class="grid cal<?= count($days) === 1 ? ' single' : '' ?>">
  <caption class="sr-only">Weekly timetable grid; each row is <?= (int) $grid->step ?> minutes</caption>
  <thead><tr><th scope="col" class="time-col"><span class="tz"><?= e(date('T')) ?></span></th>
    <?php foreach ($days as $d): $isToday = $d === $today; ?>
      <th scope="col" colspan="<?= (int) $grid->lanes[$d] ?>">
        <a class="day-chip<?= $isToday ? ' today' : '' ?>" href="<?= e($link(['day' => $d] + $noDay)) ?>" title="Show <?= e($dayLabels[$d]) ?> only">
          <span class="dname"><?= e($d) ?></span>
          <span class="dcount"><?= count($byDay[$d] ?? []) ?></span>
          <?php if ($isToday): ?><span class="dnote">today</span><?php endif; ?>
        </a>
      </th>
    <?php endforeach; ?></tr></thead>
  <tbody>
  <?php foreach ($grid->rows as $ri => $m):
      $isNow = $grid->nowRow === $ri; ?>
    <tr class="<?= $m % 60 === 0 ? 'hour' : 'half' ?><?= $isNow ? ' now nq' . $grid->nowQuarter : '' ?>">
      <th scope="row" class="time-col"><span><?= e(minutes_to_time($m)) ?></span><?php if ($isNow): ?><span class="now-label"><?= e(minutes_to_time((int) $grid->nowMinute)) ?></span><?php endif; ?></th>
    <?php foreach ($days as $d): for ($lane = 0; $lane < $grid->lanes[$d]; $lane++):
        $cell = $grid->cells[$d][$lane][$ri] ?? null;
        if ($cell === 'covered') { continue; }
        if ($cell === null): ?><td class="free<?= $d === $today ? ' today-col' : '' ?><?= $isNow && $d === $today ? ' now-cell' : '' ?>"></td><?php else: $en = $cell['entry']; ?>
        <td rowspan="<?= (int) $cell['span'] ?>" class="session ev <?= TimetableGrid::colorClass($en) ?> t-<?= e($en['session_type']) ?><?= $cell['span'] <= 2 ? ' short' : '' ?>"
            title="<?= e($en['course_code'] . ' ' . $en['course_title'] . ' · ' . short_time((int) $en['start_minute']) . '–' . short_time((int) $en['end_minute']) . ' · ' . $en['hall_name']) ?>">
          <div class="ev-in"><?php View::partial('partials/event_meta', ['en' => $en]); ?></div>
        </td>
    <?php endif; endfor; endforeach; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<div class="agenda mobile-only">
  <?php foreach ($byDay as $d => $list): if (isset($f['day']) && $f['day'] !== $d) { continue; } ?>
    <section class="ag-day<?= $d === $today ? ' today' : '' ?>" aria-label="<?= e($dayLabels[$d]) ?>">
      <h2 class="ag-head"><span><?= e($dayLabels[$d]) ?><?= $d === $today ? ' <span class="pill dark">Today</span>' : '' ?></span><span class="dcount"><?= count($list) ?></span></h2>
      <?php if (!$list): ?><p class="ag-empty">No sessions</p><?php endif; ?>
      <?php foreach ($list as $en): ?>
        <article class="ag-item">
          <div class="ag-time"><strong><?= e(short_time((int) $en['start_minute'])) ?></strong><span><?= e(short_time((int) $en['end_minute'])) ?></span></div>
          <div class="ev ev-card <?= TimetableGrid::colorClass($en) ?>"><?php View::partial('partials/event_meta', ['en' => $en]); ?></div>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php endif; ?>
