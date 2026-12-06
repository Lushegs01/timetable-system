<?php
/** @var array $def @var list<array> $rows @var array $values @var array $errors @var bool $editing @var ?int $editId */
$fieldValue = static function (array $f) use ($values) {
    $v = $values[$f['name']] ?? '';
    return is_array($v) ? '' : (string) $v;
};
?>
<h1><?= e($def['title']) ?></h1>
<?php if (!empty($def['intro'])): ?><p class="lead"><?= e($def['intro']) ?></p><?php endif; ?>
<?php \App\Support\View::partial('partials/errors', ['errors' => $errors]); ?>

<form method="post" action="<?= e(url($def['file'])) ?>" class="card form-grid" novalidate>
  <h2><?= $editing ? 'Edit ' . e($def['singular']) : 'Add ' . e($def['singular']) ?></h2>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editId ?>"><?php endif; ?>
  <?php foreach ($def['fields'] as $f):
      $id = 'f-' . $f['name']; $err = $errors[$f['name']] ?? null; $type = $f['type'] ?? 'text'; ?>
    <div class="field<?= $err ? ' has-error' : '' ?><?= $type === 'checkbox' ? ' check' : '' ?>">
      <?php if ($type === 'checkbox'): ?>
        <input type="hidden" name="<?= e($f['name']) ?>" value="0">
        <input type="checkbox" id="<?= e($id) ?>" name="<?= e($f['name']) ?>" value="1" <?= in_array($fieldValue($f), ['1', 'on', 'true'], true) ? 'checked' : '' ?>>
        <label for="<?= e($id) ?>"><?= e($f['label']) ?></label>
      <?php else: ?>
        <label for="<?= e($id) ?>"><?= e($f['label']) ?><?= !empty($f['required']) ? ' <span class="req" aria-hidden="true">*</span>' : '' ?></label>
        <?php if ($type === 'select'): ?>
          <select id="<?= e($id) ?>" name="<?= e($f['name']) ?>" <?= !empty($f['required']) ? 'required' : '' ?><?= $err ? ' aria-invalid="true" aria-describedby="' . e($id) . '-err"' : '' ?>>
            <?php if (empty($f['required'])): ?><option value="">-</option><?php endif; ?>
            <?php foreach ($f['options'] as $val => $label): ?>
              <option value="<?= e($val) ?>" <?= (string) $val === $fieldValue($f) ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <input id="<?= e($id) ?>" type="<?= e($type) ?>" name="<?= e($f['name']) ?>" value="<?= e($fieldValue($f)) ?>"
            <?= !empty($f['required']) ? 'required' : '' ?> <?= isset($f['max']) ? 'maxlength="' . (int) $f['max'] . '"' : '' ?>
            <?php foreach ($f['attrs'] ?? [] as $a => $v): ?><?= e($a) ?>="<?= e($v) ?>" <?php endforeach; ?>
            <?= $err ? 'aria-invalid="true" aria-describedby="' . e($id) . '-err"' : '' ?>>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($err): ?><span class="field-error" id="<?= e($id) ?>-err"><?= e($err) ?></span><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <div class="actions">
    <button type="submit"><?= $editing ? 'Save changes' : 'Add ' . e($def['singular']) ?></button>
    <?php if ($editing): ?><a class="btn ghost" href="<?= e(url($def['file'])) ?>">Cancel</a><?php endif; ?>
  </div>
</form>

<?php if (!$rows): ?>
  <p class="empty">No <?= e(strtolower($def['title'])) ?> yet. Use the form above to add the first one.</p>
<?php else: ?>
<div class="table-wrap">
<table>
  <caption class="sr-only"><?= e($def['title']) ?></caption>
  <thead><tr><?php foreach ($def['columns'] as $c): ?><th scope="col"><?= e($c['label']) ?></th><?php endforeach; ?><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <?php foreach ($def['columns'] as $c): ?><td><?= e(($c['value'])($r)) ?></td><?php endforeach; ?>
      <td class="row-actions">
        <a class="btn small" href="<?= e(url($def['file'], ['edit' => (int) $r['id']])) ?>">Edit</a>
        <form method="post" action="<?= e(url($def['file'])) ?>" data-confirm="Delete this <?= e($def['singular']) ?>? This cannot be undone.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button type="submit" class="danger small">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
