<?php /** @var ?string $error @var string $email @var string $next */
use App\Support\Config;
$appName = (string) Config::get('app.name');
?>
<div class="auth">
  <section class="auth-hero" aria-hidden="true">
    <span class="auth-mark"><i></i><?= e($appName) ?></span>
    <i class="stripe s1"></i><i class="stripe s2"></i><i class="stripe s3"></i>
    <div class="hero-copy">
      <p class="hero-title">Welcome Back! Let&rsquo;s Keep Your Lectures Running</p>
      <p class="hero-sub">Plan, check and publish clash-free timetables &ndash; for every hall, lecturer and cohort.</p>
    </div>
    <blockquote class="hero-quote">
      <p>Lost time is never found again.</p>
      <cite>Benjamin Franklin</cite>
    </blockquote>
  </section>

  <section class="auth-panel">
    <div class="auth-box">
      <span class="auth-mark auth-brand"><i></i><?= e($appName) ?></span>
      <h1>Sign in to your account</h1>
      <p class="auth-lede">Don&rsquo;t have an account? Ask your timetable administrator.</p>

      <div class="sso">
        <button type="button" class="sso-btn" disabled title="Coming soon">
          <svg class="ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.5a5.5 5.5 0 0 1-2.4 3.6v3h3.9c2.2-2.1 3.5-5.1 3.5-8.7z"/><path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.7-5H1.3v3.1A12 12 0 0 0 12 24z"/><path fill="#FBBC05" d="M5.3 14.3a7.2 7.2 0 0 1 0-4.6V6.6H1.3a12 12 0 0 0 0 10.8z"/><path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4A12 12 0 0 0 1.3 6.6l4 3.1c.9-2.9 3.6-4.9 6.7-4.9z"/></svg>
          Continue with Google<span class="soon">Soon</span>
        </button>
        <button type="button" class="sso-btn" disabled title="Coming soon">
          <svg class="ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.4 12.7c0-2.6 2.1-3.8 2.2-3.9a4.8 4.8 0 0 0-3.8-2c-1.6-.2-3.1.9-3.9.9-.8 0-2-.9-3.4-.9a5 5 0 0 0-4.2 2.6c-1.8 3.1-.5 7.7 1.3 10.2.9 1.2 1.9 2.6 3.2 2.6 1.3-.1 1.8-.8 3.3-.8 1.6 0 2 .8 3.4.8 1.4 0 2.3-1.3 3.1-2.5a11 11 0 0 0 1.4-2.9 4.5 4.5 0 0 1-2.6-4.1zM13.9 5.1A4.6 4.6 0 0 0 15 1.7a4.7 4.7 0 0 0-3 1.6 4.4 4.4 0 0 0-1.1 3.3c1.1 0 2.3-.6 3-1.5z"/></svg>
          Continue with Apple<span class="soon">Soon</span>
        </button>
      </div>
      <div class="or"><span>OR</span></div>

      <?php if ($error): ?><div class="flash flash-error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
      <form method="post" action="<?= e(url('login.php')) ?>" class="auth-fields">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="field">
          <label for="email">Email</label>
          <input id="email" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus maxlength="190">
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="pw">
            <input id="password" type="password" name="password" autocomplete="current-password" required maxlength="200">
            <button type="button" class="reveal" data-reveal="password" aria-controls="password" aria-pressed="false" title="Show password" hidden><?= icon('eye', 'ic show') ?><?= icon('eye-off', 'ic hide') ?><span class="sr-only">Show password</span></button>
          </div>
        </div>
        <p class="forgot">Forgot password? Your administrator can reset it.</p>
        <button type="submit" class="block submit"><span class="label">Sign in</span><span class="spinner" aria-hidden="true"></span></button>
      </form>
      <?php if (Config::get('app.public_view')): ?>
        <p class="auth-alt"><a href="<?= e(url('view.php')) ?>">View the published timetable without signing in</a></p>
      <?php endif; ?>
    </div>
  </section>
</div>
