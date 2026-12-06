<?php
/**
 * @var \App\Controllers\TimetableSelection $sel @var array $entries @var ?\App\Services\TimetableGrid $grid @var array $days
 * @var string $mode @var ?array $fresh @var array $lecturers @var array $cohorts @var array $halls @var array $courses @var array $dayLabels
 */
use App\Services\TimetableGrid;
$f = $sel->filters;
$gen = $sel->generation;
$names = static fn(array $e, string $k, string $n) => implode(', ', array_map(static fn($x) => (string) $x[$n], $e[$k]));
$time = static fn(array $e) => minutes_to_time((int) $e['start_minute']) . '–' . minutes_to_time((int) $e['end_minute']);
$exportQ = $sel->query(isset($_GET['all']) ? ['all' => 1] : []);
?>
<div class="page-head">
  <h1>Timetable</h1>
  <?php if (!isset($_GET['generation'])): \App\Support\View::partial('partials/term_picker', ['term' => $sel->term]); endif; ?>
</div>

<?php if ($gen): ?>
  <p class="meta">
    <?= e($sel->term['label'] ?? '') ?> &middot; version #<?= (int) $gen['id'] ?>
    <?= $sel->isPublished ? '<span class="badge good">Published</span>' : '<span class="badge warn">Draft – not visible to students or lecturers</span>' ?>
    <?php if (!$sel->isPublished && can('timetable.generate')): ?> &middot; <a href="<?= e(url('generate.php', ['id' => (int) $gen['id']])) ?>">Review &amp; publish</a><?php endif; ?>
  </p>
<?php endif; ?>
<?php if ($sel->notice): ?><p class="flash info" role="status"><?= e($sel->notice) ?></p><?php endif; ?>
<?php if ($fresh && $fresh['stale']): ?>
  <p class="flash <?= $fresh['valid_now'] === false ? 'error' : 'info' ?>" role="status">
    <?php if ($fresh['valid_now'] === false): ?>
      Scheduling data has changed and this timetable now has <?= (int) $fresh['report']['summary']['violations'] ?> clash(es) or rule violation(s) with the current data. It should be regenerated.
    <?php else: ?>
      Scheduling data has changed since this timetable was produced, so it may not include the latest changes.
    <?php endif; ?>
  </p>
<?php endif; ?>

<?php if (!$sel->term): ?>
  <p class="empty">No academic term has been set up yet.</p>
<?php elseif (!$gen): ?>
  <p class="empty">No timetable has been published for <?= e($sel->term['label']) ?> yet.
    <?php if (can('timetable.generate')): ?><a href="<?= e(url('generate.php', ['term' => (int) $sel->term['id']])) ?>">Generate one</a>.<?php endif; ?></p>
<?php else: ?>

<form method="get" action="<?= e(url('view.php')) ?>" class="filters no-print" aria-label="Filter timetable">
  <?php if (!$sel->isPublished): ?><input type="hidden" name="generation" value="<?= (int) $gen['id'] ?>"><?php else: ?><input type="hidden" name="term" value="<?= (int) $sel->term['id'] ?>"><?php endif; ?>
  <input type="hidden" name="all" value="1">
  <?php foreach (['lecturer_id' => ['Lecturer', $lecturers], 'cohort_id' => ['Cohort', $cohorts], 'hall_id' => ['Hall', $halls], 'course_id' => ['Course', $courses]] as $k => [$label, $opts]): ?>
    <span class="field"><label for="f-<?= $k ?>"><?= $label ?></label>
      <select id="f-<?= $k ?>" name="<?= $k ?>"><option value="">All</option>
        <?php foreach ($opts as $o): ?><option value="<?= (int) $o['id'] ?>" <?= ($f[$k] ?? null) === (int) $o['id'] ? 'selected' : '' ?>><?= e(isset($o['code']) ? $o['code'] . ' ' . $o['title'] : $o['name']) ?></option><?php endforeach; ?>
      </select></span>
  <?php endforeach; ?>
  <span class="field"><label for="f-day">Day</label>
    <select id="f-day" name="day"><option value="">Whole week</option>
      <?php foreach ($sel->term ? \App\Repositories\TermRepository::config($sel->term)->days : [] as $d): ?><option value="<?= $d ?>" <?= ($f['day'] ?? '') === $d ? 'selected' : '' ?>><?= e($dayLabels[$d]) ?></option><?php endforeach; ?>
    </select></span>
  <span class="field"><label for="f-view">Layout</label>
    <select id="f-view" name="view"><option value="week">Grid</option><option value="list" <?= $mode === 'list' ? 'selected' : '' ?>>List</option></select></span>
  <button type="submit">Apply</button>
  <a class="btn ghost" href="<?= e(url('view.php', array_filter(['generation' => $sel->isPublished ? null : (int) $gen['id'], 'term' => $sel->isPublished ? (int) $sel->term['id'] : null, 'all' => 1]))) ?>">Clear</a>
