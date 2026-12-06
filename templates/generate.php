<?php
/** @var ?array $term @var array $checks @var ?array $counts @var string $token @var array $history @var ?int $publishedId */
use App\Scheduling\Diagnostic;
$errors = array_filter($checks, static fn(Diagnostic $d) => $d->level === Diagnostic::ERROR);
$warnings = array_filter($checks, static fn(Diagnostic $d) => $d->level === Diagnostic::WARNING);
$statusBadge = [
    'running' => 'info', 'succeeded' => 'good', 'infeasible' => 'bad', 'timed_out' => 'warn', 'cancelled' => 'muted', 'failed' => 'bad',
];
?>
<div class="page-head">
  <h1>Generate timetable</h1>
  <?php \App\Support\View::partial('partials/term_picker', ['term' => $term]); ?>
</div>
<?php if (!$term): ?>
  <p class="empty">Create an academic term first (<a href="<?= e(url('terms.php')) ?>">Academic terms</a>).</p>
<?php else: ?>
<ol class="steps" aria-label="Workflow">
  <li class="on">1. Check data</li><li>2. Generate a draft</li><li>3. Review</li><li>4. Publish</li>
</ol>
<section class="card">
  <h2>Readiness for <?= e($term['label']) ?></h2>
  <p><?= (int) $counts['offerings'] ?> course offering(s), <?= (int) $counts['sessions'] ?> weekly session(s) to place, <?= (int) $counts['halls'] ?> active hall(s).</p>
  <?php if (!$checks): ?>
    <p class="ok-line">No problems found in the input data.</p>
  <?php endif; ?>
  <?php if ($errors): ?>
    <h3>These problems make a valid timetable impossible</h3>
    <ul class="diag"><?php foreach ($errors as $d): ?><li class="bad"><strong><?= e($d->code) ?></strong> <?= e($d->message) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if ($warnings): ?>
    <h3>Warnings</h3>
    <ul class="diag"><?php foreach ($warnings as $d): ?><li class="warn"><strong><?= e($d->code) ?></strong> <?= e($d->message) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <form method="post" action="<?= e(url('generate.php')) ?>" class="inline" data-busy="Generating... this can take up to a minute.">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="generate">
    <input type="hidden" name="term_id" value="<?= (int) $term['id'] ?>">
    <input type="hidden" name="request_token" value="<?= e($token) ?>">
    <button type="submit" <?= $errors || !$counts['sessions'] ? 'disabled' : '' ?>>Generate a new draft</button>
    <span class="hint">A draft never replaces the published timetable. You review it first and publish it explicitly.</span>
  </form>
</section>

<h2>Versions</h2>
<?php if (!$history): ?>
  <p class="empty">No timetable has been generated for this term yet.</p>
<?php else: ?>
<div class="table-wrap"><table>
  <thead><tr><th scope="col">Version</th><th scope="col">Started (UTC)</th><th scope="col">Result</th><th scope="col">Validation</th><th scope="col">Sessions</th><th scope="col">Penalty</th><th scope="col">Time</th><th scope="col">By</th></tr></thead>
  <tbody><?php foreach ($history as $g): ?>
    <tr>
      <td><a href="<?= e(url('generate.php', ['id' => (int) $g['id']])) ?>">#<?= (int) $g['id'] ?></a>
        <?php if ($publishedId === (int) $g['id']): ?><span class="badge good">Published</span><?php endif; ?>
        <?= $g['label'] ? '<br><small>' . e($g['label']) . '</small>' : '' ?></td>
      <td><?= e($g['started_at']) ?></td>
      <td><span class="badge <?= $statusBadge[$g['status']] ?? 'muted' ?>"><?= e(str_replace('_', ' ', $g['status'])) ?></span></td>
      <td><?= e($g['validation_status']) ?></td>
      <td><?= (int) $g['scheduled_sessions'] ?> / <?= (int) $g['required_sessions'] ?></td>
      <td><?= $g['quality_penalty'] !== null ? e((string) $g['quality_penalty']) : '-' ?></td>
      <td><?= $g['duration_ms'] ? e(number_format($g['duration_ms'] / 1000, 1)) . ' s' : '-' ?></td>
      <td><?= e($g['created_by_name'] ?? '') ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php if ($publishedId && can('timetable.publish')): ?>
  <form method="post" action="<?= e(url('generate.php')) ?>" data-confirm="Unpublish? Viewers will see no timetable for this term." class="inline">
    <?= csrf_field() ?><input type="hidden" name="action" value="unpublish"><input type="hidden" name="term_id" value="<?= (int) $term['id'] ?>">
    <button type="submit" class="danger">Unpublish current timetable</button>
  </form>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>
