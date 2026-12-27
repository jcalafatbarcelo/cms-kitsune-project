<?php

use App\Models\AdminAuditEvent;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Template\Enums\CmsPresentation;
use Modules\Core\Template\Models\CmsTemplate;
use Modules\Core\Template\Services\TemplatePresentationResolver;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaRenderData;
use Modules\Media\Services\MediaStorage;
use Modules\Media\Services\MediaUrlGenerator;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media', ['url' => 'https://example.test/media']);
    $this->manager = app(MediaManager::class);
    $this->media = $this->manager->create(MediaFixtures::pngUpload(), true, []);
    app(TemplatePresentationResolver::class)->resolve(
        CmsPresentation::SystemAdminMedia,
        CmsTemplate::query()->where('identifier', 'base')->sole(),
    );
});

test('breakpoints select content sources and group formats with automatic priorities', function () {
    $id = $this->media->id;
    $manager = $this->manager;

    $jpg = $manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload('sm.jpg'), 'sm');
    $webp = $manager->addFile($id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm', 999);
    $tablet = $manager->addFile($id, MediaProfile::Content, MediaFixtures::pngUpload('tablet.png'), 'm', 25);

    expect($jpg->source->key)->toBe('sm')
        ->and($jpg->source->priority)->toBe(10)
        ->and($jpg->is_original)->toBeFalse()
        ->and($jpg->storage_key)->toBe($this->media->public_id.'/content/sm.jpg')
        ->and($webp->source_id)->toBe($jpg->source_id)
        ->and($webp->source->priority)->toBe(10)
        ->and($webp->storage_key)->toBe($this->media->public_id.'/content/sm.webp')
        ->and($tablet->source->key)->toBe('m')
        ->and($tablet->source->priority)->toBe(20)
        ->and($tablet->storage_key)->toBe($this->media->public_id.'/content/m.png');

    expect(fn () => $manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload('duplicate.jpg'), 'sm'))
        ->toThrow(MediaOperationException::class, 'slot-occupied')
        ->and(fn () => $manager->addFile($id, MediaProfile::Content, MediaFixtures::gifUpload('bad.gif'), 'w640'))
        ->toThrow(MediaOperationException::class, 'invalid-breakpoint')
        ->and(fn () => $manager->addFile($id, MediaProfile::Content, MediaFixtures::gifUpload('default.gif')))
        ->toThrow(MediaOperationException::class, 'slot-occupied');

    $defaultFile = $this->media->files()->whereHas('source', fn ($source) => $source->where('key', 'default'))->sole();

    expect(fn () => $manager->deleteFile($id, $defaultFile->id))
        ->toThrow(MediaOperationException::class, 'default-required');

    expect($manager->deleteFile($id, $jpg->id))->toBeTrue()
        ->and(Storage::disk('media')->exists($jpg->storage_key))->toBeFalse()
        ->and(MediaSource::query()->whereKey($webp->source_id)->exists())->toBeTrue();

    expect($manager->deleteFile($id, $webp->id))->toBeTrue()
        ->and(MediaSource::query()->whereKey($webp->source_id)->exists())->toBeFalse()
        ->and(Storage::disk('media')->exists($webp->storage_key))->toBeFalse();
});

test('source editing changes breakpoint, recalculates priority and copies then cleans stored files', function () {
    $id = $this->media->id;
    $file = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $source = $file->source;

    $updated = $this->manager->updateSource($id, $source->id, 't', 35);

    expect($updated->key)->toBe('t')
        ->and($updated->priority)->toBe(30)
        ->and($file->fresh()->storage_key)->toBe($this->media->public_id.'/content/t.webp')
        ->and(Storage::disk('media')->exists($this->media->public_id.'/content/sm.webp'))->toBeFalse()
        ->and(Storage::disk('media')->exists($this->media->public_id.'/content/t.webp'))->toBeTrue();

    $other = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload('m.jpg'), 'm', 999);
    $this->manager->updateSource($id, $source->id, 'sm', 20);

    expect($other->source->priority)->toBe(20)
        ->and($source->fresh()->priority)->toBe(10)
        ->and($file->fresh()->storage_key)->toBe($this->media->public_id.'/content/sm.webp')
        ->and(Storage::disk('media')->exists($this->media->public_id.'/content/t.webp'))->toBeFalse();

    expect(fn () => $this->manager->updateSource($id, $source->id, 'default', 10))->toThrow(MediaOperationException::class, 'invalid-breakpoint')
        ->and(fn () => $this->manager->updateSource($id, $other->source_id, 'sm'))->toThrow(MediaOperationException::class, 'source-occupied');

    $defaultSource = $this->media->sources()->where('key', 'default')->sole();
    expect(fn () => $this->manager->updateSource($id, $defaultSource->id, 'sm'))
        ->toThrow(MediaOperationException::class, 'default-required')
        ->and(fn () => $this->manager->deleteSource($id, $defaultSource->id))
        ->toThrow(MediaOperationException::class, 'default-required');

    $events = DB::table('admin_audit_events')->where('operation', 'like', 'media.source.%')->orderBy('id')->get();
    expect($events->pluck('operation')->all())->toBe(['media.source.update', 'media.source.update'])
        ->and($events->toJson())->not->toContain('storage_key', 'storage_disk');

    expect($this->manager->deleteSource($id, $other->source_id))->toBeTrue()
        ->and(MediaSource::query()->whereKey($other->source_id)->exists())->toBeFalse()
        ->and(Storage::disk('media')->exists($other->storage_key))->toBeFalse();
});

