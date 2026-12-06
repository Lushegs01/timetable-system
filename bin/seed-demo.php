<?php
declare(strict_types=1);

/**
 * Load a synthetic demo dataset into a NEW academic term. Never deletes or changes
 * existing data, and refuses to run when APP_ENV=production unless --force is given.
 *
 *   php bin/seed-demo.php [--size=small|medium|large] [--seed=42] [--prefix="Demo "]
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database\ProblemImporter;
use App\Scheduling\DatasetGenerator;
use App\Support\Config;
use App\Support\Database;

$o = getopt('', ['size::', 'seed::', 'prefix::', 'force']);
$size = $o['size'] ?? 'small';
if (!isset(DatasetGenerator::SIZES[$size])) {
    fwrite(STDERR, "Unknown size. Use small, medium or large.\n");
    exit(2);
}
if (Config::get('app.env') === 'production' && !isset($o['force'])) {
    fwrite(STDERR, "Refusing to load demo data in production (pass --force if you really mean it).\n");
    exit(1);
}
$seed = (int) ($o['seed'] ?? 42);
$prefix = (string) ($o['prefix'] ?? 'Demo ');
$problem = (new DatasetGenerator($seed))->generate(DatasetGenerator::SIZES[$size]);
$termName = sprintf('Demo %s (seed %d) %s', $size, $seed, gmdate('His'));
$termId = (new ProblemImporter(Database::instance()))->import($problem, 'Demo year', $termName, $prefix);
printf("Created term #%d \"%s\": %d halls, %d lecturers, %d cohorts, %d session requirements (%d weekly sessions).\n",
    $termId, $termName, count($problem->halls), count($problem->lecturers), count($problem->cohorts), count($problem->requirements),
    $problem->requiredSessionCount());
