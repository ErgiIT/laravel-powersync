<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use InvalidArgumentException;

final readonly class CrudEntry
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public Operation $op,
        public string $table,
        public string $id,
        public array $data = [],
    ) {}

    public static function fromPayload(mixed $payload): self
    {
        $payload = is_array($payload) ? $payload : [];
        $op = $payload['op'] ?? null;
        $table = $payload['table'] ?? null;
        $id = $payload['id'] ?? null;
        $data = $payload['data'] ?? [];

        $operation = is_string($op) ? Operation::tryFrom($op) : null;

        if ($operation === null) {
            throw new InvalidArgumentException('An entry needs an op: PUT, PATCH or DELETE.');
        }

        if (! is_string($table) || $table === '') {
            throw new InvalidArgumentException('An entry needs a table name.');
        }

        if (! is_string($id) || $id === '') {
            throw new InvalidArgumentException('An entry needs an id.');
        }

        if (! is_array($data)) {
            throw new InvalidArgumentException('The data of an entry must be an object.');
        }

        return new self($operation, $table, $id, $data);
    }
}