test('a failed source update audit keeps original files and cleans destination copies', function () {
    $id = $this->media->id;
    $file = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $source = $file->source;
    $oldKey = $file->storage_key;

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->updateSource($id, $source->id, 't', 35))
        ->toThrow(RuntimeException::class, 'Audit destination unavailable');

    expect($source->fresh()->key)->toBe('sm')
        ->and($source->fresh()->priority)->toBe(10)
        ->and($file->fresh()->storage_key)->toBe($oldKey)
        ->and(Storage::disk('media')->exists($oldKey))->toBeTrue()
        ->and(Storage::disk('media')->exists($this->media->public_id.'/content/t.webp'))->toBeFalse()
        ->and(AdminAuditEvent::query()->where('operation', 'media.source.update')->count())->toBe(0);
});

test('a multi-format source update cleans destination copies after a mid-copy failure and can be retried', function () {
    $id = $this->media->id;
    $jpg = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload('sm.jpg'), 'sm');
    $webp = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $source = $jpg->source;
    $jpgKey = $jpg->storage_key;
    $webpKey = $webp->storage_key;
    $targetJpgKey = $this->media->public_id.'/content/t.jpg';
    $targetWebpKey = $this->media->public_id.'/content/t.webp';

    $realDisk = Storage::disk('media');
    $copyCalls = 0;
    $deleted = [];
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('copy')->andReturnUsing(function (string $from, string $to) use ($realDisk, &$copyCalls) {
        $copyCalls++;
        if ($copyCalls === 2) {
            $realDisk->put($to, 'partial-copy');

            return false;
        }

        return $realDisk->copy($from, $to);
    });
    $disk->shouldReceive('delete')->zeroOrMoreTimes()->andReturnUsing(function (string $key) use ($realDisk, &$deleted) {
        $deleted[] = $key;

        return $realDisk->delete($key);
    });
    Storage::set('media', $disk);
    Log::spy();

    expect(fn () => $this->manager->updateSource($id, $source->id, 't'))
        ->toThrow(MediaOperationException::class, 'generic');

    Log::shouldHaveReceived('warning')->with('Media storage copy failed.', ['disk' => 'media'])->once();

    Storage::set('media', $realDisk);

    expect($copyCalls)->toBe(2)
        ->and($deleted)->toContain($targetJpgKey, $targetWebpKey)
        ->and($source->fresh()->key)->toBe('sm')
        ->and($jpg->fresh()->storage_key)->toBe($jpgKey)
        ->and($webp->fresh()->storage_key)->toBe($webpKey)
        ->and($realDisk->exists($jpgKey))->toBeTrue()
        ->and($realDisk->exists($webpKey))->toBeTrue()
        ->and($realDisk->get($jpgKey))->toBe(MediaFixtures::jpeg())
        ->and($realDisk->get($webpKey))->toBe(MediaFixtures::webp())
        ->and($realDisk->exists($targetJpgKey))->toBeFalse()
        ->and($realDisk->exists($targetWebpKey))->toBeFalse();

    $updated = $this->manager->updateSource($id, $source->id, 't');

    expect($updated->key)->toBe('t')
        ->and($updated->priority)->toBe(30)
        ->and($jpg->fresh()->storage_key)->toBe($targetJpgKey)
        ->and($webp->fresh()->storage_key)->toBe($targetWebpKey)
        ->and($realDisk->exists($targetJpgKey))->toBeTrue()
        ->and($realDisk->exists($targetWebpKey))->toBeTrue()
        ->and($realDisk->exists($jpgKey))->toBeFalse()
        ->and($realDisk->exists($webpKey))->toBeFalse();
});

