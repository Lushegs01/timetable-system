<?php /** @var ?string $error @var string $email @var string $next */
use App\Support\Config;
$appName = (string) Config::get('app.name');
?>
<div class="auth">
  <section class="auth-hero" aria-hidden="true">
    <span class="brand on-dark"><span class="logo"><?= icon('calendar') ?></span><span><?= e($appName) ?></span></span>

    <div class="hero-copy">
      <span class="eyebrow">Lecture scheduling, simplified</span>
      <p class="hero-title">Clash-free timetables, generated and published in minutes.</p>
    </div>

    <div class="hero-mock">
      <div class="mock-card">
        <div class="mock-head"><strong>This week</strong><span class="mock-pill"><?= icon('check') ?>Published</span></div>
        <div class="art-cal">
          <div class="art-col"><span class="art-day">Mon</span><i class="b c0 h2"></i><i class="b c1 h3"></i><i class="b c3 h1"></i></div>
          <div class="art-col"><span class="art-day">Tue</span><i class="gap"></i><i class="b c6 h3"></i><i class="b c2 h2"></i></div>
          <div class="art-col"><span class="art-day today">Wed</span><i class="b c3 h3"></i><i class="b c4 h2"></i><i class="b c0 h1"></i></div>
          <div class="art-col"><span class="art-day">Thu</span><i class="b c1 h1"></i><i class="b c2 h3"></i><i class="gap"></i><i class="b c6 h2"></i></div>
          <div class="art-col"><span class="art-day">Fri</span><i class="b c2 h2"></i><i class="gap"></i><i class="b c5 h2"></i><i class="b c1 h1"></i></div>
        </div>
      </div>
      <div class="mock-float f1"><span class="mf-ic c1"><?= icon('shield') ?></span><span><strong>0 clashes</strong><small>Hard constraints checked</small></span></div>
      <div class="mock-float f2"><span class="mf-ic c3"><?= icon('spark') ?></span><span><strong>Draft ready</strong><small>Generated in seconds</small></span></div>
    </div>

    <ul class="hero-points">
      <li><?= icon('check') ?>Halls, lecturers and cohorts never double-booked</li>
      <li><?= icon('check') ?>Respects availability and teaching hours</li>
      <li><?= icon('check') ?>Export to PDF, Excel or CSV in one click</li>
    </ul>
  </section>

  <section class="auth-panel">
    <div class="auth-box">
      <span class="brand auth-brand"><span class="logo"><?= icon('calendar') ?></span><span><?= e($appName) ?></span></span>
      <h1>Welcome back</h1>
      <p class="sub">Sign in to manage and view lecture timetables.</p>
      <?php if ($error): ?><div class="flash flash-error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
      <form method="post" action="<?= e(url('login.php')) ?>" class="auth-fields" data-busy="Signing in…">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="field">
          <label for="email">Email address</label>
          <div class="input-ic"><?= icon('mail') ?><input id="email" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus maxlength="190" placeholder="you@university.edu"></div>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="input-ic"><?= icon('lock') ?><input id="password" type="password" name="password" autocomplete="current-password" required maxlength="200" placeholder="Enter your password">
            <button type="button" class="reveal" data-reveal="password" aria-controls="password" aria-pressed="false" title="Show password" hidden><?= icon('eye', 'ic show') ?><?= icon('eye-off', 'ic hide') ?><span class="sr-only">Show password</span></button>
          </div>
        </div>
        <button type="submit" class="block submit">Sign in<?= icon('arrow-right') ?></button>
      </form>
      <?php if (Config::get('app.public_view')): ?>
        <div class="or"><span>or</span></div>
        <a class="btn light block" href="<?= e(url('view.php')) ?>"><?= icon('calendar') ?>View the published timetable</a>
      <?php endif; ?>
      <p class="auth-note"><?= icon('shield') ?><span>Accounts are created by your timetable administrator. Contact them if you need access or a password reset.</span></p>
    </div>
    <p class="auth-foot">&copy; <?= date('Y') ?> <?= e($appName) ?></p>
  </section>
</div>
