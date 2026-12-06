<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\CohortRepository;
use App\Repositories\CourseRepository;
use App\Repositories\DepartmentRepository;
use App\Repositories\HallRepository;
use App\Repositories\LecturerRepository;
use App\Services\CohortService;
use App\Services\CourseService;
use App\Services\DepartmentService;
use App\Services\HallService;
use App\Services\LecturerService;
use App\Support\Database;

/** Declarations of the reference-data CRUD pages. */
final class ReferenceDataPages
{
    private static function departments(Database $db): array
    {
        $out = [];
        foreach ((new DepartmentRepository($db))->all() as $d) {
            $out[$d['id']] = $d['code'] . ' - ' . $d['name'];
        }
        return $out;
    }

    public static function lecturers(): CrudController
    {
        $db = Database::instance();
        $repo = new LecturerRepository($db);
        return new CrudController([
            'file' => 'lecturers.php', 'title' => 'Lecturers', 'singular' => 'lecturer',
            'service' => new LecturerService($db), 'repo' => $repo, 'rows' => fn() => $repo->listWithDepartment(),
            'fields' => [
                ['name' => 'name', 'label' => 'Full name', 'required' => true, 'max' => 150],
                ['name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'max' => 190],
                ['name' => 'staff_number', 'label' => 'Staff number', 'max' => 30],
                ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'options' => self::departments($db)],
            ],
            'columns' => [
                ['label' => 'Name', 'value' => fn($r) => $r['name']],
                ['label' => 'E-mail', 'value' => fn($r) => $r['email'] ?? ''],
                ['label' => 'Staff no.', 'value' => fn($r) => $r['staff_number'] ?? ''],
                ['label' => 'Department', 'value' => fn($r) => $r['department_code'] ?? ''],
            ],
        ]);
    }

    public static function cohorts(): CrudController
    {
        $db = Database::instance();
        $repo = new CohortRepository($db);
        return new CrudController([
            'file' => 'cohorts.php', 'title' => 'Student cohorts', 'singular' => 'cohort',
            'intro' => 'A cohort is a group of students who attend the same classes. Courses shared by several cohorts are taught to all of them together.',
            'service' => new CohortService($db), 'repo' => $repo, 'rows' => fn() => $repo->listWithDepartment(),
            'fields' => [
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 100, 'attrs' => ['placeholder' => 'e.g. CS Year 2']],
                ['name' => 'size', 'label' => 'Number of students', 'type' => 'number', 'required' => true, 'attrs' => ['min' => 1, 'max' => 100000]],
                ['name' => 'programme', 'label' => 'Programme', 'max' => 150],
                ['name' => 'level', 'label' => 'Level', 'max' => 30],
                ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'options' => self::departments($db)],
            ],
            'columns' => [
                ['label' => 'Name', 'value' => fn($r) => $r['name']],
                ['label' => 'Students', 'value' => fn($r) => (string) $r['size']],
                ['label' => 'Programme', 'value' => fn($r) => trim(($r['programme'] ?? '') . ' ' . ($r['level'] ?? ''))],
                ['label' => 'Department', 'value' => fn($r) => $r['department_code'] ?? ''],
            ],
        ]);
    }

    public static function halls(): CrudController
    {
        $db = Database::instance();
        $repo = new HallRepository($db);
        return new CrudController([
            'file' => 'halls.php', 'title' => 'Lecture halls and rooms', 'singular' => 'hall',
            'service' => new HallService($db), 'repo' => $repo, 'rows' => fn() => $repo->all(),
            'fields' => [
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 100],
                ['name' => 'capacity', 'label' => 'Seats', 'type' => 'number', 'required' => true, 'attrs' => ['min' => 1, 'max' => 100000]],
                ['name' => 'room_type', 'label' => 'Room type', 'type' => 'select', 'required' => true, 'options' => HallRepository::ROOM_TYPES, 'default' => 'lecture_hall'],
                ['name' => 'campus', 'label' => 'Campus / building', 'max' => 60],
                ['name' => 'is_active', 'label' => 'Available for scheduling', 'type' => 'checkbox', 'default' => '1'],
            ],
            'columns' => [
                ['label' => 'Name', 'value' => fn($r) => $r['name']],
                ['label' => 'Seats', 'value' => fn($r) => (string) $r['capacity']],
                ['label' => 'Type', 'value' => fn($r) => HallRepository::ROOM_TYPES[$r['room_type']] ?? $r['room_type']],
                ['label' => 'Campus', 'value' => fn($r) => $r['campus'] ?? ''],
                ['label' => 'Status', 'value' => fn($r) => (int) $r['is_active'] ? 'Active' : 'Inactive'],
            ],
        ]);
    }

    public static function departmentsPage(): CrudController
    {
        $db = Database::instance();
        $repo = new DepartmentRepository($db);
        return new CrudController([
            'file' => 'departments.php', 'title' => 'Departments', 'singular' => 'department',
            'service' => new DepartmentService($db), 'repo' => $repo, 'rows' => fn() => $repo->all(),
            'fields' => [
                ['name' => 'code', 'label' => 'Code', 'required' => true, 'max' => 20],
                ['name' => 'name', 'label' => 'Name', 'required' => true, 'max' => 150],
                ['name' => 'faculty', 'label' => 'Faculty', 'max' => 150],
            ],
            'columns' => [
                ['label' => 'Code', 'value' => fn($r) => $r['code']],
                ['label' => 'Name', 'value' => fn($r) => $r['name']],
                ['label' => 'Faculty', 'value' => fn($r) => $r['faculty'] ?? ''],
            ],
        ]);
    }

    public static function courses(): CrudController
    {
        $db = Database::instance();
        $repo = new CourseRepository($db);
        return new CrudController([
            'file' => 'courses.php', 'title' => 'Course catalogue', 'singular' => 'course',
            'intro' => 'Courses are defined once. Who teaches them, which cohorts attend and how many sessions they need is set per term on the Course offerings page.',
            'service' => new CourseService($db), 'repo' => $repo, 'rows' => fn() => $repo->listWithStats(),
            'fields' => [
                ['name' => 'code', 'label' => 'Code', 'required' => true, 'max' => 20, 'attrs' => ['placeholder' => 'e.g. CS101']],
                ['name' => 'title', 'label' => 'Title', 'required' => true, 'max' => 150],
                ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'options' => self::departments($db)],
            ],
            'columns' => [
                ['label' => 'Code', 'value' => fn($r) => $r['code']],
                ['label' => 'Title', 'value' => fn($r) => $r['title']],
                ['label' => 'Department', 'value' => fn($r) => $r['department_code'] ?? ''],
                ['label' => 'Offered in', 'value' => fn($r) => $r['offerings'] . ' term(s)'],
            ],
        ]);
    }
}