</form>
<?php if ($sel->mine): ?><p class="hint no-print">Showing your own teaching schedule. <a href="<?= e(url('view.php', ['all' => 1] + array_diff_key($sel->query(), ['lecturer_id' => 1]))) ?>">Show the whole timetable</a></p><?php endif; ?>

<div class="toolbar no-print">
  <span><?= count($entries) ?> session(s)</span>
  <?php if (can('timetable.export')): ?>
    <a class="btn small ghost" href="<?= e(url('export.php', $exportQ + ['format' => 'csv'])) ?>">CSV</a>
    <a class="btn small ghost" href="<?= e(url('export.php', $exportQ + ['format' => 'xlsx'])) ?>">Excel</a>
    <a class="btn small ghost" href="<?= e(url('export.php', $exportQ + ['format' => 'pdf'])) ?>">PDF</a>
  <?php endif; ?>
  <button type="button" class="small ghost" data-print>Print</button>
</div>

<?php if (!$entries): ?>
  <p class="empty">No sessions match these filters.</p>
<?php elseif ($mode === 'list'): ?>
<div class="table-wrap"><table>
  <caption class="sr-only">Timetable sessions</caption>
  <thead><tr><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Course</th><th scope="col">Type</th><th scope="col">Hall</th><th scope="col">Lecturer(s)</th><th scope="col">Cohort(s)</th><th scope="col">Students</th></tr></thead>
  <tbody><?php foreach ($entries as $en): ?>
    <tr><td><?= e($dayLabels[$en['day']]) ?></td><td><?= e($time($en)) ?></td>
      <td><span class="swatch <?= TimetableGrid::colorClass($en) ?>"></span><strong><?= e($en['course_code']) ?></strong> <?= e($en['course_title']) ?></td>
      <td><?= e(ucfirst($en['session_type'])) ?></td><td><?= e($en['hall_name']) ?></td>
      <td><?= e($names($en, 'lecturers', 'lecturer_name')) ?></td><td><?= e($names($en, 'cohorts', 'cohort_name')) ?></td><td><?= (int) $en['attendance'] ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php else: ?>
<div class="table-wrap"><table class="grid">
  <caption class="sr-only">Weekly timetable grid; each row is <?= (int) $grid->step ?> minutes</caption>
  <thead><tr><th scope="col" class="time-col">Time</th>
    <?php foreach ($days as $d): ?><th scope="col" colspan="<?= (int) $grid->lanes[$d] ?>"><?= e($dayLabels[$d]) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
  <?php foreach ($grid->rows as $ri => $m): ?>
    <tr><th scope="row" class="time-col"><?= e(minutes_to_time($m)) ?></th>
    <?php foreach ($days as $d): for ($lane = 0; $lane < $grid->lanes[$d]; $lane++):
        $cell = $grid->cells[$d][$lane][$ri] ?? null;
        if ($cell === 'covered') { continue; }
        if ($cell === null): ?><td class="free"></td><?php else: $en = $cell['entry']; ?>
        <td rowspan="<?= (int) $cell['span'] ?>" class="session <?= TimetableGrid::colorClass($en) ?> t-<?= e($en['session_type']) ?>">
          <strong><?= e($en['course_code']) ?></strong> <span class="stype"><?= e(ucfirst($en['session_type'])) ?></span>
          <span class="when"><?= e($time($en)) ?></span>
          <span><?= e($en['hall_name']) ?></span>
          <span class="who"><?= e($names($en, 'lecturers', 'lecturer_name')) ?></span>
          <span class="who"><?= e($names($en, 'cohorts', 'cohort_name')) ?></span>
        </td>
    <?php endif; endfor; endforeach; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php endif; ?>
