<?php
/** @var ?string $__title */
use App\Auth\Auth;
use App\Auth\Roles;
use App\Support\Config;
use App\Support\Flash;
use App\Support\TermContext;

$page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$user = Auth::user();
$bare = $page === 'login.php';
$groups = [
    'Pages' => [
        'index.php' => ['Dashboard', 'dashboard.view', 'grid'],
        'view.php' => ['Timetable', 'timetable.view_published', 'calendar'],
        'generate.php' => ['Generate & publish', 'timetable.generate', 'spark'],
        'reports.php' => ['Reports', 'reports.view', 'chart'],
    ],
    'Scheduling data' => [
        'offerings.php' => ['Course offerings', 'data.manage', 'layers'],
        'courses.php' => ['Courses', 'data.manage', 'book'],
        'lecturers.php' => ['Lecturers', 'data.manage', 'user'],
        'cohorts.php' => ['Cohorts', 'data.manage', 'users'],
        'halls.php' => ['Halls', 'data.manage', 'building'],
        'availability.php' => ['Availability', 'data.manage', 'clock'],
        'departments.php' => ['Departments', 'data.manage', 'org'],
    ],
    'Administration' => [
        'terms.php' => ['Academic terms', 'terms.manage', 'term'],
        'users.php' => ['Users', 'users.manage', 'shield'],
        'audit.php' => ['Audit log', 'audit.view', 'audit'],
    ],
];
$visible = static function (string $perm) use ($user): bool {
    return $user ? Auth::can($perm) : ($perm === 'timetable.view_published' && Config::get('app.public_view'));
};

// Sidebar "current term" card: progress through the term when it has dates.
$navTerm = null;
$termPct = null;
$termWeek = null;
if ($user && !$bare) {
    try {
        $navTerm = TermContext::current();
    } catch (\Throwable) {
        $navTerm = null;
    }
    if ($navTerm && $navTerm['starts_on'] && $navTerm['ends_on']) {
        $s = strtotime($navTerm['starts_on']);
        $en = strtotime($navTerm['ends_on']);
        $now = time();
        if ($s !== false && $en !== false && $en > $s) {
            $termPct = (int) round(100 * min(1, max(0, ($now - $s) / ($en - $s))));
            $weeks = (int) ceil(($en - $s) / 604800);
            $termWeek = [min($weeks, max(1, (int) floor(($now - $s) / 604800) + 1)), $weeks, $now < $s ? 'upcoming' : ($now > $en ? 'ended' : 'running')];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#14141b">
  <title><?= e(($__title ? $__title . ' - ' : '') . Config::get('app.name')) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="<?= $bare ? 'bare' : 'app' ?>">
<a class="skip" href="#main">Skip to content</a>
<?php if ($bare): ?>
<main id="main" class="bare-main">
<?php else: ?>
<div class="shell">
  <header class="topbar">
    <a href="#sidebar" class="icon-btn dark nav-toggle" aria-expanded="false" aria-controls="sidebar"><?= icon('menu') ?><span class="sr-only">Open menu</span></a>
    <a class="brand brand-top" href="<?= e(url('index.php')) ?>"><span class="logo"><?= icon('calendar') ?></span><span>Lecture Timetable</span></a>
    <?php if ($user): ?><a class="avatar sm" href="<?= e(url('account.php')) ?>" title="My account"><?= e(initials($user['name'])) ?></a><?php endif; ?>
  </header>
  <div class="scrim" data-nav-close hidden></div>
  <aside class="side" id="sidebar" aria-label="Sidebar">
    <div class="side-head">
      <a class="brand" href="<?= e(url('index.php')) ?>"><span class="logo"><?= icon('calendar') ?></span><span>Lecture Timetable</span></a>
      <a href="#main" class="icon-btn dark nav-close" data-nav-close><?= icon('x') ?><span class="sr-only">Close menu</span></a>
    </div>
    <nav aria-label="Main">
      <?php foreach ($groups as $heading => $links):
          $shown = array_filter($links, static fn($l) => $visible($l[1]));
          if (!$shown) { continue; } ?>
        <div class="side-card">
          <span class="side-title"><?= e($heading) ?></span>
          <?php foreach ($shown as $file => [$label, , $ic]): ?>
            <a href="<?= e(url($file)) ?>" class="nav-link<?= $page === $file ? ' on' : '' ?>"<?= $page === $file ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span><?php if ($page === $file): ?><?= icon('right', 'ic chev') ?><?php endif; ?></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <?php if ($navTerm): ?>
      <div class="side-card term-card">
        <span class="side-title">Current term</span>
        <strong class="term-name"><?= e($navTerm['name']) ?></strong>
        <span class="term-year"><?= e($navTerm['year_name'] ?? '') ?> &middot; <?= e(ucfirst($navTerm['status'])) ?></span>
        <?php if ($termPct !== null): ?>
          <div class="term-progress">
            <span class="big"><?= $termPct ?><small>%</small></span>
            <span class="muted"><?= $termWeek[2] === 'running' ? 'Week ' . $termWeek[0] . ' of ' . $termWeek[1] : ($termWeek[2] === 'upcoming' ? 'Starts ' . e($navTerm['starts_on']) : 'Ended') ?></span>
          </div>
          <progress max="100" value="<?= $termPct ?>" aria-label="Term progress"><?= $termPct ?>%</progress>
        <?php else: ?>
          <span class="muted small-text"><?= e(str_replace(',', ' · ', $navTerm['teaching_days'])) ?></span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="account">
      <?php if ($user): ?>
        <a class="avatar" href="<?= e(url('account.php')) ?>" title="My account"><?= e(initials($user['name'])) ?></a>
        <span class="who"><strong><?= e($user['name']) ?></strong><small><?= e(Roles::LABELS[$user['role']] ?? $user['role']) ?></small></span>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="icon-btn dark" title="Sign out"><?= icon('logout') ?><span class="sr-only">Sign out</span></button></form>
      <?php else: ?>
        <a class="btn block" href="<?= e(url('login.php')) ?>">Sign in</a>
      <?php endif; ?>
    </div>
  </aside>
  <main id="main" class="panel">
<?php endif; ?>
    <?php foreach (Flash::pull() as $f): ?>
      <div class="flash flash-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= icon($f['type'] === 'error' ? 'alert' : ($f['type'] === 'success' ? 'check' : 'clock')) ?><span><?= e($f['message']) ?></span></div>
    <?php endforeach; ?>
