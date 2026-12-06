<?php
/** @var array $users @var array $errors @var ?array $old @var ?array $edit @var array $lecturers @var array $roles */
$s = static fn(?array $src, string $k) => is_scalar($src[$k] ?? null) ? (string) $src[$k] : '';
?>
<h1>Users</h1>
<?php \App\Support\View::partial('partials/errors', ['errors' => $errors]); ?>
<?php if ($edit): ?>
<form method="post" action="<?= e(url('users.php')) ?>" class="card form-grid">
  <h2>Edit <?= e($edit['email']) ?></h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
  <div class="field"><label for="u-n">Name</label><input id="u-n" name="name" value="<?= e($edit['name']) ?>" required maxlength="150"></div>
  <div class="field"><label for="u-r">Role</label><select id="u-r" name="role"><?php foreach ($roles as $k => $l): ?><option value="<?= e($k) ?>" <?= $edit['role'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="u-l">Linked lecturer (for "my schedule")</label><select id="u-l" name="lecturer_id"><option value="">None</option><?php foreach ($lecturers as $l): ?><option value="<?= (int) $l['id'] ?>" <?= (string) $edit['lecturer_id'] === (string) $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field check"><input type="hidden" name="is_active" value="0"><input id="u-a" type="checkbox" name="is_active" value="1" <?= (int) $edit['is_active'] ? 'checked' : '' ?>><label for="u-a">Active</label></div>
  <div class="actions"><button type="submit">Save</button><a class="btn ghost" href="<?= e(url('users.php')) ?>">Cancel</a></div>
</form>
<form method="post" action="<?= e(url('users.php')) ?>" class="card inline">
  <?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
  <label for="u-p">New password</label><input id="u-p" type="password" name="password" autocomplete="new-password" minlength="12" required>
  <button type="submit">Reset password</button>
</form>
<?php else: ?>
<form method="post" action="<?= e(url('users.php')) ?>" class="card form-grid">
  <h2>Add user</h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <div class="field"><label for="n-n">Name</label><input id="n-n" name="name" value="<?= e($s($old, 'name')) ?>" required maxlength="150"></div>
  <div class="field"><label for="n-e">E-mail</label><input id="n-e" type="email" name="email" value="<?= e($s($old, 'email')) ?>" required maxlength="190"></div>
  <div class="field"><label for="n-r">Role</label><select id="n-r" name="role"><?php foreach ($roles as $k => $l): ?><option value="<?= e($k) ?>" <?= $s($old, 'role') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="n-l">Linked lecturer</label><select id="n-l" name="lecturer_id"><option value="">None</option><?php foreach ($lecturers as $l): ?><option value="<?= (int) $l['id'] ?>" <?= $s($old, 'lecturer_id') === (string) $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="n-p">Initial password (min. 12 characters)</label><input id="n-p" type="password" name="password" autocomplete="new-password" minlength="12" required></div>
  <div class="actions"><button type="submit">Add user</button></div>
</form>
<?php endif; ?>
<div class="table-wrap"><table>
  <thead><tr><th scope="col">Name</th><th scope="col">E-mail</th><th scope="col">Role</th><th scope="col">Lecturer</th><th scope="col">Status</th><th scope="col">Last sign-in (UTC)</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
  <tbody><?php foreach ($users as $u): ?>
    <tr><td><?= e($u['name']) ?></td><td><?= e($u['email']) ?></td><td><?= e($roles[$u['role']] ?? $u['role']) ?></td><td><?= e($u['lecturer_name'] ?? '') ?></td>
      <td><?= (int) $u['is_active'] ? 'Active' : 'Disabled' ?></td><td><?= e($u['last_login_at'] ?? 'never') ?></td>
      <td><a class="btn small" href="<?= e(url('users.php', ['edit' => (int) $u['id']])) ?>">Edit</a></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
