<?php /** @var array<string,string> $errors */ if (!empty($errors)): ?>
  <div class="flash flash-error" role="alert"><?= icon('alert') ?>
    <div><strong>Please correct the following:</strong>
    <ul><?php foreach ($errors as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul></div>
  </div>
<?php endif; ?>
