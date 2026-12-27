<?php

use Modules\Media\Enums\MediaSourceKey;

test('MediaSourceKey exposes coherent priorities, media queries and kind flags for every case', function () {
    $expected = [
        'Default' => [null, null, false, true, false],
        'Sm' => [10, '(max-width: 320px)', true, false, false],
        'M' => [20, '(max-width: 767.98px)', true, false, false],
        'T' => [30, '(min-width: 768px) and (max-width: 1024.98px)', true, false, false],
        'Nm' => [90, '(min-width: 768px)', true, false, false],
        'Nt' => [80, '(min-width: 1025px)', true, false, false],
        'D1' => [40, '(min-width: 1025px) and (max-width: 1279.98px)', true, false, false],
        'D2' => [50, '(min-width: 1280px) and (max-width: 1619.98px)', true, false, false],
        'D3' => [70, '(min-width: 1620px)', true, false, false],
        'Xl' => [60, '(min-width: 1920px)', true, false, false],
        'None' => [100, null, false, false, true],
    ];

    expect(array_map(fn (MediaSourceKey $key) => $key->name, MediaSourceKey::cases()))->toBe(array_keys($expected));

    foreach (MediaSourceKey::cases() as $key) {
        [$priority, $mediaQuery, $isBreakpoint, $isDefault, $isNone] = $expected[$key->name];

        expect($key->defaultPriority())->toBe($priority, $key->name)
            ->and($key->mediaQuery())->toBe($mediaQuery, $key->name)
            ->and($key->isBreakpoint())->toBe($isBreakpoint, $key->name)
            ->and($key->isDefault())->toBe($isDefault, $key->name)
            ->and($key->isNone())->toBe($isNone, $key->name);
    }

    expect(MediaSourceKey::contentOptions())->toBe([
        MediaSourceKey::Sm,
        MediaSourceKey::M,
        MediaSourceKey::T,
        MediaSourceKey::Nm,
        MediaSourceKey::Nt,
        MediaSourceKey::D1,
        MediaSourceKey::D2,
        MediaSourceKey::D3,
        MediaSourceKey::Xl,
        MediaSourceKey::None,
    ])->and(MediaSourceKey::breakpoints())->toBe([
        MediaSourceKey::Sm,
        MediaSourceKey::M,
        MediaSourceKey::T,
        MediaSourceKey::Nm,
        MediaSourceKey::Nt,
        MediaSourceKey::D1,
        MediaSourceKey::D2,
        MediaSourceKey::D3,
        MediaSourceKey::Xl,
    ]);
});
