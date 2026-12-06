<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\TableRepository;
use App\Support\Database;
use App\Support\DomainException;
use App\Validation\ValidationException;
use App\Validation\Validator;
use PDOException;

/**
 * Validated, audited create/update/delete for simple reference data. Database
 * constraint failures are translated into precise, user-facing messages; they
 * are never swallowed or reported as success.
 */
abstract class CrudService
{
    /** @var string singular entity name for messages and audit, e.g. "lecturer" */
    protected const ENTITY = '';
    /** @var array<string,string> unique index name => [field, message] */
    protected const UNIQUE = [];

    public function __construct(protected Database $db, protected TableRepository $repo)
    {
    }

    /** @return array<string,string|list<string>> */
    abstract protected function rules(): array;

    /** @return array<string,string> */
    protected function labels(): array
    {
        return [];
    }

    /** Extra checks on clean data; throw ValidationException. */
    protected function check(array $data, ?int $id): void
    {
    }

    /** Throw DomainException with a precise reason when the record is still in use. */
    protected function assertDeletable(int $id): void
    {
    }

    protected function prepare(array $data, ?int $id): array
    {
        return $data;
    }

    public function save(?int $id, array $input, ?int $userId): int
    {
        if ($id !== null && !$this->repo->find($id)) {
            throw new DomainException(ucfirst(static::ENTITY) . ' not found.');
        }
        $data = Validator::validate($input, $this->rules(), $this->labels());
        $this->check($data, $id);
        $data = $this->prepare($data, $id);
        try {
            if ($id === null) {
                $id = $this->repo->insert($data);
                AuditLogger::record($this->db, $userId, static::ENTITY . '.create', static::ENTITY, $id);
            } else {
                $this->repo->update($id, $data);
                AuditLogger::record($this->db, $userId, static::ENTITY . '.update', static::ENTITY, $id);
            }
        } catch (PDOException $e) {
            $this->translate($e);
        }
        return $id;
    }

    public function delete(int $id, ?int $userId): void
    {
        if (!$this->repo->find($id)) {
            throw new DomainException(ucfirst(static::ENTITY) . ' not found.');
        }
        $this->assertDeletable($id);
        try {
            $this->repo->delete($id);
        } catch (PDOException $e) {
            if (Database::isForeignKeyViolation($e)) {
                throw new DomainException('This ' . static::ENTITY . ' is still referenced by other records and cannot be deleted.');
            }
            throw $e;
        }
        AuditLogger::record($this->db, $userId, static::ENTITY . '.delete', static::ENTITY, $id);
    }

    protected function translate(PDOException $e): never
    {
        if (Database::isDuplicateKey($e)) {
            foreach (static::UNIQUE as $index => [$field, $message]) {
                if (str_contains($e->getMessage(), $index)) {
                    throw new ValidationException([$field => $message]);
                }
            }
            throw new ValidationException(['_' => 'A record with these details already exists.']);
        }
        if (Database::isForeignKeyViolation($e)) {
            throw new ValidationException(['_' => 'A referenced record no longer exists. Reload the page and try again.']);
        }
        if (Database::isCheckViolation($e)) {
            throw new ValidationException(['_' => 'One of the values is outside the allowed range.']);
        }
        throw $e;
    }

    protected function assertExists(string $table, ?int $id, string $field, string $label): void
    {
        if ($id === null) {
            return;
        }
        // $table is a class constant argument, never user input
        if (!$this->db->value("SELECT 1 FROM `$table` WHERE id = ?", [$id])) {
            throw new ValidationException([$field => "The selected $label does not exist."]);
        }
    }
}
