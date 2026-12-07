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
        'index.php' => ['Dashboard', 'dashboard.view', 'grid', 'teal'],
        'view.php' => ['Timetable', 'timetable.view_published', 'calendar', 'blue'],
        'generate.php' => ['Generate & publish', 'timetable.generate', 'spark', 'orange'],
        'reports.php' => ['Reports', 'reports.view', 'chart', 'violet'],
    ],
    'Scheduling data' => [
        'offerings.php' => ['Course offerings', 'data.manage', 'layers', 'pink'],
        'courses.php' => ['Courses', 'data.manage', 'book', 'blue'],
        'lecturers.php' => ['Lecturers', 'data.manage', 'user', 'violet'],
        'cohorts.php' => ['Cohorts', 'data.manage', 'users', 'teal'],
        'halls.php' => ['Halls', 'data.manage', 'building', 'orange'],
        'availability.php' => ['Availability', 'data.manage', 'clock', 'sky'],
        'departments.php' => ['Departments', 'data.manage', 'org', 'pink'],
    ],
    'Administration' => [
        'terms.php' => ['Academic terms', 'terms.manage', 'term', 'violet'],
        'users.php' => ['Users', 'users.manage', 'shield', 'teal'],
        'audit.php' => ['Audit log', 'audit.view', 'audit', 'orange'],
    ],
];
$visible = static function (string $perm) use ($user): bool {
    return $user ? Auth::can($perm) : ($perm === 'timetable.view_published' && Config::get('app.public_view'));
};
$navGroups = [];
foreach ($groups as $heading => $links) {
    $shown = array_filter($links, static fn($l) => $visible($l[1]));
    if ($shown) {
        $navGroups[$heading] = $shown;
    }
}
// Collapsed sidebar (icon rail only) is remembered in a cookie set by app.js, so it renders without a flash.
$navMin = ($_COOKIE['nav'] ?? '') === 'min';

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
  <meta name="theme-color" content="#ffffff">
  <title><?= e(($__title ? $__title . ' - ' : '') . Config::get('app.name')) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="<?= $bare ? 'bare' : 'app' . ($navMin ? ' nav-min' : '') ?>">
<a class="skip" href="#main">Skip to content</a>
<?php if ($bare): ?>
<main id="main" class="bare-main">
<?php else: ?>
<div class="shell">
  <header class="topbar">
    <a href="#sidebar" class="icon-btn nav-toggle" aria-expanded="false" aria-controls="sidebar"><?= icon('menu') ?><span class="sr-only">Open menu</span></a>
    <a class="brand" href="<?= e(url('index.php')) ?>"><span class="logo"><?= icon('calendar') ?></span><span>Timetable</span></a>
    <?php if ($user): ?><a class="avatar sm" href="<?= e(url('account.php')) ?>" title="My account"><?= e(initials($user['name'])) ?></a><?php endif; ?>
  </header>
  <div class="scrim" data-nav-close hidden></div>

  <nav class="rail" aria-label="Shortcuts">
    <a class="rail-logo" href="<?= e(url('index.php')) ?>" title="<?= e(Config::get('app.name')) ?>"><span class="logo"><?= icon('calendar') ?></span><span class="sr-only"><?= e(Config::get('app.name')) ?></span></a>
    <button type="button" class="rail-expand" data-nav-expand title="Expand sidebar" aria-expanded="<?= $navMin ? 'false' : 'true' ?>"><?= icon('right') ?><span class="sr-only">Expand sidebar</span></button>
    <?php foreach ($navGroups as $heading => $links): ?>
      <span class="rail-letter" aria-hidden="true"><?= e($heading[0]) ?></span>
      <?php foreach ($links as $file => [$label, , $ic, $tone]): ?>
        <a href="<?= e(url($file)) ?>" class="rail-link t-<?= e($tone) ?><?= $page === $file ? ' on' : '' ?>" title="<?= e($label) ?>"<?= $page === $file ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span class="sr-only"><?= e($label) ?></span></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <div class="rail-foot">
      <?php if ($user): ?>
        <a class="avatar" href="<?= e(url('account.php')) ?>" title="<?= e($user['name']) ?>"><?= e(initials($user['name'])) ?></a>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="rail-link" title="Log out"><?= icon('logout') ?><span class="sr-only">Log out</span></button></form>
      <?php endif; ?>
    </div>
  </nav>

  <aside class="side" id="sidebar" aria-label="Sidebar">
    <div class="side-head">
      <a class="brand" href="<?= e(url('index.php')) ?>"><span class="logo"><?= icon('calendar') ?></span><span>Timetable</span></a>
      <button type="button" class="icon-btn collapse" data-nav-collapse title="Collapse sidebar"><?= icon('left') ?><span class="sr-only">Collapse sidebar</span></button>
      <a href="#main" class="icon-btn nav-close" data-nav-close><?= icon('x') ?><span class="sr-only">Close menu</span></a>
    </div>
    <nav aria-label="Main">
      <?php foreach ($navGroups as $heading => $links): ?>
        <div class="side-group">
          <span class="side-title"><?= e($heading) ?></span>
          <?php foreach ($links as $file => [$label, , $ic, $tone]): ?>
            <a href="<?= e(url($file)) ?>" class="nav-link t-<?= e($tone) ?><?= $page === $file ? ' on' : '' ?>"<?= $page === $file ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <?php if ($navTerm): ?>
      <div class="term-card">
        <div class="term-top">
          <span class="side-title">Current term</span>
          <span class="badge <?= $navTerm['status'] === 'active' ? 'good' : 'muted' ?>"><?= e(ucfirst($navTerm['status'])) ?></span>
        </div>
        <strong class="term-name"><?= e($navTerm['name']) ?></strong>
        <span class="term-year"><?= e($navTerm['year_name'] ?? '') ?></span>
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
        <a class="who" href="<?= e(url('account.php')) ?>" title="My account">
          <span class="avatar"><?= e(initials($user['name'])) ?></span>
          <span class="who-text"><strong><?= e($user['name']) ?></strong><small><?= e(Roles::LABELS[$user['role']] ?? $user['role']) ?></small></span>
        </a>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="logout"><?= icon('logout') ?><span>Log out</span></button></form>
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
