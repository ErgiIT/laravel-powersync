<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\PartialPayload;
use Illuminate\Database\Eloquent\Model;

function storedRow(array $attributes): Model
{
    return (new class extends Model {})->forceFill($attributes);
}

it('tells apart sent, not sent and clearing', function (array $values, bool $has, bool $clearing) {
    $payload = new PartialPayload($values);

    expect($payload->has('unit'))->toBe($has)->and($payload->isClearing('unit'))->toBe($clearing);
})->with([
    'value' => [['unit' => 'kg'], true, false],
    'zero' => [['unit' => 0], true, false],
    'false' => [['unit' => false], true, false],
    'null' => [['unit' => null], true, true],
    'empty string' => [['unit' => ''], true, true],
    'not sent' => [[], false, false],
]);

it('uses the stored value only when the field was not sent', function (array $values, mixed $expected) {
    expect((new PartialPayload($values))->valueOrStored('unit', storedRow(['unit' => 'kg'])))->toBe($expected);
})->with([
    'sent' => [['unit' => 'g'], 'g'],
    'cleared' => [['unit' => null], null],
    'not sent' => [[], 'kg'],
]);

it('knows if a value exists after the change', function (array $values, ?string $stored, bool $expected) {
    $existing = $stored === null ? null : storedRow(['unit' => $stored]);

    expect((new PartialPayload($values))->isPresentOrUnchanged('unit', $existing))->toBe($expected);
})->with([
    'sent on a new row' => [['unit' => 'g'], null, true],
    'not sent on a new row' => [[], null, false],
    'not sent, stored' => [[], 'kg', true],
    'cleared, stored' => [['unit' => null], 'kg', false],
]);

it('treats a rejected field as not sent, and keeps the first message', function () {
    $payload = new PartialPayload(['unit' => 'g']);
    $payload->reject('unit', 'First');
    $payload->reject('unit', 'Second');

    expect($payload->has('unit'))->toBeFalse()
        ->and($payload->valueOrStored('unit', storedRow(['unit' => 'kg'])))->toBe('kg')
        ->and($payload->rejected())->toBe(['unit' => 'First']);
});
