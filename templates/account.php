<?php /** @var array $errors @var array $user */ ?>
<h1>My account</h1>
<p class="lead"><?= e($user['name']) ?> &middot; <?= e($user['email']) ?> &middot; <?= e(\App\Auth\Roles::LABELS[$user['role']] ?? $user['role']) ?></p>
<?php \App\Support\View::partial('partials/errors', ['errors' => $errors]); ?>
<form method="post" action="<?= e(url('account.php')) ?>" class="card form-stack narrow">
  <h2>Change password</h2>
  <?= csrf_field() ?>
  <label for="cp">Current password</label>
  <input id="cp" type="password" name="current_password" autocomplete="current-password" required>
  <label for="np">New password (at least <?= \App\Services\UserService::MIN_PASSWORD ?> characters)</label>
  <input id="np" type="password" name="new_password" autocomplete="new-password" required minlength="<?= \App\Services\UserService::MIN_PASSWORD ?>">
  <label for="cn">Repeat new password</label>
  <input id="cn" type="password" name="confirm_password" autocomplete="new-password" required>
  <button type="submit">Change password</button>
</form>
