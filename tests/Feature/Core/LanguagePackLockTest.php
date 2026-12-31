<?php

use App\Support\Version\CmsVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Services\LanguagePackCatalogWriter;
use Modules\Core\Language\Services\LanguagePackLock;
use Modules\Core\Language\Services\LanguagePackManager;
use Modules\Core\Language\Services\LanguagePackValidator;
use Tests\Support\FailingLanguagePackCatalogWriter;
use Tests\Support\LanguagePackFixture;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->coreDirectory = LanguagePackFixture::coreDirectory();
    $this->templatesRoot = LanguagePackFixture::templatesRoot();
    $this->validator = new LanguagePackValidator(
        new CmsVersion(base_path('VERSION')),
        $this->coreDirectory,
        $this->templatesRoot,
    );
    $this->cleanup = [$this->coreDirectory, $this->templatesRoot];
});

afterEach(function () {
    foreach ($this->cleanup as $directory) {
        LanguagePackFixture::remove($directory);
    }
});

test('the language pack lock is reentrant and always releases after failures', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-lock');
    $this->cleanup[] = $root;
    $lock = new LanguagePackLock($root.DIRECTORY_SEPARATOR.'locks'.DIRECTORY_SEPARATOR.'catalogs.lock');

    expect($lock->isHeld())->toBeFalse()
        ->and($lock->exclusive(fn () => $lock->shared(fn () => 'nested')))->toBe('nested')
        ->and($lock->isHeld())->toBeFalse();

    expect(fn () => $lock->shared(function (): void {
        throw new RuntimeException('Simulated lock callback failure.');
    }))->toThrow(RuntimeException::class);
    expect($lock->isHeld())->toBeFalse()
        ->and($lock->exclusive(fn () => 'released'))->toBe('released');
});

test('the lock file is created shared regardless of a restrictive umask', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-lock-permissions');
    $this->cleanup[] = $root;
    $path = $root.DIRECTORY_SEPARATOR.'catalog.lock';
    $originalUmask = umask(0077);

    try {
        $lock = new LanguagePackLock($path);
        expect($lock->exclusive(fn () => 'locked'))->toBe('locked')
            ->and(umask())->toBe(0077);

        clearstatcache(true, $path);
        $permissions = fileperms($path);

        expect($permissions)->not->toBeFalse()
            ->and($permissions & 0o777)->toBe(0o666);

        $second = new LanguagePackLock($path);
        expect($second->shared(fn () => $second->exclusive(fn () => 'shared-exclusive')))
            ->toBe('shared-exclusive');

        chmod($path, 0600);
        $second->exclusive(fn () => true);
        clearstatcache(true, $path);
        expect(fileperms($path) & 0o777)->toBe(0o666);
    } finally {
        umask($originalUmask);
    }
})->skip(PHP_OS_FAMILY === 'Windows', 'POSIX permission bits are not reproducible on Windows.');

test('HTTP requests hold the shared catalog lock for backoffice and public frontend', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-http-lock');
    $this->cleanup[] = $root;
    $lock = new class($root.DIRECTORY_SEPARATOR.'catalog.lock') extends LanguagePackLock
    {
        public int $sharedCalls = 0;

        public function shared(callable $callback): mixed
        {
            $this->sharedCalls++;

            return parent::shared($callback);
        }
    };
    $this->app->instance(LanguagePackLock::class, $lock);

    $this->get('/admin/login')->assertOk();
    $this->get('/')->assertOk();

    expect($lock->sharedCalls)->toBe(2)
        ->and($lock->isHeld())->toBeFalse();
});