test('a failed post-commit cleanup after source update keeps both files and reports pending cleanup', function () {
    $id = $this->media->id;
    $file = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $source = $file->source;
    $oldKey = $file->storage_key;
    $targetKey = $this->media->public_id.'/content/t.webp';

    $realDisk = Storage::disk('media');
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('copy')->once()->andReturnUsing(fn (string $from, string $to) => $realDisk->copy($from, $to));
    $disk->shouldReceive('delete')->once()->andReturnFalse();
    Storage::set('media', $disk);

    $updated = $this->manager->updateSource($id, $source->id, 't');

    Storage::set('media', $realDisk);

    expect($updated->key)->toBe('t')
        ->and($updated->priority)->toBe(30)
        ->and($file->fresh()->storage_key)->toBe($targetKey)
        ->and($this->manager->cleanupPending())->toBeTrue()
        ->and($realDisk->exists($targetKey))->toBeTrue()
        ->and($realDisk->exists($oldKey))->toBeTrue();
});

test('a committed source update conserves destination copies when a commit listener throws', function () {
    $id = $this->media->id;
    $file = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $source = $file->source;
    $oldKey = $file->storage_key;
    $targetKey = $this->media->public_id.'/content/t.webp';
    Event::listen(TransactionCommitted::class, function () {
        throw new RuntimeException('Commit listener failed');
    });

    expect(fn () => $this->manager->updateSource($id, $source->id, 't'))
        ->toThrow(RuntimeException::class, 'Commit listener failed');

    expect($source->fresh()->key)->toBe('t')
        ->and($source->fresh()->priority)->toBe(30)
        ->and($file->fresh()->storage_key)->toBe($targetKey)
        ->and($this->manager->cleanupPending())->toBeFalse()
        ->and(Storage::disk('media')->exists($targetKey))->toBeTrue()
        ->and(Storage::disk('media')->exists($oldKey))->toBeFalse();
});

test('a failed copy whose destination cleanup fails marks pending cleanup in updateSource', function () {
    $id = $this->media->id;
    $file = $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload('sm.jpg'), 'sm');
    $source = $file->source;
    $oldKey = $file->storage_key;
    $targetKey = $this->media->public_id.'/content/t.jpg';

    $realDisk = Storage::disk('media');
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('copy')->once()->andReturnFalse();
    $disk->shouldReceive('delete')->twice()->andReturnFalse();
    Storage::set('media', $disk);

    expect(fn () => $this->manager->updateSource($id, $source->id, 't'))
        ->toThrow(MediaOperationException::class, 'generic');

    Storage::set('media', $realDisk);

    expect($this->manager->cleanupPending())->toBeTrue()
        ->and($source->fresh()->key)->toBe('sm')
        ->and($file->fresh()->storage_key)->toBe($oldKey)
        ->and($realDisk->exists($oldKey))->toBeTrue()
        ->and($realDisk->exists($targetKey))->toBeFalse();
});

test('MediaStorage copy removes a partial destination when copying fails', function (string $mode) {
    $disk = Mockery::mock(Filesystem::class);
    $copy = $disk->shouldReceive('copy')->once()->with('source.webp', 'dest.webp');
    $mode === 'throw' ? $copy->andThrow(new RuntimeException('copy failed')) : $copy->andReturnFalse();
    $disk->shouldReceive('delete')->once()->with('dest.webp')->andReturnTrue();
    Storage::set('media', $disk);
    Log::spy();

    expect(app(MediaStorage::class)->copy('media', 'source.webp', 'dest.webp'))->toBeFalse();

    Log::shouldHaveReceived('warning')->with('Media storage copy failed.', ['disk' => 'media'])->once();
})->with(['false', 'throw']);

test('MediaStorage copy logs a keyless warning when partial destination cleanup fails', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('copy')->once()->andReturnFalse();
    $disk->shouldReceive('delete')->once()->andReturnFalse();
    Storage::set('media', $disk);
    Log::spy();

    expect(app(MediaStorage::class)->copy('media', 'source.webp', 'dest.webp'))->toBeFalse();

    Log::shouldHaveReceived('warning')->with('Media storage copy failed.', ['disk' => 'media'])->once();
    Log::shouldHaveReceived('warning')->with('Media storage copy cleanup failed.', ['disk' => 'media'])->once();
});

