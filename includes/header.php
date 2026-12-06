<?php
/** @var ?string $__title */
use App\Auth\Auth;
use App\Auth\Roles;
use App\Support\Config;
use App\Support\Flash;

$page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$user = Auth::user();
$groups = [
    '' => [
        'index.php' => ['Dashboard', 'dashboard.view'],
        'view.php' => ['Timetable', 'timetable.view_published'],
        'generate.php' => ['Generate & publish', 'timetable.generate'],
        'reports.php' => ['Reports', 'reports.view'],
    ],
    'Scheduling data' => [
        'offerings.php' => ['Course offerings', 'data.manage'],
        'courses.php' => ['Courses', 'data.manage'],
        'lecturers.php' => ['Lecturers', 'data.manage'],
        'cohorts.php' => ['Cohorts', 'data.manage'],
        'halls.php' => ['Halls', 'data.manage'],
        'availability.php' => ['Availability', 'data.manage'],
        'departments.php' => ['Departments', 'data.manage'],
    ],
    'Administration' => [
        'terms.php' => ['Academic terms', 'terms.manage'],
        'users.php' => ['Users', 'users.manage'],
        'audit.php' => ['Audit log', 'audit.view'],
    ],
];
$visible = static function (string $perm) use ($user): bool {
    return $user ? Auth::can($perm) : ($perm === 'timetable.view_published' && Config::get('app.public_view'));
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(($__title ? $__title . ' - ' : '') . Config::get('app.name')) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700&family=Source+Sans+3:wght@400;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="shell">
  <aside class="side">
    <div class="brand">
      <span class="brand-name">Lecture Timetable</span>
      <span class="brand-sub">Management System</span>
    </div>
    <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="mainnav">Menu</button>
    <nav id="mainnav" aria-label="Main">
      <?php foreach ($groups as $heading => $links):
          $shown = array_filter($links, static fn($l) => $visible($l[1]));
          if (!$shown) { continue; } ?>
        <?php if ($heading !== ''): ?><span class="nav-heading"><?= e($heading) ?></span><?php endif; ?>
        <?php foreach ($shown as $file => [$label]): ?>
          <a href="<?= e(url($file)) ?>" class="<?= $page === $file ? 'on' : '' ?>"<?= $page === $file ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="account">
      <?php if ($user): ?>
        <span class="who"><?= e($user['name']) ?><small><?= e(Roles::LABELS[$user['role']] ?? $user['role']) ?></small></span>
        <a href="<?= e(url('account.php')) ?>">My account</a>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="linklike">Sign out</button></form>
      <?php else: ?>
        <a href="<?= e(url('login.php')) ?>">Sign in</a>
      <?php endif; ?>
    </div>
  </aside>
  <main id="main">
    <?php foreach (Flash::pull() as $f): ?>
      <div class="flash flash-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