test('install and update release the exclusive lock after catalog failures', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-manager-lock');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $lock = new LanguagePackLock($root.DIRECTORY_SEPARATOR.'catalog.lock');
    $manager = new LanguagePackManager(
        $this->validator,
        new FailingLanguagePackCatalogWriter(2),
        $lock,
    );

    expect(fn () => $manager->install($pack))->toThrow(RuntimeException::class)
        ->and($lock->isHeld())->toBeFalse()
        ->and(Language::query()->where('locale', 'es_ES')->exists())->toBeFalse();

    $now = now();
    DB::table('languages')->insert([
        'locale' => 'es_ES',
        'url_prefix' => 'es-es',
        'name' => 'Spanish (Spain)',
        'native_name' => 'Español (España)',
        'text_direction' => 'ltr',
        'is_active' => true,
        'is_url_general' => false,
        'installed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $coreFile = $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json';
    $baseFile = $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'
        .DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
    file_put_contents($coreFile, 'old-core');
    file_put_contents($baseFile, 'old-base');
    $updatePack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'update-pack');
    $updateManager = new LanguagePackManager(
        $this->validator,
        new FailingLanguagePackCatalogWriter(2),
        $lock,
    );

    expect(fn () => $updateManager->update($updatePack))->toThrow(RuntimeException::class)
        ->and($lock->isHeld())->toBeFalse()
        ->and(file_get_contents($coreFile))->toBe('old-core')
        ->and(file_get_contents($baseFile))->toBe('old-base');
});

test('a concurrent reader never observes mixed Core and Base catalogs during update', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-interleaving');
    $this->cleanup[] = $root;
    $now = now();
    DB::table('languages')->insert([
        'locale' => 'es_ES',
        'url_prefix' => 'es-es',
        'name' => 'Spanish (Spain)',
        'native_name' => 'Español (España)',
        'text_direction' => 'ltr',
        'is_active' => true,
        'is_url_general' => false,
        'installed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $coreFile = $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json';
    $baseFile = $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'
        .DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
    $oldCore = [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'Old :locale instalado.'];
    $oldBase = [...LanguagePackFixture::baseLines(), 'base::admin.login.title' => 'Old sign in'];
    LanguagePackFixture::writeJson($coreFile, $oldCore);
    LanguagePackFixture::writeJson($baseFile, $oldBase);

    $updatedCore = [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'New :locale instalado.'];
    $updatedBase = [...LanguagePackFixture::baseLines(), 'base::admin.login.title' => 'New sign in'];
    $pack = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'updated',
        LanguagePackFixture::manifest(),
        $updatedCore,
        $updatedBase,
    );
    $lockPath = $root.DIRECTORY_SEPARATOR.'catalog.lock';
    $goFile = $root.DIRECTORY_SEPARATOR.'go';
    $signalFile = $root.DIRECTORY_SEPARATOR.'signal';
    $writer = new class($goFile, $signalFile) extends LanguagePackCatalogWriter
    {
        public string $signal = '';

        private int $writes = 0;

        public function __construct(private readonly string $goFile, private readonly string $signalFile) {}

        protected function writeFile(string $path, string $contents, ?array $allowedDirectories = null): void
        {
            parent::writeFile($path, $contents, $allowedDirectories);
            $this->writes++;

            if ($this->writes !== 1) {
                return;
            }

            touch($this->goFile);
            $deadline = microtime(true) + 5;

            while (! file_exists($this->signalFile) && microtime(true) < $deadline) {
                usleep(10_000);
            }

            $this->signal = file_exists($this->signalFile)
                ? trim((string) file_get_contents($this->signalFile))
                : 'timeout';
        }
    };
    $manager = new LanguagePackManager($this->validator, $writer, new LanguagePackLock($lockPath));
    $script = base_path('tests/Fixtures/language-pack-lock-reader.php');
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open(
        [PHP_BINARY, $script, $lockPath, $coreFile, $baseFile, $goFile, $signalFile],
        $descriptors,
        $pipes,
    );
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);

    try {
        $manager->update($pack);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
    } catch (Throwable $exception) {
        @proc_terminate($process);
        fclose($pipes[1]);
        fclose($pipes[2]);
        @proc_close($process);

        throw $exception;
    }

    expect($writer->signal)->toBe('blocked')
        ->and($exitCode)->toBe(0, (string) $error);
    $observed = json_decode((string) $output, true, flags: JSON_THROW_ON_ERROR);

    expect(json_decode($observed['core'], true, flags: JSON_THROW_ON_ERROR))->toBe($updatedCore)
        ->and(json_decode($observed['base'], true, flags: JSON_THROW_ON_ERROR))->toBe($updatedBase)
        ->and(json_decode((string) file_get_contents($coreFile), true, flags: JSON_THROW_ON_ERROR))->toBe($updatedCore)
        ->and(json_decode((string) file_get_contents($baseFile), true, flags: JSON_THROW_ON_ERROR))->toBe($updatedBase);
});
