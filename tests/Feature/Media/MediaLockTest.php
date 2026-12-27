<?php

use App\Services\Admin\AdminAuditLogger;
use Illuminate\Cache\Lock;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Log\Logger as IlluminateLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Services\MediaLock;
use Modules\Media\Services\MediaManager;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media');
    config(['cache.default' => 'database', 'media.locks.ttl' => 60]);
    $this->freezeSecond();
});

test('database lease permits replacement and deletion within one second', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $file = $manager->replace($media->id, MediaFixtures::jpegUpload());
    expect($file->version)->toBe(2)->and($manager->delete($media->id))->toBeTrue();
    expect(Storage::disk('media')->allFiles())->toBe([]);
});

test('an outer transaction prevents file mutations before any effect', function (string $operation) {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $file = $media->files()->sole();
    DB::beginTransaction();
    try {
        expect(fn () => match ($operation) {
            'create' => $manager->create(MediaFixtures::jpegUpload(), true, []),
            'replace' => $manager->replace($media->id, MediaFixtures::jpegUpload()),
            'delete' => $manager->delete($media->id),
        })->toThrow(MediaOperationException::class, 'nested-transaction');
        expect($file->fresh()->version)->toBe(1)
            ->and(Storage::disk('media')->allFiles())->toBe([$file->storage_key])
            ->and(Storage::disk('media')->get($file->storage_key))->toBe(MediaFixtures::png());
    } finally {
        DB::rollBack();
    }
})->with(['create', 'replace', 'delete']);

test('database media lease permits consecutive phases and renews after the second changes', function () {
    MediaLock::run(7, function (MediaLock $lease) {
        $lease->renew();
        $lease->renew();
        $this->travel(59)->seconds();
        $lease->renew();
        $this->travel(2)->seconds();
        expect(Cache::lock('media:mutate:7', 60)->get())->toBeFalse();
    });
});

test('expired media lease aborts and leaves the new owner in possession', function () {
    $other = Cache::lock('media:mutate:7', 60);
    expect(fn () => MediaLock::run(7, function (MediaLock $lease) use ($other) {
        $this->travel(61)->seconds();
        expect($other->get())->toBeTrue();
        $lease->renew();
    }))->toThrow(MediaOperationException::class, 'lease-lost');
    expect($other->release())->toBeTrue();
});

test('a changed version fences publication and deletion', function (string $operation) {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $file = $media->files()->sole();
    $disk = Storage::disk('media');
    $keys = [];
    Event::listen(TransactionBeginning::class, function () use ($file, $disk, &$keys) {
        $keys = $disk->allFiles();
        $file->increment('version');
    });
    expect(fn () => $operation === 'replace'
        ? $manager->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2))
        : $manager->delete($media->id))->toThrow(MediaOperationException::class, 'stale-file');
    expect($keys)->toHaveCount($operation === 'replace' ? 2 : 1)
        ->and($disk->allFiles())->toBe([$file->storage_key])
        ->and($disk->get($file->storage_key))->toBe(MediaFixtures::png())
        ->and(DB::table('admin_audit_events')->where('operation', 'media.'.$operation)->exists())->toBeFalse();
})->with(['replace', 'delete']);

test('rollback compensation does not recreate a removed slot', function (bool $removeMedia) {
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), true, []);
    $file = $media->files()->sole();
    $this->mock(AdminAuditLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('audit failed'));
    $this->app->forgetInstance(MediaManager::class);
    Event::listen(TransactionRolledBack::class, function () use ($file, $media, $removeMedia) {
        $file->delete();
        if ($removeMedia) {
            $media->translations()->delete();
            $media->delete();
        }
        Storage::disk('media')->delete($file->storage_key);
    });
    expect(fn () => app(MediaManager::class)->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2)))
        ->toThrow(RuntimeException::class, 'audit failed');
    expect(Storage::disk('media')->allFiles())->toBe([]);
})->with([true, false]);