test('open graph supports audited file mutations without leaking disk keys', function () {
    $id = $this->media->id;
    $file = $this->manager->addFile($id, MediaProfile::OpenGraph, MediaFixtures::jpegUpload());
    expect($file->source->key)->toBe('default')
        ->and($file->source->priority)->toBeNull()
        ->and($file->is_original)->toBeTrue();

    expect(fn () => $this->manager->addFile($id, MediaProfile::OpenGraph, MediaFixtures::pngUpload()))
        ->toThrow(MediaOperationException::class, 'slot-occupied')
        ->and(fn () => $this->manager->addFile($id, MediaProfile::OpenGraph, MediaFixtures::gifUpload(), 'sm'))
        ->toThrow(MediaOperationException::class, 'invalid-breakpoint');

    $new = $this->manager->replaceFile($id, $file->id, MediaFixtures::pngUpload());
    expect($new->version)->toBe(2)
        ->and($new->source->key)->toBe('default')
        ->and($new->is_original)->toBeTrue()
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeFalse();

    $this->manager->deleteFile($id, $file->id);
    expect(MediaSource::query()->whereKey($file->source_id)->exists())->toBeFalse();

    $events = DB::table('admin_audit_events')->where('operation', 'like', 'media.file.%')->orderBy('id')->get();
    expect($events->pluck('operation')->all())->toBe(['media.file.add', 'media.file.replace', 'media.file.delete'])
        ->and($events->toJson())->not->toContain('storage_key', $new->storage_key, 'storage_disk');
});

test('profile additions respect aggregate capacity before writing', function (string $limit) {
    config(['media.limits.'.$limit => $limit === 'files' ? 1 : strlen(MediaFixtures::png())]);
    $keys = Storage::disk('media')->allFiles();
    expect(fn () => $this->manager->addFile($this->media->id, MediaProfile::OpenGraph, MediaFixtures::gifUpload()))
        ->toThrow(MediaOperationException::class, 'limit-exceeded');
    expect(Storage::disk('media')->allFiles())->toBe($keys);
})->with(['files', 'total_bytes']);

test('picture renders art direction sources by priority, none last and webp before other formats', function () {
    $media = $this->media;
    $manager = $this->manager;
    $urls = app(MediaUrlGenerator::class);

    $smJpg = $manager->addFile($media->id, MediaProfile::Content, MediaFixtures::jpegUpload('sm.jpg'), 'sm');
    $smWebp = $manager->addFile($media->id, MediaProfile::Content, MediaFixtures::webpUpload('sm.webp'), 'sm');
    $mGif = $manager->addFile($media->id, MediaProfile::Content, MediaFixtures::gifUpload('m.gif'), 'm');
    $nonePng = $manager->addFile($media->id, MediaProfile::Content, MediaFixtures::pngUpload('none.png', 2, 2), 'none');
    $defaultFile = $media->files()->where('is_original', true)->sole();

    $render = app(MediaRenderData::class);
    expect($render->openGraph($media->fresh()))->toBeNull();

    $html = view('cms-template-base::public.media.picture', [
        'media' => $media->fresh(),
        'locale' => 'en',
        'options' => ['loading' => 'eager', 'decoding' => 'sync'],
    ])->render();

    preg_match_all('/<source[^>]*>/', $html, $matches);
    $sources = $matches[0];

    expect($sources)->toHaveCount(4)
        ->and($sources[0])->toContain('media="(max-width: 320px)"')
        ->and($sources[0])->toContain('type="image/webp"')
        ->and($sources[0])->toContain('srcset="'.$urls->url($smWebp).'"')
        ->and($sources[1])->toContain('media="(max-width: 320px)"')
        ->and($sources[1])->toContain('type="image/jpeg"')
        ->and($sources[1])->toContain('srcset="'.$urls->url($smJpg).'"')
        ->and($sources[2])->toContain('media="(max-width: 767.98px)"')
        ->and($sources[2])->toContain('type="image/gif"')
        ->and($sources[2])->toContain('srcset="'.$urls->url($mGif).'"')
        ->and($sources[3])->not->toContain('media=')
        ->and($sources[3])->toContain('type="image/png"')
        ->and($sources[3])->toContain('srcset="'.$urls->url($nonePng).'"')
        ->and($html)->toContain('<img src="'.$urls->url($defaultFile).'"')
        ->and($html)->toContain('width="1" height="1"')
        ->and($html)->toContain('alt=""')
        ->and($html)->not->toContain('title=')
        ->and($html)->not->toContain('sizes=')
        ->and($html)->toContain('loading="eager"')
        ->and($html)->toContain('decoding="sync"')
        ->and($html)->not->toContain('srcset="'.$urls->url($defaultFile));

    $og = $manager->addFile($media->id, MediaProfile::OpenGraph, MediaFixtures::gifUpload());
    expect($render->openGraph($media->fresh()))->toMatchArray(['type' => 'image/gif', 'width' => 1, 'height' => 1, 'alt' => ''])
        ->and($render->openGraph($media->fresh())['url'])->toContain($og->storage_key);

    $empty = new Media(['is_decorative' => false]);
    $empty->setRelation('sources', new Collection);
    $empty->setRelation('translations', new Collection);
    expect($render->content($empty, 'en', null))->toBeNull()
        ->and(trim(view('cms-template-base::public.media.picture', ['media' => $empty, 'locale' => 'en'])->render()))->toBe('');
});

