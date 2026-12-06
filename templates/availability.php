<?php
/** @var ?array $term @var array $errors @var ?array $old @var array $blocks @var array $lecturers @var array $cohorts @var array $halls */
use App\Scheduling\Days;
$s = static fn(string $k, string $d = '') => is_string($old[$k] ?? null) ? $old[$k] : $d;
?>
<div class="page-head">
  <h1>Availability</h1>
  <?php \App\Support\View::partial('partials/term_picker', ['term' => $term]); ?>
</div>
<p class="lead"><strong>Unavailable</strong> times are hard constraints: nothing is ever scheduled there.
  <strong>Avoid</strong> times are preferences the optimiser tries to respect.</p>
<?php \App\Support\View::partial('partials/errors', ['errors' => $errors]); ?>
<form method="post" action="<?= e(url('availability.php', ['term' => $term['id'] ?? null])) ?>" class="card form-grid">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <div class="field"><label for="a-type">Applies to</label>
    <select id="a-type" name="resource_type" data-switch="resource">
      <?php foreach (['lecturer' => 'Lecturer', 'cohort' => 'Cohort', 'hall' => 'Hall'] as $k => $l): ?><option value="<?= $k ?>" <?= $s('resource_type', 'lecturer') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></div>
  <?php foreach (['lecturer' => $lecturers, 'cohort' => $cohorts, 'hall' => $halls] as $type => $list): ?>
    <div class="field" data-resource="<?= $type ?>"><label for="a-<?= $type ?>"><?= ucfirst($type) ?></label>
      <select id="a-<?= $type ?>" name="<?= $type ?>_id"><option value="">Choose</option>
        <?php foreach ($list as $x): ?><option value="<?= (int) $x['id'] ?>" <?= $s($type . '_id') === (string) $x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?>
      </select></div>
  <?php endforeach; ?>
  <div class="field"><label for="a-day">Day</label><select id="a-day" name="day"><?php foreach (Days::ALL as $d): ?><option value="<?= $d ?>" <?= $s('day') === $d ? 'selected' : '' ?>><?= e(Days::LABELS[$d]) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="a-s">From</label><input id="a-s" type="time" name="start" value="<?= e($s('start', '08:00')) ?>" required></div>
  <div class="field"><label for="a-e">Until</label><input id="a-e" type="time" name="end" value="<?= e($s('end', '10:00')) ?>" required></div>
  <div class="field"><label for="a-k">Kind</label><select id="a-k" name="kind"><option value="unavailable">Unavailable (hard)</option><option value="avoid" <?= $s('kind') === 'avoid' ? 'selected' : '' ?>>Avoid if possible (preference)</option></select></div>
  <div class="field"><label for="a-t">Term</label><select id="a-t" name="term_id"><option value="">Every term</option><?php if ($term): ?><option value="<?= (int) $term['id'] ?>" <?= $s('term_id') === (string) $term['id'] ? 'selected' : '' ?>>Only <?= e($term['label']) ?></option><?php endif; ?></select></div>
  <div class="field"><label for="a-n">Note</label><input id="a-n" name="note" maxlength="190" value="<?= e($s('note')) ?>"></div>
  <div class="actions"><button type="submit">Add</button></div>
</form>
<?php if (!$blocks): ?>
  <p class="empty">No availability restrictions. Everyone is assumed available throughout the teaching day.</p>
<?php else: ?>
<div class="table-wrap"><table>
  <thead><tr><th scope="col">Who / what</th><th scope="col">When</th><th scope="col">Kind</th><th scope="col">Term</th><th scope="col">Note</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
  <tbody><?php foreach ($blocks as $b): ?>
    <tr>
      <td><?= e($b['lecturer_name'] ? 'Lecturer: ' . $b['lecturer_name'] : ($b['cohort_name'] ? 'Cohort: ' . $b['cohort_name'] : 'Hall: ' . $b['hall_name'])) ?></td>
      <td><?= e($b['day'] . ' ' . minutes_to_time((int) $b['start_minute']) . '-' . minutes_to_time((int) $b['end_minute'])) ?></td>
      <td><?= $b['kind'] === 'unavailable' ? '<span class="badge bad">Unavailable</span>' : '<span class="badge warn">Avoid</span>' ?></td>
      <td><?= e($b['term_name'] ?? 'Every term') ?></td><td><?= e($b['note'] ?? '') ?></td>
      <td><form method="post" action="<?= e(url('availability.php', ['term' => $term['id'] ?? null])) ?>" data-confirm="Remove this entry?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button type="submit" class="danger small">Remove</button></form></td>
    </tr><?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
