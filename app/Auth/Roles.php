<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * The single source of truth for who may do what. Every page and every write
 * action checks one of these permissions server-side via Auth::authorize().
 */
final class Roles
{
    public const ADMIN = 'admin';
    public const OFFICER = 'officer';
    public const LECTURER = 'lecturer';
    public const VIEWER = 'viewer';

    public const LABELS = [
        self::ADMIN => 'Administrator',
        self::OFFICER => 'Timetable officer',
        self::LECTURER => 'Lecturer',
        self::VIEWER => 'Student / viewer',
    ];

    /** Permission => roles holding it. */
    private const MATRIX = [
        'dashboard.view'           => [self::ADMIN, self::OFFICER, self::LECTURER, self::VIEWER],
        'timetable.view_published' => [self::ADMIN, self::OFFICER, self::LECTURER, self::VIEWER],
        'timetable.export'         => [self::ADMIN, self::OFFICER, self::LECTURER, self::VIEWER],
        'timetable.view_drafts'    => [self::ADMIN, self::OFFICER],
        'timetable.generate'       => [self::ADMIN, self::OFFICER],
        'timetable.publish'        => [self::ADMIN],
        'data.view'                => [self::ADMIN, self::OFFICER],
        'data.manage'              => [self::ADMIN, self::OFFICER],
        'reports.view'             => [self::ADMIN, self::OFFICER],
        'terms.manage'             => [self::ADMIN],
        'users.manage'             => [self::ADMIN],
        'audit.view'               => [self::ADMIN],
    ];

    public static function all(): array
    {
        return array_keys(self::LABELS);
    }

    public static function isValid(string $role): bool
    {
        return isset(self::LABELS[$role]);
    }

    public static function allows(?string $role, string $permission): bool
    {
        if (!isset(self::MATRIX[$permission])) {
            throw new \InvalidArgumentException("Unknown permission: $permission");
        }
        return $role !== null && in_array($role, self::MATRIX[$permission], true);
    }

    /** @return list<string> */
    public static function permissions(): array
    {
        return array_keys(self::MATRIX);
    }
}
