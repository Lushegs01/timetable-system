<?php /** @var int $status @var string $message @var ?string $detail */ ?>
<h1><?= $status === 404 ? 'Not found' : ($status === 403 ? 'Access denied' : ($status === 401 ? 'Sign in required' : 'Something went wrong')) ?></h1>
<p class="lead"><?= e($message) ?></p>
<?php if ($status === 401): ?><p><a class="btn" href="<?= e(url('login.php')) ?>">Sign in</a></p><?php endif; ?>
<?php if (!empty($detail)): ?><pre class="debug"><?= e($detail) ?></pre><?php endif; ?>
<p><a href="<?= e(url('index.php')) ?>">Back to the dashboard</a></p>
