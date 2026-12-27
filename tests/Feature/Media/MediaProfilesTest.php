<?php

use App\Services\Admin\AdminAuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Template\Enums\CmsPresentation;
use Modules\Core\Template\Models\CmsTemplate;
use Modules\Core\Template\Services\TemplatePresentationResolver;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaRenderData;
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

test('width selects the content slot and formats share its dimensions', function () {
    $id = $this->media->id;
    $manager = $this->manager;
    $jpg = $manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload());
    $small = $manager->addFile($id, MediaProfile::Content, MediaFixtures::pngUpload('wide.png', 17, 4));
    expect($jpg->variant_key)->toBe('default')->and($jpg->version)->toBe(1)
        ->and($small->variant_key)->toBe('w17');
    expect(fn () => $manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload()))->toThrow(MediaOperationException::class, 'slot-occupied');
    expect(fn () => $manager->replaceFile($id, $small->id, MediaFixtures::pngUpload()))->toThrow(MediaOperationException::class, 'dimensions');
    expect(fn () => $manager->deleteFile($id, $jpg->id))->toThrow(MediaOperationException::class, 'default-required');
    $manager->deleteFile($id, $small->id);
    expect(Storage::disk('media')->exists($small->storage_key))->toBeFalse();
});

test('crossed dimensions reject additions and replacements against existing slots', function () {
    $id = $this->media->id;
    $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::pngUpload('wide.png', 17, 4));
    $default = $this->media->files()->where('variant_key', 'default')->sole();

    expect(fn () => $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::pngUpload('tall.png', 1, 5)))
        ->toThrow(MediaOperationException::class, 'dimensions')
        ->and(fn () => $this->manager->replaceFile($id, $default->id, MediaFixtures::pngUpload('same-width.png', 17, 4)))
        ->toThrow(MediaOperationException::class, 'dimensions');
});

test('open graph supports audited file mutations without leaking disk keys', function () {
    $id = $this->media->id;
    $file = $this->manager->addFile($id, MediaProfile::OpenGraph, MediaFixtures::jpegUpload());
    $new = $this->manager->replaceFile($id, $file->id, MediaFixtures::pngUpload());
    expect($new->version)->toBe(2)->and($new->variant_key)->toBe('default')
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeFalse();
    $this->manager->deleteFile($id, $file->id);
    $events = DB::table('admin_audit_events')->where('operation', 'like', 'media.file.%')->orderBy('id')->get();
    expect($events->pluck('operation')->all())->toBe(['media.file.add', 'media.file.replace', 'media.file.delete'])
        ->and($events->toJson())->not->toContain('storage_key', $new->storage_key, 'storage_disk');
});

test('profile additions respect aggregate capacity before writing', function (string $limit) {
    config(['media.limits.'.$limit => $limit === 'files' ? 1 : strlen(MediaFixtures::png())]);
    $keys = Storage::disk('media')->allFiles();
    expect(fn () => $this->manager->addFile($this->media->id, MediaProfile::OpenGraph, MediaFixtures::gifUpload()))
        ->toThrow(MediaOperationException::class);
    expect(Storage::disk('media')->allFiles())->toBe($keys);
})->with(['files', 'total_bytes']);

test('picture uses a default fallback and sources for formats only available at smaller widths', function () {
    $media = $this->media;
    $fallback = $this->manager->replace($media->id, MediaFixtures::pngUpload('large.png', 9, 6));
    $source = $this->manager->addFile($media->id, MediaProfile::Content, MediaFixtures::jpegUpload());
    $render = app(MediaRenderData::class);
    expect($render->openGraph($media))->toBeNull();
    $html = view('cms-template-base::public.media.picture', ['media' => $media, 'locale' => 'en'])->render();
    expect($html)->toContain('<picture>', 'type="image/jpeg"', $source->storage_key.'?v=1 1w', $fallback->storage_key.'?v=2 9w', 'sizes="100vw"', 'alt=""', 'width="9"', 'height="6"')->not->toContain('title=');
    $og = $this->manager->addFile($media->id, MediaProfile::OpenGraph, MediaFixtures::gifUpload());
    expect($render->openGraph($media->fresh()))->toMatchArray(['type' => 'image/gif', 'width' => 1, 'height' => 1, 'alt' => ''])
        ->and($render->openGraph($media->fresh())['url'])->toContain($og->storage_key);
    $media->setRelation('files', new Collection);
    expect($render->content($media, 'en', null))->toBeNull()
        ->and(trim(view('cms-template-base::public.media.picture', ['media' => $media, 'locale' => 'en'])->render()))->toBe('');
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

test('picture exposes title, sizes, loading and decoding while decoratives omit title', function () {
    $labeled = $this->manager->create(MediaFixtures::jpegUpload(), false, ['en' => ['alt' => 'A cat', 'title' => 'Cat photo']]);
    $html = view('cms-template-base::public.media.picture', [
        'media' => $labeled, 'locale' => 'en',
        'options' => ['sizes' => '(min-width: 768px) 50vw', 'loading' => 'eager', 'decoding' => 'sync'],
    ])->render();
    $defaults = view('cms-template-base::public.media.picture', [
        'media' => $labeled, 'locale' => 'en', 'options' => ['loading' => null],
        'sizes' => '50vw', 'loading' => 'eager', 'decoding' => 'sync',
    ])->render();

    expect($html)->toContain('alt="A cat"', 'title="Cat photo"', 'sizes="(min-width: 768px) 50vw"', 'loading="eager"', 'decoding="sync"')
        ->and($defaults)->toContain('sizes="100vw"', 'decoding="async"')
        ->not->toContain('sizes="50vw"', 'loading=', 'decoding="sync"');
});

test('the legacy replacement targets the original default row deterministically', function () {
    $id = $this->media->id;
    $original = $this->media->files()->where('variant_key', 'default')->sole();
    $this->manager->addFile($id, MediaProfile::Content, MediaFixtures::jpegUpload());

    $replaced = $this->manager->replace($id, MediaFixtures::webpUpload());

    expect($replaced->id)->toBe($original->id)
        ->and($replaced->format)->toBe('webp')
        ->and($this->media->files()->where('variant_key', 'default')->where('format', 'jpg')->count())->toBe(1);
});

test('the public picture ignores non-content profiles', function () {
    $before = view('cms-template-base::public.media.picture', ['media' => $this->media, 'locale' => 'en'])->render();
    $this->manager->addFile($this->media->id, MediaProfile::OpenGraph, MediaFixtures::jpegUpload());
    $after = view('cms-template-base::public.media.picture', ['media' => $this->media->fresh(), 'locale' => 'en'])->render();

    expect($after)->toBe($before);
});

test('render data propagates an unavailable disk URL instead of inventing a path', function () {
    $file = new MediaFile([
        'profile' => 'content', 'variant_key' => 'default', 'format' => 'png', 'mime_type' => 'image/png',
        'width' => 1, 'height' => 1, 'storage_disk' => 'missing-disk', 'storage_key' => 'abc/content/default.png', 'version' => 1,
    ]);
    $media = new Media(['is_decorative' => true]);
    $media->setRelation('files', new Collection([$file]));
    expect(fn () => app(MediaRenderData::class)->content($media, 'en', 'en'))->toThrow(RuntimeException::class)
        ->and(app(MediaRenderData::class)->openGraph($media))->toBeNull();
});

test('audit filtering accepts file operations and the media entity', function () {
    expect(AdminAuditLogger::operations())->toContain('media.file.add', 'media.file.replace', 'media.file.delete')
        ->and(AdminAuditLogger::entityTypes())->toContain('media');
});
