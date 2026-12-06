<?php
/** @var ?array $term @var array $errors @var ?array $old @var ?array $edit @var array $offerings @var array $courses @var array $lecturers @var array $cohorts @var array $terms */
use App\Repositories\HallRepository;
use App\Repositories\OfferingRepository;

$formErrors = array_filter($errors, fn($k) => !str_starts_with((string) $k, 'req_'), ARRAY_FILTER_USE_KEY);
$v = $old ?? ($edit ? ['id' => $edit['id'], 'course_id' => $edit['course_id'], 'lecturer_ids' => $edit['lecturer_ids'],
    'cohort_ids' => $edit['cohort_ids'], 'notes' => $edit['notes']] : ['session_type' => 'lecture', 'sessions_per_week' => '1', 'duration_minutes' => '60']);
$sel = static fn(string $k, $id) => in_array((string) $id, array_map('strval', (array) ($v[$k] ?? [])), true);
$editing = $edit !== null || int_param($old ?? [], 'id') !== null;
?>
<div class="page-head">
  <h1>Course offerings</h1>
  <?php \App\Support\View::partial('partials/term_picker', ['term' => $term]); ?>
</div>
<?php if (!$term): ?>
  <p class="empty">No academic term exists yet. <?php if (can('terms.manage')): ?><a href="<?= e(url('terms.php')) ?>">Create one</a>.<?php endif; ?></p>
  <?php return; ?>
<?php endif; ?>
<p class="lead">Courses taught in <strong><?= e($term['label']) ?></strong>. All listed lecturers teach each session together; all listed cohorts attend together (a shared class).
  Add separate requirements for labs, tutorials or groups with their own duration, room type, lecturer or cohort.</p>
<?php if (!$courses || !$lecturers || !$cohorts): ?>
  <p class="flash flash-info">Add <?= !$courses ? '<a href="' . e(url('courses.php')) . '">courses</a> ' : '' ?><?= !$lecturers ? '<a href="' . e(url('lecturers.php')) . '">lecturers</a> ' : '' ?><?= !$cohorts ? '<a href="' . e(url('cohorts.php')) . '">cohorts</a> ' : '' ?>first.</p>
<?php endif; ?>

