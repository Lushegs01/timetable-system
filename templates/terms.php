<?php
/** @var array $terms @var array $years @var array $errors @var array $yearErrors @var ?array $old @var ?array $edit */
use App\Scheduling\Days;
use App\Scheduling\QualityScorer;
use App\Scheduling\TermConfig;

$t = static fn(?int $m) => $m === null ? '' : minutes_to_time($m);
if ($old !== null) {
    $v = $old;
} elseif ($edit) {
    $v = ['id' => $edit['id'], 'academic_year_id' => $edit['academic_year_id'], 'name' => $edit['name'], 'starts_on' => $edit['starts_on'],
        'ends_on' => $edit['ends_on'], 'status' => $edit['status'], 'teaching_days' => explode(',', $edit['teaching_days']),
        'day_start' => $t((int) $edit['day_start_minute']), 'day_end' => $t((int) $edit['day_end_minute']), 'slot_minutes' => $edit['slot_minutes'],
        'break_start' => $t($edit['break_start_minute'] === null ? null : (int) $edit['break_start_minute']),
        'break_end' => $t($edit['break_end_minute'] === null ? null : (int) $edit['break_end_minute']),
        'max_course_sessions_per_day' => $edit['max_course_sessions_per_day'], 'max_consecutive_minutes' => $edit['max_consecutive_minutes'],
        'preferred_start' => $t($edit['preferred_start_minute'] === null ? null : (int) $edit['preferred_start_minute']),
        'preferred_end' => $t($edit['preferred_end_minute'] === null ? null : (int) $edit['preferred_end_minute']),
        'weights' => json_decode((string) ($edit['soft_weights'] ?? ''), true) ?: []];
} else {
    $v = ['status' => 'planning', 'teaching_days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'], 'day_start' => '08:00', 'day_end' => '18:00',
        'slot_minutes' => '30', 'break_start' => '13:00', 'break_end' => '14:00', 'max_course_sessions_per_day' => '1',
        'max_consecutive_minutes' => '180', 'preferred_start' => '09:00', 'preferred_end' => '17:00', 'weights' => []];
}
$s = static fn(string $k) => is_scalar($v[$k] ?? null) ? (string) $v[$k] : '';
$editing = $edit !== null || int_param($old ?? [], 'id') !== null;
?>
<h1>Academic terms</h1>
<p class="lead">Each term has its own course offerings, scheduling rules and timetable versions, so periods never overwrite each other.</p>

<div class="cols">
<form method="post" action="<?= e(url('terms.php')) ?>" class="card form-stack">
  <h2>Add academic year</h2>
  <?php \App\Support\View::partial('partials/errors', ['errors' => $yearErrors]); ?>
  <?= csrf_field() ?><input type="hidden" name="action" value="add_year">
  <label for="y-name">Name</label><input id="y-name" name="name" placeholder="2026/2027" maxlength="30" required>
  <label for="y-s">Starts</label><input id="y-s" type="date" name="starts_on">
  <label for="y-e">Ends</label><input id="y-e" type="date" name="ends_on">
  <button type="submit">Add year</button>
</form>
</div>