test('a lost lease during replacement aborts without touching the slot', function () {
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), true, []);
    $file = $media->files()->sole();
    $original = Storage::disk('media')->get($file->storage_key);
    $mediaId = $media->id;
    $competing = null;
    Event::listen(TransactionBeginning::class, function () use ($mediaId, &$competing) {
        if ($competing !== null) {
            return;
        }
        $this->travel(61)->seconds();
        $competing = Cache::lock('media:mutate:'.$mediaId, 60);
        expect($competing->get())->toBeTrue();
    });
    try {
        expect(fn () => app(MediaManager::class)->replace($mediaId, MediaFixtures::pngUpload('new.png', 4, 4)))
            ->toThrow(MediaOperationException::class, 'lease-lost');
        expect($file->fresh()->version)->toBe(1)
            ->and(Storage::disk('media')->get($file->storage_key))->toBe($original)
            ->and(Storage::disk('media')->allFiles())->toBe([$file->storage_key]);
    } finally {
        $competing?->release();
    }
});

test('a lost lease during a source update rollback skips cleaning stale copies and reports pending cleanup', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $file = $manager->addFile($media->id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $source = $file->source;
    $oldKey = $file->storage_key;
    $targetKey = $media->public_id.'/content/t.webp';
    $mediaId = $media->id;
    $competing = null;

    $this->mock(AdminAuditLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->forgetInstance(MediaManager::class);
    Event::listen(TransactionRolledBack::class, function () use ($mediaId, $oldKey, &$competing) {
        if ($competing !== null) {
            return;
        }
        $this->travel(61)->seconds();
        $competing = Cache::lock('media:mutate:'.$mediaId, 60);
        expect($competing->get())->toBeTrue();
        Storage::disk('media')->put($oldKey, 'newer-file-bytes');
    });

    try {
        expect(fn () => app(MediaManager::class)->updateSource($mediaId, $source->id, 't'))
            ->toThrow(RuntimeException::class, 'Audit destination unavailable');

        expect(app(MediaManager::class)->cleanupPending())->toBeTrue()
            ->and($source->fresh()->key)->toBe('sm')
            ->and($file->fresh()->storage_key)->toBe($oldKey)
            ->and(Storage::disk('media')->get($oldKey))->toBe('newer-file-bytes')
            ->and(Storage::disk('media')->exists($targetKey))->toBeTrue();
    } finally {
        $competing?->release();
    }
});

test('a lost lease after a committed source update keeps the original files and reports pending cleanup', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $file = $manager->addFile($media->id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $source = $file->source;
    $oldKey = $file->storage_key;
    $targetKey = $media->public_id.'/content/t.webp';
    $mediaId = $media->id;
    $competing = null;
    Event::listen(TransactionCommitted::class, function () use ($mediaId, &$competing) {
        if ($competing !== null) {
            return;
        }
        $this->travel(61)->seconds();
        $competing = Cache::lock('media:mutate:'.$mediaId, 60);
        expect($competing->get())->toBeTrue();
    });

    try {
        $updated = $manager->updateSource($mediaId, $source->id, 't');

        expect($updated->key)->toBe('t')
            ->and($updated->priority)->toBe(30)
            ->and($file->fresh()->storage_key)->toBe($targetKey)
            ->and($manager->cleanupPending())->toBeTrue()
            ->and(Storage::disk('media')->exists($targetKey))->toBeTrue()
            ->and(Storage::disk('media')->exists($oldKey))->toBeTrue();
    } finally {
        $competing?->release();
    }
});

test('a lost lease after commit keeps the confirmed replacement and skips cleanup', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $original = $media->files()->sole();
    $mediaId = $media->id;
    $stolen = false;
    $competing = null;
    Event::listen(TransactionCommitted::class, function () use ($mediaId, &$stolen, &$competing) {
        if ($stolen) {
            return;
        }
        $stolen = true;
        $this->travel(61)->seconds();
        $competing = Cache::lock('media:mutate:'.$mediaId, 60);
        expect($competing->get())->toBeTrue();
    });
    Log::spy();

    try {
        $file = $manager->replace($mediaId, MediaFixtures::jpegUpload());

        expect($file->format)->toBe('jpg')->and($file->version)->toBe(2)
            ->and($manager->cleanupPending())->toBeTrue()
            ->and(Storage::disk('media')->exists($file->storage_key))->toBeTrue()
            ->and(Storage::disk('media')->exists($original->storage_key))->toBeTrue();
        Log::shouldHaveReceived('warning')->with('Media post-commit cleanup pending.')->once();
    } finally {
        $competing?->release();
    }
});