<?php \App\Support\View::partial('partials/errors', ['errors' => $formErrors]); ?>
<form method="post" action="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>" class="card form-grid">
  <h2><?= $editing ? 'Edit offering' : 'Add a course to this term' ?></h2>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) ($v['id'] ?? 0) ?>"><?php endif; ?>
  <div class="field">
    <label for="o-course">Course <span class="req" aria-hidden="true">*</span></label>
    <select id="o-course" name="course_id" required <?= $editing ? 'disabled' : '' ?>>
      <option value="">Choose a course</option>
      <?php foreach ($courses as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (string) ($v['course_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['code'] . ' - ' . $c['title']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="o-lect">Lecturer(s) <span class="req" aria-hidden="true">*</span></label>
    <select id="o-lect" name="lecturer_ids[]" multiple size="5" required>
      <?php foreach ($lecturers as $l): ?><option value="<?= (int) $l['id'] ?>" <?= $sel('lecturer_ids', $l['id']) ? 'selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="o-coh">Cohort(s) attending <span class="req" aria-hidden="true">*</span></label>
    <select id="o-coh" name="cohort_ids[]" multiple size="5" required>
      <?php foreach ($cohorts as $k): ?><option value="<?= (int) $k['id'] ?>" <?= $sel('cohort_ids', $k['id']) ? 'selected' : '' ?>><?= e($k['name'] . ' (' . $k['size'] . ')') ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="o-notes">Notes</label>
    <input id="o-notes" name="notes" maxlength="255" value="<?= e(is_string($v['notes'] ?? null) ? $v['notes'] : '') ?>">
  </div>
  <?php if (!$editing): ?>
    <fieldset class="inline-fields">
      <legend>First session requirement</legend>
      <?php \App\Support\View::partial('partials/requirement_fields', ['prefix' => 'n', 'v' => $v, 'cohorts' => []]); ?>
    </fieldset>
  <?php endif; ?>
  <div class="actions">
    <button type="submit"><?= $editing ? 'Save changes' : 'Add offering' ?></button>
    <?php if ($editing): ?><a class="btn ghost" href="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>">Cancel</a><?php endif; ?>
    <span class="hint">Hold Ctrl (Cmd on Mac) to select several lecturers or cohorts.</span>
  </div>
</form>

<?php if (!$offerings): ?>
  <p class="empty">No courses are offered in this term yet.</p>
  <?php $others = array_filter($terms, fn($t) => (int) $t['id'] !== (int) $term['id']); if ($others): ?>
  <form method="post" action="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>" class="card inline">
    <?= csrf_field() ?><input type="hidden" name="action" value="copy">
    <label for="copy-from">Copy all offerings from</label>
    <select id="copy-from" name="from_term"><?php foreach ($others as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['label']) ?></option><?php endforeach; ?></select>
    <button type="submit">Copy</button>
  </form>
  <?php endif; ?>
<?php endif; ?>

<?php foreach ($offerings as $o):
    $att = array_sum(array_map(fn($k) => (int) $k['size'], $o['cohorts']));
    $reqErrors = [];
    foreach ($errors as $k => $msg) { if (str_starts_with((string) $k, 'req_' . $o['id'] . '.')) { $reqErrors[] = $msg; } } ?>
  <section class="card offering" id="o<?= (int) $o['id'] ?>">
    <header>
      <h2><?= e($o['code']) ?> <small><?= e($o['title']) ?></small></h2>
      <div class="row-actions">
        <a class="btn small" href="<?= e(url('offerings.php', ['term' => (int) $term['id'], 'edit' => (int) $o['id']])) ?>">Edit</a>
        <form method="post" action="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>" data-confirm="Remove <?= e($o['code']) ?> from this term, with all its session requirements?">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
          <button type="submit" class="danger small">Remove</button>
        </form>
      </div>
    </header>
    <p><strong>Lecturers:</strong> <?= e(implode(', ', array_column($o['lecturers'], 'name')) ?: 'none') ?>
       &middot; <strong>Cohorts:</strong> <?= e(implode(', ', array_map(fn($k) => $k['name'] . ' (' . $k['size'] . ')', $o['cohorts'])) ?: 'none') ?>
       &middot; <strong>Attendance:</strong> <?= (int) $att ?></p>
    <?php if ($o['notes']): ?><p class="muted"><?= e($o['notes']) ?></p><?php endif; ?>
    <?php if ($o['requirements']): ?>
      <div class="table-wrap"><table class="compact">
        <thead><tr><th scope="col">Session</th><th scope="col">Per week</th><th scope="col">Duration</th><th scope="col">Room type</th><th scope="col">Taught by / for</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($o['requirements'] as $r): ?>
          <tr>
            <td><?= e(OfferingRepository::SESSION_TYPES[$r['session_type']] ?? $r['session_type']) ?></td>
            <td><?= (int) $r['sessions_per_week'] ?></td>
            <td><?= (int) $r['duration_minutes'] ?> min</td>
            <td><?= e($r['required_room_type'] ? HallRepository::ROOM_TYPES[$r['required_room_type']] : 'Any') ?></td>
            <td><?= e(($r['lecturer_name'] ?? 'all lecturers') . ' / ' . ($r['cohort_name'] ?? 'all cohorts')) ?></td>
            <td><form method="post" action="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>" data-confirm="Remove this session requirement?">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_requirement"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button type="submit" class="danger small">Remove</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php else: ?>
      <p class="warn">No session requirements: this course will not be scheduled.</p>
    <?php endif; ?>
    <?php if ($reqErrors): ?><div class="flash flash-error" role="alert"><?= e(implode(' ', $reqErrors)) ?></div><?php endif; ?>
    <details <?= $reqErrors ? 'open' : '' ?>>
      <summary>Add a session requirement</summary>
      <form method="post" action="<?= e(url('offerings.php', ['term' => (int) $term['id']])) ?>" class="inline-fields">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_requirement"><input type="hidden" name="offering_id" value="<?= (int) $o['id'] ?>">
        <?php \App\Support\View::partial('partials/requirement_fields', ['prefix' => 'r' . $o['id'], 'v' => $reqErrors ? ($old ?? $_POST) : ['session_type' => 'tutorial', 'sessions_per_week' => '1', 'duration_minutes' => '60'],
            'cohorts' => $o['cohorts'], 'lecturers' => $lecturers]); ?>
        <button type="submit">Add</button>
      </form>
    </details>
  </section>
<?php endforeach; ?>
