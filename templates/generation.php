<?php
/** @var array $gen @var ?array $term @var ?array $fresh @var ?array $diagnostics @var ?array $report @var ?array $quality @var ?array $config @var bool $isPublished */
use App\Scheduling\QualityScorer;
$id = (int) $gen['id'];
$labels = ['running' => 'Running', 'succeeded' => 'Generated', 'infeasible' => 'Impossible with current data', 'timed_out' => 'Stopped by time/search limit',
    'cancelled' => 'Cancelled', 'failed' => 'Failed'];
$badge = ['running' => 'info', 'succeeded' => 'good', 'infeasible' => 'bad', 'timed_out' => 'warn', 'cancelled' => 'muted', 'failed' => 'bad'];
?>
<p class="crumb"><a href="<?= e(url('generate.php', ['term' => (int) $gen['term_id']])) ?>">&larr; All versions<?= $term ? ' of ' . e($term['label']) : '' ?></a></p>
<h1>Timetable version #<?= $id ?> <span class="badge <?= $badge[$gen['status']] ?? 'muted' ?>"><?= e($labels[$gen['status']] ?? $gen['status']) ?></span>
  <?php if ($isPublished): ?><span class="badge good">Published</span><?php endif; ?></h1>

<?php if ($gen['status'] === 'running'): ?>
  <div class="card"><p>This run is in progress (started <?= e($gen['started_at']) ?> UTC). Refresh to see the outcome.</p>
    <form method="post" action="<?= e(url('generate.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $id ?>"><button type="submit" class="danger">Cancel run</button></form></div>
<?php endif; ?>

<?php if ($gen['error_message']): ?><p class="flash <?= $gen['status'] === 'timed_out' ? 'info' : 'error' ?>"><?= e($gen['error_message']) ?></p><?php endif; ?>

<?php if ($fresh && $fresh['stale']): ?>
  <div class="flash <?= $fresh['valid_now'] ? 'info' : 'error' ?>" role="status">
    <strong>The scheduling data changed after this version was <?= $gen['validated_fingerprint'] ? 'validated' : 'generated' ?>.</strong>
    <?php if ($fresh['valid_now']): ?>It still satisfies every hard constraint with the current data, but it does not include the changes (e.g. new or edited offerings).
    <?php else: ?>It now violates <?= (int) ($fresh['report']['summary']['violations'] ?? 0) ?> hard constraint(s) and cannot be published. Generate a new version.<?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($gen['status'] === 'succeeded'): ?>
<ol class="steps" aria-label="Workflow"><li>1. Check data</li><li>2. Generate a draft</li><li class="on">3. Review</li><li class="<?= $isPublished ? 'on' : '' ?>">4. Publish</li></ol>
<div class="actions card">
  <a class="btn" href="<?= e(url('view.php', ['generation' => $id])) ?>">Review timetable</a>
  <a class="btn ghost" href="<?= e(url('export.php', ['generation' => $id, 'format' => 'csv'])) ?>">CSV</a>
  <a class="btn ghost" href="<?= e(url('export.php', ['generation' => $id, 'format' => 'xlsx'])) ?>">Excel</a>
  <a class="btn ghost" href="<?= e(url('export.php', ['generation' => $id, 'format' => 'pdf'])) ?>">PDF</a>
  <form method="post" action="<?= e(url('generate.php')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="revalidate"><input type="hidden" name="id" value="<?= $id ?>"><button type="submit" class="btn ghost">Re-validate now</button></form>
  <?php if (can('timetable.publish') && !$isPublished): ?>
    <form method="post" action="<?= e(url('generate.php')) ?>" class="inline" data-confirm="Publish version #<?= $id ?>? It replaces the currently published timetable for this term."><?= csrf_field() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?= $id ?>"><button type="submit">Publish this version</button></form>
  <?php elseif (!can('timetable.publish')): ?>
    <span class="hint">An administrator publishes timetables.</span>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="cols">
<section class="card">
  <h2>Run</h2>
  <dl class="kv">
    <dt>Sessions placed</dt><dd><?= (int) $gen['scheduled_sessions'] ?> of <?= (int) $gen['required_sessions'] ?></dd>
    <dt>Started / finished (UTC)</dt><dd><?= e($gen['started_at']) ?> / <?= e($gen['finished_at'] ?? '-') ?></dd>
    <dt>Duration</dt><dd><?= e(number_format(((int) $gen['duration_ms']) / 1000, 2)) ?> s</dd>
    <dt>Search nodes</dt><dd><?= e(number_format((int) $gen['search_nodes'])) ?></dd>
    <dt>Peak memory</dt><dd><?= e(number_format(((int) $gen['peak_memory_kb']) / 1024, 1)) ?> MB</dd>
    <?php if ($config): ?><dt>Limits</dt><dd><?= e(sprintf('%s s search, %s nodes, %s s improvement', $config['time_limit_seconds'] ?? '?', number_format((int) ($config['node_limit'] ?? 0)), $config['improvement_seconds'] ?? '?')) ?></dd><?php endif; ?>
    <dt>Validation</dt><dd><?= e($gen['validation_status']) ?><?= $gen['validated_at'] ? ' at ' . e($gen['validated_at']) . ' UTC' : '' ?></dd>
  </dl>
