<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Testing\TestResponse;

const TODO_ID = '0193f0a0-0000-7000-8000-000000000001';
const OTHER_ID = '0193f0a0-0000-7000-8000-000000000002';

pest()->extend(TestCase::class)->in('Feature');

function upload(array $batch, int $userId = 1): TestResponse
{
    return test()->actingAs((new User)->forceFill(['id' => $userId]))
        ->postJson('/api/powersync/upload', ['batch' => $batch]);
}

function putTodo(array $data, string $id = TODO_ID): array
{
    return ['op' => 'PUT', 'table' => 'todos', 'id' => $id, 'data' => $data];
}

function patchTodo(array $data, string $id = TODO_ID): array
{
    return ['op' => 'PATCH', 'table' => 'todos', 'id' => $id, 'data' => $data];
}

function deleteTodo(string $id = TODO_ID): array
{
    return ['op' => 'DELETE', 'table' => 'todos', 'id' => $id];
}
