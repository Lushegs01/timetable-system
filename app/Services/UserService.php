<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Roles;
use App\Repositories\UserRepository;
use App\Support\Database;
use App\Support\DomainException;
use App\Validation\ValidationException;
use App\Validation\Validator;
use PDOException;

final class UserService
{
    public const MIN_PASSWORD = 12;

    private UserRepository $repo;

    public function __construct(private Database $db)
    {
        $this->repo = new UserRepository($db);
    }

    public static function passwordProblem(string $password, string $email = ''): ?string
    {
        if (strlen($password) < self::MIN_PASSWORD) {
            return 'Password must be at least ' . self::MIN_PASSWORD . ' characters.';
        }
        if (strlen($password) > 72) {
            return 'Password must be at most 72 bytes.'; // bcrypt ignores anything longer
        }
        if (count(array_unique(str_split($password))) < 5) {
            return 'Password is too repetitive.';
        }
        if ($email !== '' && stripos($password, strtok($email, '@') ?: $email) !== false) {
            return 'Password must not contain your e-mail name.';
        }
        return null;
    }

    public function create(array $input, ?int $actorId): int
    {
        $d = Validator::validate($input, ['name' => 'required|string:150', 'email' => 'required|email',
            'role' => 'required|in:' . implode(',', Roles::all()), 'lecturer_id' => 'nullable|int:1', 'password' => 'required|string:200']);
        if ($p = self::passwordProblem((string) $input['password'], $d['email'])) {
            throw new ValidationException(['password' => $p]);
        }
        $this->checkLecturer($d['lecturer_id']);
        $now = gmdate('Y-m-d H:i:s');
        try {
            $id = $this->repo->insert(['name' => $d['name'], 'email' => $d['email'], 'role' => $d['role'],
                'lecturer_id' => $d['lecturer_id'], 'password_hash' => password_hash((string) $input['password'], PASSWORD_DEFAULT),
                'is_active' => 1, 'password_changed_at' => gmdate('Y-m-d H:i:s.') . sprintf('%06d', random_int(0, 999999)),
                'created_at' => $now, 'updated_at' => $now]);
        } catch (PDOException $e) {
            if (Database::isDuplicateKey($e)) {
                throw new ValidationException(['email' => 'A user with this e-mail already exists.']);
            }
            throw $e;
        }
        AuditLogger::record($this->db, $actorId, 'user.create', 'user', $id, ['role' => $d['role']]);
        return $id;
    }

    public function update(int $id, array $input, int $actorId): void
    {
        $user = $this->repo->find($id) ?? throw new DomainException('User not found.');
        $d = Validator::validate($input, ['name' => 'required|string:150', 'role' => 'required|in:' . implode(',', Roles::all()),
            'lecturer_id' => 'nullable|int:1', 'is_active' => 'bool']);
        $this->checkLecturer($d['lecturer_id']);
        $losingAdmin = $user['role'] === Roles::ADMIN && (int) $user['is_active'] === 1 && ($d['role'] !== Roles::ADMIN || !$d['is_active']);
        if ($losingAdmin && $this->repo->activeAdminCount() <= 1) {
            throw new DomainException('This is the last active administrator; it cannot be demoted or deactivated.');
        }
        if ($id === $actorId && !$d['is_active']) {
            throw new DomainException('You cannot deactivate your own account.');
        }
        $this->repo->update($id, ['name' => $d['name'], 'role' => $d['role'], 'lecturer_id' => $d['lecturer_id'],
            'is_active' => $d['is_active'] ? 1 : 0, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        AuditLogger::record($this->db, $actorId, 'user.update', 'user', $id, ['role' => $d['role'], 'active' => $d['is_active']]);
    }

    /** Changing the password invalidates every existing session of that user. */
    public function setPassword(int $id, string $password, ?int $actorId): void
    {
        $user = $this->repo->find($id) ?? throw new DomainException('User not found.');
        if ($p = self::passwordProblem($password, (string) $user['email'])) {
            throw new ValidationException(['password' => $p]);
        }
        $this->repo->update($id, ['password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'password_changed_at' => gmdate('Y-m-d H:i:s.') . sprintf('%06d', random_int(0, 999999)), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        AuditLogger::record($this->db, $actorId, 'user.password_change', 'user', $id);
    }

    private function checkLecturer(?int $lecturerId): void
    {
        if ($lecturerId !== null && !$this->db->value('SELECT 1 FROM lecturers WHERE id = ?', [$lecturerId])) {
            throw new ValidationException(['lecturer_id' => 'The selected lecturer does not exist.']);
        }
    }
}
