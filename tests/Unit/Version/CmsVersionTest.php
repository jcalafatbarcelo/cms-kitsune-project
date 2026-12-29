<?php

use App\Support\Version\CmsVersion;

function cmsVersionTempDirectory(): string
{
    $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kitsune-version-'.bin2hex(random_bytes(6));
    mkdir($directory);

    return $directory;
}

function cmsVersionRemoveDirectory(string $directory): void
{
    foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $entry) {
        if (is_dir($entry)) {
            rmdir($entry);

            continue;
        }

        @chmod($entry, 0644);
        @unlink($entry);
    }

    if (is_dir($directory)) {
        rmdir($directory);
    }
}

test('the repository VERSION file contains a strict semantic version', function () {
    $path = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'VERSION';

    expect(is_file($path))->toBeTrue();

    $contents = trim((string) file_get_contents($path));

    expect($contents)->toBe('0.1.0')
        ->and($contents)->toMatch('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D')
        ->and((new CmsVersion($path))->current())->toBe('0.1.0');
});

test('a valid version is normalized by trimming surrounding whitespace', function () {
    $directory = cmsVersionTempDirectory();

    try {
        $path = $directory.DIRECTORY_SEPARATOR.'VERSION';
        file_put_contents($path, " \t1.2.3\r\n");

        expect((new CmsVersion($path))->current())->toBe('1.2.3');
    } finally {
        cmsVersionRemoveDirectory($directory);
    }
});

test('each call reads the current VERSION contents without caching', function () {
    $directory = cmsVersionTempDirectory();

    try {
        $path = $directory.DIRECTORY_SEPARATOR.'VERSION';
        file_put_contents($path, '1.2.3');
        $version = new CmsVersion($path);

        expect($version->current())->toBe('1.2.3');

        file_put_contents($path, '2.0.0');

        expect($version->current())->toBe('2.0.0');
    } finally {
        cmsVersionRemoveDirectory($directory);
    }
});

test('a missing VERSION file returns unknown without throwing', function () {
    $directory = cmsVersionTempDirectory();

    try {
        expect((new CmsVersion($directory.DIRECTORY_SEPARATOR.'VERSION'))->current())->toBe('unknown');
    } finally {
        cmsVersionRemoveDirectory($directory);
    }
});

test('an empty or whitespace-only VERSION file returns unknown', function () {
    $directory = cmsVersionTempDirectory();

    try {
        $path = $directory.DIRECTORY_SEPARATOR.'VERSION';

        file_put_contents($path, '');
        expect((new CmsVersion($path))->current())->toBe('unknown');

        file_put_contents($path, " \n\t");
        expect((new CmsVersion($path))->current())->toBe('unknown');
    } finally {
        cmsVersionRemoveDirectory($directory);
    }
});

test('invalid version formats return unknown', function () {
    $directory = cmsVersionTempDirectory();

    try {
        $path = $directory.DIRECTORY_SEPARATOR.'VERSION';

        foreach ([
            'v1.2.3',
            '1.2',
            '1.2.3.4',
            '01.2.3',
            '1.02.3',
            '1.2.03',
            '1.2.3-beta',
            '1.2.3+build',
            '1.2.x',
            '-1.2.3',
            '1.2.3 4',
            '1..3',
            '1.2.',
        ] as $invalid) {
            file_put_contents($path, $invalid);

            expect((new CmsVersion($path))->current())->toBe('unknown', $invalid);
        }
    } finally {
        cmsVersionRemoveDirectory($directory);
    }
});

test('an unreadable VERSION target returns unknown without throwing', function () {
    $directory = cmsVersionTempDirectory();

    try {
        $path = $directory.DIRECTORY_SEPARATOR.'VERSION';
        file_put_contents($path, '0.1.0');
        @chmod($path, 0000);

        // Windows and privileged users ignore chmod; a directory cannot be read as a version file.
        if (is_readable($path)) {
            @chmod($path, 0644);
            unlink($path);
            mkdir($path);
        }

        expect((new CmsVersion($path))->current())->toBe('unknown');
    } finally {
        cmsVersionRemoveDirectory($directory);
    }
});
