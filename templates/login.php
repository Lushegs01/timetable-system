<?php /** @var ?string $error @var string $email @var string $next */ ?>
<div class="auth-wrap">
  <section class="auth-art" aria-hidden="true">
    <span class="brand"><span class="logo"><?= icon('calendar') ?></span><span>Lecture Timetable</span></span>
    <div class="art-cal">
      <div class="art-col"><span class="art-day">Mon</span><i class="b c0 h2"></i><i class="b c1 h3"></i><i class="b c3 h1"></i></div>
      <div class="art-col"><span class="art-day">Tue</span><i class="gap"></i><i class="b c6 h3"></i><i class="b c2 h2"></i></div>
      <div class="art-col"><span class="art-day today">Wed</span><i class="b c3 h3"></i><i class="b c4 h2"></i><i class="b c0 h1"></i></div>
      <div class="art-col"><span class="art-day">Thu</span><i class="b c1 h1"></i><i class="b c2 h3"></i><i class="gap"></i><i class="b c6 h2"></i></div>
    </div>
    <p class="art-text"><strong>Clash-free timetables,</strong><br>generated, checked and published in minutes.</p>
  </section>
  <section class="auth-form">
    <h1>Welcome back</h1>
    <p class="sub">Sign in to manage and view lecture timetables.</p>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
    <form method="post" action="<?= e(url('login.php')) ?>" class="form-stack">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <label for="email">E-mail</label>
      <input id="email" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus maxlength="190" placeholder="you@university.edu">
      <label for="password">Password</label>
      <input id="password" type="password" name="password" autocomplete="current-password" required maxlength="200">
      <button type="submit" class="block">Sign in</button>
    </form>
    <?php if (\App\Support\Config::get('app.public_view')): ?>
      <p class="muted"><a href="<?= e(url('view.php')) ?>">View the published timetable without signing in</a></p>
    <?php endif; ?>
    <p class="muted small-text">Accounts are created by your timetable administrator.</p>
  </section>
</div>