</section>

<?php if ($quality): ?>
<section class="card">
  <h2>Quality (soft constraints)</h2>
  <p>Total penalty <strong><?= e((string) $quality['penalty']) ?></strong> (lower is better; 0 = every preference met).</p>
  <table class="compact"><thead><tr><th scope="col">Preference</th><th scope="col">Amount</th><th scope="col">Weight</th><th scope="col">Penalty</th></tr></thead><tbody>
  <?php foreach ($quality['breakdown'] ?? [] as $k => $b): ?>
    <tr><td><?= e(ucfirst(str_replace('_', ' ', $k))) ?></td><td><?= e(rtrim(rtrim(number_format((float) $b['raw'], 2), '0'), '.')) ?> <?= e(QualityScorer::UNITS[$k] ?? '') ?></td><td><?= e((string) $b['weight']) ?></td><td><?= e((string) round((float) $b['weighted'], 2)) ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php if (!empty($quality['improvement'])): ?><p class="hint">Local improvement: penalty <?= e((string) ($quality['improvement']['penalty_before'] ?? '')) ?> &rarr; <?= e((string) ($quality['improvement']['penalty_after'] ?? '')) ?> (<?= (int) ($quality['improvement']['moves'] ?? 0) ?> moves).</p><?php endif; ?>
</section>
<?php endif; ?>
</div>

<?php if ($diagnostics && ($diagnostics['kind'] ?? '') !== 'success'): ?>
<section class="card">
  <h2>Why no timetable was produced</h2>
  <?php if (!empty($diagnostics['proof'])): ?>
    <p><strong>Proven:</strong> no assignment can satisfy every hard constraint with the current data.</p>
  <?php else: ?>
    <p><strong>Not proven impossible.</strong> The search stopped<?= !empty($diagnostics['budget_reason']) ? ' (' . e($diagnostics['budget_reason']) . ')' : '' ?> before it found a timetable or exhausted every option.
      A larger time limit, fewer restrictions, or more halls may let it succeed.</p>
  <?php endif; ?>
  <?php if (!empty($diagnostics['items'])): ?>
    <ul class="diag"><?php foreach ($diagnostics['items'] as $d): ?><li class="bad"><strong><?= e($d['code']) ?></strong> <?= e($d['message']) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if (!empty($diagnostics['unplaced'])): ?>
    <h3>Sessions that could not be placed in the best partial attempt (<?= (int) $diagnostics['unplaced_total'] ?>)</h3>
    <ul class="diag"><?php foreach ($diagnostics['unplaced'] as $u): ?>
      <li class="warn"><strong><?= e((string) ($u['course'] ?? '')) ?></strong> <?= e((string) ($u['session_type'] ?? '')) ?> session <?= (int) ($u['session_index'] ?? 0) + 1 ?>:
        <?= (int) ($u['static_positions'] ?? 0) ?> possible start/hall combination(s) before conflicts<?php
        $why = [];
        foreach (($u['blocked_by'] ?? []) as $k => $n) { $why[] = str_replace('_', ' ', (string) $k) . ' (' . (int) $n . ')'; }
        foreach (($u['blocking_resources'] ?? []) as $k => $names) { if ($names) { $why[] = $k . ': ' . implode(', ', array_slice(array_map('strval', $names), 0, 5)); } }
        ?><?= $why ? '; blocked by ' . e(implode('; ', $why)) : '' ?>.</li>
    <?php endforeach; ?></ul>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($report): ?>
<section class="card">
  <h2>Independent validation report</h2>
  <p><?= $report['valid'] ? '<span class="badge good">Valid</span> No hard-constraint violations.' : '<span class="badge bad">Invalid</span> ' . (int) $report['summary']['violations'] . ' hard-constraint violation(s).' ?>
    <?= (int) ($report['summary']['warnings'] ?? 0) ?> warning(s).</p>
  <?php if ($report['hard_constraint_violations']): ?>
    <ul class="diag"><?php foreach (array_slice($report['hard_constraint_violations'], 0, 100) as $v): ?><li class="bad"><strong><?= e($v['type']) ?></strong> <?= e($v['message']) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if ($report['warnings']): ?>
    <details><summary>Warnings</summary><ul class="diag"><?php foreach (array_slice($report['warnings'], 0, 100) as $v): ?><li class="warn"><strong><?= e($v['type']) ?></strong> <?= e($v['message']) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
</section>
<?php endif; ?>
