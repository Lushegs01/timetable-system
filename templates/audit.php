<?php /** @var array $rows @var int $page @var int $pages @var string $action */ ?>
<h1>Audit log</h1>
<form method="get" action="<?= e(url('audit.php')) ?>" class="filters">
  <label for="au-a">Action starts with</label><input id="au-a" name="action" value="<?= e($action) ?>" placeholder="e.g. timetable." maxlength="64">
  <button type="submit">Filter</button>
</form>
<div class="table-wrap"><table class="compact">
  <thead><tr><th scope="col">When (UTC)</th><th scope="col">User</th><th scope="col">Action</th><th scope="col">Record</th><th scope="col">Details</th><th scope="col">IP</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr><td><?= e($r['created_at']) ?></td><td><?= e($r['user_email'] ?? ($r['user_id'] ? '#' . $r['user_id'] : '-')) ?></td><td><?= e($r['action']) ?></td>
      <td><?= e(($r['entity_type'] ?? '') . ($r['entity_id'] ? ' #' . $r['entity_id'] : '')) ?></td><td><code><?= e($r['details'] ?? '') ?></code></td><td><?= e($r['ip_address'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<p class="pager">Page <?= (int) $page ?> of <?= (int) $pages ?>
  <?php if ($page > 1): ?><a href="<?= e(url('audit.php', ['page' => $page - 1, 'action' => $action])) ?>">Newer</a><?php endif; ?>
  <?php if ($page < $pages): ?><a href="<?= e(url('audit.php', ['page' => $page + 1, 'action' => $action])) ?>">Older</a><?php endif; ?></p>