<?php if ($years): ?>
<form method="post" action="<?= e(url('terms.php')) ?>" class="card form-grid">
  <h2><?= $editing ? 'Edit term' : 'Create term' ?></h2>
  <?php \App\Support\View::partial('partials/errors', ['errors' => $errors]); ?>
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><?php endif; ?>
  <div class="field"><label for="t-y">Academic year</label>
    <select id="t-y" name="academic_year_id" required><?php foreach ($years as $y): ?><option value="<?= (int) $y['id'] ?>" <?= $s('academic_year_id') === (string) $y['id'] ? 'selected' : '' ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="t-n">Term name</label><input id="t-n" name="name" value="<?= e($s('name')) ?>" placeholder="First semester" maxlength="60" required></div>
  <div class="field"><label for="t-st">Status</label>
    <select id="t-st" name="status"><?php foreach (['planning' => 'Planning', 'active' => 'Active', 'archived' => 'Archived'] as $k => $l): ?><option value="<?= $k ?>" <?= $s('status') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="t-so">Starts</label><input id="t-so" type="date" name="starts_on" value="<?= e($s('starts_on')) ?>"></div>
  <div class="field"><label for="t-eo">Ends</label><input id="t-eo" type="date" name="ends_on" value="<?= e($s('ends_on')) ?>"></div>
  <fieldset class="field wide"><legend>Teaching days</legend>
    <?php foreach (Days::ALL as $d): ?><label class="chip"><input type="checkbox" name="teaching_days[]" value="<?= $d ?>" <?= in_array($d, (array) ($v['teaching_days'] ?? []), true) ? 'checked' : '' ?>> <?= $d ?></label><?php endforeach; ?>
  </fieldset>
  <div class="field"><label for="t-ds">Day starts</label><input id="t-ds" type="time" name="day_start" value="<?= e($s('day_start')) ?>" required></div>
  <div class="field"><label for="t-de">Day ends</label><input id="t-de" type="time" name="day_end" value="<?= e($s('day_end')) ?>" required></div>
  <div class="field"><label for="t-sl">Start times every</label>
    <select id="t-sl" name="slot_minutes"><?php foreach ([5, 10, 15, 20, 30, 45, 60] as $m): ?><option value="<?= $m ?>" <?= $s('slot_minutes') === (string) $m ? 'selected' : '' ?>><?= $m ?> minutes</option><?php endforeach; ?></select></div>
  <div class="field"><label for="t-bs">Break from</label><input id="t-bs" type="time" name="break_start" value="<?= e($s('break_start')) ?>"></div>
  <div class="field"><label for="t-be">Break until</label><input id="t-be" type="time" name="break_end" value="<?= e($s('break_end')) ?>"></div>
  <div class="field"><label for="t-mx">Max sessions of one course per day (0 = no limit)</label><input id="t-mx" type="number" min="0" max="20" name="max_course_sessions_per_day" value="<?= e($s('max_course_sessions_per_day')) ?>"></div>
  <div class="field"><label for="t-mc">Max back-to-back teaching (minutes, preference)</label><input id="t-mc" type="number" min="30" max="720" name="max_consecutive_minutes" value="<?= e($s('max_consecutive_minutes')) ?>"></div>
  <div class="field"><label for="t-ps">Preferred period from</label><input id="t-ps" type="time" name="preferred_start" value="<?= e($s('preferred_start')) ?>"></div>
  <div class="field"><label for="t-pe">Preferred period until</label><input id="t-pe" type="time" name="preferred_end" value="<?= e($s('preferred_end')) ?>"></div>
  <details class="wide"><summary>Soft-constraint weights (optional)</summary>
    <p class="hint">Higher weight = the optimiser tries harder to avoid it. Hard constraints are never traded for these. Leave blank for defaults.</p>
    <div class="form-grid">
    <?php foreach (TermConfig::DEFAULT_WEIGHTS as $k => $def): ?>
      <div class="field"><label for="w-<?= e($k) ?>"><?= e(ucfirst(str_replace('_', ' ', $k))) ?> (per <?= e(QualityScorer::UNITS[$k]) ?>)</label>
        <input id="w-<?= e($k) ?>" name="weights[<?= e($k) ?>]" inputmode="decimal" placeholder="<?= e((string) $def) ?>" value="<?= e(is_scalar($v['weights'][$k] ?? null) ? (string) $v['weights'][$k] : '') ?>"></div>
    <?php endforeach; ?>
    </div>
  </details>
  <div class="actions"><button type="submit"><?= $editing ? 'Save term' : 'Create term' ?></button>
    <?php if ($editing): ?><a class="btn ghost" href="<?= e(url('terms.php')) ?>">Cancel</a><?php endif; ?></div>
</form>
<?php else: ?>
  <p class="empty">Add an academic year first.</p>
<?php endif; ?>

<?php if ($terms): ?>
<div class="table-wrap"><table>
  <thead><tr><th scope="col">Term</th><th scope="col">Status</th><th scope="col">Days</th><th scope="col">Hours</th><th scope="col">Grid</th><th scope="col">Published</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
  <tbody>
  <?php foreach ($terms as $r): ?>
    <tr>
      <td><?= e($r['label']) ?></td><td><?= e($r['status']) ?></td><td><?= e(str_replace(',', ', ', $r['teaching_days'])) ?></td>
      <td><?= e(minutes_to_time((int) $r['day_start_minute']) . '-' . minutes_to_time((int) $r['day_end_minute'])) ?><?= $r['break_start_minute'] !== null ? e(' (break ' . minutes_to_time((int) $r['break_start_minute']) . '-' . minutes_to_time((int) $r['break_end_minute']) . ')') : '' ?></td>
      <td><?= (int) $r['slot_minutes'] ?> min</td>
      <td><?= $r['published_generation_id'] ? '#' . (int) $r['published_generation_id'] : '-' ?></td>
      <td class="row-actions"><a class="btn small" href="<?= e(url('terms.php', ['edit' => (int) $r['id']])) ?>">Edit</a>
        <form method="post" action="<?= e(url('terms.php')) ?>" data-confirm="Delete this term?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button type="submit" class="danger small">Delete</button></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