test('a lost lease after a committed deletion leaves the files and reports pending cleanup', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $file = $media->files()->sole();
    $mediaId = $media->id;
    $competing = null;
    Event::listen(TransactionCommitted::class, function () use ($mediaId, &$competing) {
        if ($competing !== null) {
            return;
        }
        $this->travel(61)->seconds();
        $competing = Cache::lock('media:mutate:'.$mediaId, 60);
        $competing->get();
    });
    Log::spy();

    try {
        expect($manager->delete($mediaId))->toBeFalse()
            ->and($manager->cleanupPending())->toBeTrue()
            ->and(Storage::disk('media')->exists($file->storage_key))->toBeTrue();
        Log::shouldHaveReceived('warning')->with('Media post-commit cleanup pending.')->once();
    } finally {
        $competing?->release();
    }
});

test('a failure in replacement compensation keeps the original error and reports pending cleanup', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $this->mock(AdminAuditLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->forgetInstance(MediaManager::class);
    $manager = app(MediaManager::class);
    $begins = 0;
    Event::listen(TransactionBeginning::class, function () use (&$begins) {
        $begins++;
        if ($begins === 2) {
            throw new RuntimeException('Compensation transaction failed');
        }
    });

    expect(fn () => $manager->replace($media->id, MediaFixtures::jpegUpload()))
        ->toThrow(RuntimeException::class, 'Audit destination unavailable');

    expect($manager->cleanupPending())->toBeTrue();
});

test('a configured lease of one second behaves as two', function () {
    config(['media.locks.ttl' => 1]);
    $competing = null;

    try {
        MediaLock::run(42, function (MediaLock $lease) use (&$competing) {
            $this->travel(1)->seconds();
            $lease->renew();
            $this->travel(1)->seconds();
            expect(Cache::lock('media:mutate:42', 1)->get())->toBeFalse();
            $this->travel(2)->seconds();
            $competing = Cache::lock('media:mutate:42', 1);
            expect($competing->get())->toBeTrue();
        });
    } finally {
        $competing?->release();
    }
});

test('a store failure renewing after commit keeps the mutation and skips cleanup', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $original = $media->files()->sole();
    $handler = new TestHandler;
    Log::swap(new IlluminateLogger(new MonologLogger('testing', [$handler])));
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('get')->once()->andReturnTrue();
    $lock->shouldReceive('release')->once()->andReturnTrue();
    $lock->shouldReceive('refresh')->once()->andThrow(new RuntimeException('Cache store unavailable'));
    Cache::shouldReceive('lock')->once()->andReturn($lock);
    Event::listen(TransactionCommitted::class, fn () => $this->travel(2)->seconds());

    $file = $manager->replace($media->id, MediaFixtures::jpegUpload());

    expect($file->format)->toBe('jpg')->and($file->version)->toBe(2)
        ->and($manager->cleanupPending())->toBeTrue()
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeTrue()
        ->and(Storage::disk('media')->exists($original->storage_key))->toBeTrue()
        ->and($handler->hasWarningThatContains('Media post-commit cleanup pending.'))->toBeTrue()
        ->and($handler->getRecords()[0]['context'])->toBe([]);
});

test('a lock release failure after commit does not turn the mutation into an error', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), true, []);
    $handler = new TestHandler;
    Log::swap(new IlluminateLogger(new MonologLogger('testing', [$handler])));
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('get')->once()->andReturnTrue();
    $lock->shouldReceive('refresh')->andReturnTrue();
    $lock->shouldReceive('release')->once()->andThrow(new RuntimeException('Cache store unavailable'));
    Cache::shouldReceive('lock')->once()->andReturn($lock);

    $file = $manager->replace($media->id, MediaFixtures::pngUpload('new.png', 3, 3));

    expect($file->version)->toBe(2)
        ->and(Storage::disk('media')->get($file->storage_key))->toBe(MediaFixtures::png(3, 3))
        ->and($handler->hasWarningThatContains('Media lock release failed.'))->toBeTrue()
        ->and($handler->getRecords()[0]['context'])->toBe([]);
});
