<?php

use Modules\Core\Language\Exceptions\LanguageOperationException;
use Modules\Core\Language\Services\CatalogPathGuard;

test('non-strict component validation resolves dot segments before checking symlinks', function () {
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kitsune-path-guard-'.bin2hex(random_bytes(6));
    $safe = $root.DIRECTORY_SEPARATOR.'safe';
    $target = $root.DIRECTORY_SEPARATOR.'target';
    mkdir($safe, 0777, true);
    mkdir($target, 0777, true);
    symlink($target, $root.DIRECTORY_SEPARATOR.'link');

    try {
        expect(fn () => CatalogPathGuard::assertNoSymlinkComponents(
            $root.DIRECTORY_SEPARATOR.'safe'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'link',
        ))->toThrow(LanguageOperationException::class, 'symbolic link')
            ->and(fn () => CatalogPathGuard::assertNoSymlinkComponents(
                $root.DIRECTORY_SEPARATOR.'safe'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'safe',
            ))->not->toThrow(LanguageOperationException::class)
            ->and(fn () => CatalogPathGuard::assertCanonicalPathComponents(
                $root.DIRECTORY_SEPARATOR.'safe'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'link',
            ))->toThrow(LanguageOperationException::class, 'unsafe path component')
            ->and(fn () => CatalogPathGuard::canonicalDirectory(
                $root.DIRECTORY_SEPARATOR.'safe'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'safe',
            ))->toThrow(LanguageOperationException::class, 'unsafe path component');
    } finally {
        unlink($root.DIRECTORY_SEPARATOR.'link');
        rmdir($safe);
        rmdir($target);
        rmdir($root);
    }
})->skip(PHP_OS_FAMILY === 'Windows', 'Symbolic link tests run in CI on Linux.');
