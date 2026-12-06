<?php
/** @var string $prefix @var array $v @var array $cohorts @var ?array $lecturers */
use App\Repositories\HallRepository;
use App\Repositories\OfferingRepository;
$val = static fn(string $k, string $d = '') => is_string($v[$k] ?? null) ? $v[$k] : $d;
?>
<label for="<?= e($prefix) ?>-type">Type</label>
<select id="<?= e($prefix) ?>-type" name="session_type">
  <?php foreach (OfferingRepository::SESSION_TYPES as $k => $label): ?><option value="<?= e($k) ?>" <?= $val('session_type') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
</select>
<label for="<?= e($prefix) ?>-n">Sessions / week</label>
<input id="<?= e($prefix) ?>-n" type="number" name="sessions_per_week" min="1" max="20" value="<?= e($val('sessions_per_week', '1')) ?>" class="num">
<label for="<?= e($prefix) ?>-d">Minutes each</label>
<input id="<?= e($prefix) ?>-d" type="number" name="duration_minutes" min="5" max="720" step="5" value="<?= e($val('duration_minutes', '60')) ?>" class="num">
<label for="<?= e($prefix) ?>-rt">Room type</label>
<select id="<?= e($prefix) ?>-rt" name="required_room_type">
  <option value="">Any room</option>
  <?php foreach (HallRepository::ROOM_TYPES as $k => $label): ?><option value="<?= e($k) ?>" <?= $val('required_room_type') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
</select>
<?php if (!empty($lecturers)): ?>
  <label for="<?= e($prefix) ?>-l">Only lecturer</label>
  <select id="<?= e($prefix) ?>-l" name="lecturer_id"><option value="">All of the offering's</option>
    <?php foreach ($lecturers as $l): ?><option value="<?= (int) $l['id'] ?>" <?= $val('lecturer_id') === (string) $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
  </select>
<?php endif; ?>
<?php if (!empty($cohorts)): ?>
  <label for="<?= e($prefix) ?>-c">Only cohort</label>
  <select id="<?= e($prefix) ?>-c" name="cohort_id"><option value="">All of the offering's</option>
    <?php foreach ($cohorts as $k): ?><option value="<?= (int) $k['id'] ?>" <?= $val('cohort_id') === (string) $k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?>
  </select>
<?php endif; ?>
