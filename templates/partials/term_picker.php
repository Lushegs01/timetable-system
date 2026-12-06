<?php
/** @var ?array $term */
use App\Support\TermContext;
$terms = TermContext::all();
$self = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
?>
<form method="get" action="<?= e(url($self)) ?>" class="term-picker">
  <label for="term-select">Academic term</label>
  <select id="term-select" name="term" data-autosubmit>
    <?php if (!$terms): ?><option value="">No terms yet</option><?php endif; ?>
    <?php foreach ($terms as $t): ?>
      <option value="<?= (int) $t['id'] ?>" <?= $term && (int) $term['id'] === (int) $t['id'] ? 'selected' : '' ?>>
        <?= e($t['label']) ?><?= $t['status'] !== 'active' ? ' (' . e($t['status']) . ')' : '' ?>
      </option>
    <?php endforeach; ?>
  </select>
  <noscript><button type="submit">Switch</button></noscript>
</form>
