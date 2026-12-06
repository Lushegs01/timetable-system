<?php
declare(strict_types=1);

namespace App\Repositories;

final class UserRepository extends TableRepository
{
    protected const TABLE = 'users';
    protected const COLUMNS = ['name', 'email', 'password_hash', 'role', 'lecturer_id', 'is_active', 'password_changed_at', 'created_at', 'updated_at'];
    protected const ORDER = 'name';

    public function listSafe(): array
    {
        return $this->db->all('SELECT u.id, u.name, u.email, u.role, u.is_active, u.last_login_at, u.lecturer_id, l.name AS lecturer_name
            FROM users u LEFT JOIN lecturers l ON l.id = u.lecturer_id ORDER BY u.name');
    }

    public function findByEmail(string $email): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE email = ?', [strtolower($email)]);
    }

    public function activeAdminCount(): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");
    }
}
