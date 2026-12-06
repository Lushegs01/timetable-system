<?php /** @var ?string $error @var string $email @var string $next */ ?>
<div class="login">
  <h1>Sign in</h1>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(url('login.php')) ?>" class="card form-stack">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label for="email">E-mail</label>
    <input id="email" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus maxlength="190">
    <label for="password">Password</label>
    <input id="password" type="password" name="password" autocomplete="current-password" required maxlength="200">
    <button type="submit">Sign in</button>
  </form>
  <?php if (\App\Support\Config::get('app.public_view')): ?>
    <p><a href="<?= e(url('view.php')) ?>">View the published timetable without signing in</a></p>
  <?php endif; ?>
</div>