test('global picture and caption styling preserves cropping and composition', function () {
    expect(file_get_contents(resource_path('css/public.css')))->toContain('picture {', 'overflow: hidden;', 'object-fit: cover;', 'figure:has(> figcaption)', 'minmax(0, 1fr) auto')
        ->not->toContain('!important', '.c-media');
});

test('an empty title is omitted from the public image', function () {
    $media = $this->manager->create(MediaFixtures::jpegUpload(), false, ['en' => ['alt' => 'A cat', 'title' => '']]);
    $html = view('cms-template-base::public.media.picture', ['media' => $media, 'locale' => 'en'])->render();

    expect($html)->toContain('alt="A cat"')->not->toContain('title=');
});

test('picture exposes title, loading and decoding while decoratives omit title', function () {
    $labeled = $this->manager->create(MediaFixtures::jpegUpload(), false, ['en' => ['alt' => 'A cat', 'title' => 'Cat photo']]);
    $html = view('cms-template-base::public.media.picture', [
        'media' => $labeled, 'locale' => 'en',
        'options' => ['sizes' => '(min-width: 768px) 50vw', 'loading' => 'eager', 'decoding' => 'sync'],
    ])->render();
    $defaults = view('cms-template-base::public.media.picture', [
        'media' => $labeled, 'locale' => 'en', 'options' => ['loading' => null],
        'sizes' => '50vw', 'loading' => 'eager', 'decoding' => 'sync',
    ])->render();

    expect($html)->toContain('alt="A cat"', 'title="Cat photo"', 'loading="eager"', 'decoding="sync"')
        ->not->toContain('sizes=')
        ->and($defaults)->toContain('decoding="async"')
        ->not->toContain('loading=', 'decoding="sync"', 'sizes="50vw"');
});

test('the legacy replacement targets the original default row deterministically', function () {
    $id = $this->media->id;
    $original = $this->media->files()->where('is_original', true)->sole();
    $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload('sm.jpg'), 'sm');

    $replaced = $this->manager->replace($id, MediaFixtures::webpUpload());

    expect($replaced->id)->toBe($original->id)
        ->and($replaced->format)->toBe('webp')
        ->and($this->media->files()->where('source_id', $original->source_id)->count())->toBe(1);
});

test('the public picture ignores non-content profiles', function () {
    $before = view('cms-template-base::public.media.picture', ['media' => $this->media, 'locale' => 'en'])->render();
    $this->manager->addFile($this->media->id, MediaProfile::OpenGraph, MediaFixtures::jpegUpload());
    $after = view('cms-template-base::public.media.picture', ['media' => $this->media->fresh(), 'locale' => 'en'])->render();

    expect($after)->toBe($before);
});

test('render data propagates an unavailable disk URL instead of inventing a path', function () {
    $file = new MediaFile([
        'format' => 'png', 'mime_type' => 'image/png',
        'width' => 1, 'height' => 1, 'storage_disk' => 'missing-disk', 'storage_key' => 'abc/content/default.png', 'version' => 1,
        'is_original' => true,
    ]);
    $source = new MediaSource(['profile' => 'content', 'key' => 'default', 'priority' => null]);
    $source->setRelation('files', new Collection([$file]));
    $file->setRelation('source', $source);
    $media = new Media(['is_decorative' => true]);
    $media->setRelation('sources', new Collection([$source]));
    $media->setRelation('translations', new Collection);
    expect(fn () => app(MediaRenderData::class)->content($media, 'en', 'en'))->toThrow(RuntimeException::class)
        ->and(app(MediaRenderData::class)->openGraph($media))->toBeNull();
});

test('audit filtering accepts file and source operations and the media entity', function () {
    expect(AdminAuditLogger::operations())->toContain(
        'media.file.add', 'media.file.replace', 'media.file.delete', 'media.source.update', 'media.source.delete',
    )->and(AdminAuditLogger::entityTypes())->toContain('media');
});
