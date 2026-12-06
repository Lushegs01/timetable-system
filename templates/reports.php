<?php /** @var \App\Controllers\TimetableSelection $sel @var ?array $data */
$q = static fn(array $x) => url('reports.php', $sel->query($x)); ?>
<div class="page-head">
  <h1>Reports</h1>
  <?php if (!isset($_GET['generation'])): \App\Support\View::partial('partials/term_picker', ['term' => $sel->term]); endif; ?>
</div>
<?php if (!$data): ?>
  <p class="empty">No timetable available for this term yet.</p>
<?php else: ?>
<p class="meta">Based on version #<?= (int) $sel->generation['id'] ?> (<?= $sel->isPublished ? 'published' : 'draft' ?>).
  Teaching time available per hall: <?= e(number_format($data['teaching_minutes_per_week'] / 60, 1)) ?> hours/week.</p>
<?php if ($sel->notice): ?><p class="flash info"><?= e($sel->notice) ?></p><?php endif; ?>

<section>
  <div class="section-head"><h2>Hall utilisation</h2><a class="btn small ghost" href="<?= e($q(['csv' => 'halls'])) ?>">CSV</a></div>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Hall</th><th scope="col">Type</th><th scope="col">Capacity</th><th scope="col">Sessions</th><th scope="col">Hours/week</th><th scope="col">Utilisation</th><th scope="col">Avg. seat fill</th></tr></thead>
    <tbody><?php foreach ($data['halls'] as $r): ?>
      <tr><td><?= e($r['name']) ?></td><td><?= e($r['room_type']) ?></td><td><?= (int) $r['capacity'] ?></td><td><?= (int) $r['sessions'] ?></td><td><?= e((string) $r['hours']) ?></td>
        <td><meter min="0" max="100" value="<?= e((string) $r['utilisation_pct']) ?>"></meter> <?= e((string) $r['utilisation_pct']) ?>%</td>
        <td><?= $r['avg_seat_fill_pct'] === null ? '-' : e((string) $r['avg_seat_fill_pct']) . '%' ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php foreach (['lecturers' => 'Lecturer workload', 'cohorts' => 'Cohort workload'] as $k => $title): ?>
<section>
  <div class="section-head"><h2><?= $title ?></h2><a class="btn small ghost" href="<?= e($q(['csv' => $k])) ?>">CSV</a></div>
  <?php if (!$data[$k]): ?><p class="empty">None scheduled.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Name</th><?php if ($k === 'cohorts'): ?><th scope="col">Size</th><?php endif; ?><th scope="col">Sessions</th><th scope="col">Hours/week</th><th scope="col">Teaching days</th><th scope="col">Busiest day</th></tr></thead>
    <tbody><?php foreach ($data[$k] as $r): ?>
      <tr><td><?= e($r['name']) ?></td><?php if ($k === 'cohorts'): ?><td><?= (int) $r['size'] ?></td><?php endif; ?><td><?= (int) $r['sessions'] ?></td><td><?= e((string) $r['hours']) ?></td><td><?= (int) $r['teaching_days'] ?></td><td><?= e((string) $r['busiest_day_hours']) ?> h</td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<?php endif; ?>
