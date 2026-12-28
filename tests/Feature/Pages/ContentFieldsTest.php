<?php

use App\Services\Admin\SuperAdminBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Pages\Enums\ContentFieldType;
use Modules\Pages\Exceptions\PageOperationException;
use Modules\Pages\Models\Page;
use Modules\Pages\Models\PageTranslationContent;
use Modules\Pages\Services\ContentTypeRegistry;
use Modules\Pages\Services\PageManager;
use Tests\Support\MediaFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('media', ['url' => 'https://example.test/media']);
});

test('rich-text and system.static declare their typed fields', function () {
    $registry = app(ContentTypeRegistry::class);

    $richText = $registry->get('rich-text');
    expect(array_map(fn ($field) => [$field->key, $field->type], $richText->fields()))->toBe([
        ['hero.media', ContentFieldType::Media],
        ['body.content', ContentFieldType::RichText],
    ])
        ->and($richText->field('hero.media')->required)->toBeFalse()
        ->and($richText->field('body.content')->required)->toBeFalse();

    $static = $registry->get('system.static');
    expect(array_map(fn ($field) => [$field->key, $field->type], $static->fields()))->toBe([
        ['heading', ContentFieldType::Text],
        ['message', ContentFieldType::Text],
        ['image', ContentFieldType::Media],
    ])
        ->and($static->isSystem())->toBeTrue()
        ->and($registry->selectable())->not->toHaveKey('system.static');
});

test('saveFields persists text, rich-text and media fields atomically', function () {
    $media = MediaFixtures::seedMedia(['alt' => 'Hero']);
    $pages = app(PageManager::class);
    $page = $pages->create('en', 'about', 'About', name: 'About');

    $pages->saveFields($page->page_id, 'en', 'about', 'About', [
        'hero.media' => $media->public_id,
        'body.content' => '<p>Hello <strong>world</strong></p>',
    ]);

    expect(PageTranslationContent::query()->where('page_translation_id', $page->id)->where('key', 'hero.media')->sole()->content)->toBe($media->public_id)
        ->and(PageTranslationContent::query()->where('page_translation_id', $page->id)->where('key', 'body.content')->sole()->content)->toBe('<p>Hello <strong>world</strong></p>');
});

test('saveFields rejects an undeclared key without partial changes', function () {
    $pages = app(PageManager::class);
    $page = $pages->create('en', 'about', 'About', name: 'About');

    expect(fn () => $pages->saveFields($page->page_id, 'en', 'renamed', 'Renamed', [
        'body.content' => '<p>Safe</p>',
        'unknown.field' => 'x',
    ]))->toThrow(PageOperationException::class, 'not declared');

    expect($page->fresh()->slug)->toBe('about')
        ->and(PageTranslationContent::query()->where('page_translation_id', $page->id)->count())->toBe(0);
});

test('saveFields rejects HTML in a text field', function () {
    $page = Page::query()->where('content_type', 'system.static')->first();
    $pages = app(PageManager::class);

    expect(fn () => $pages->saveFields($page->id, 'en', 'home', 'Under construction', [
        'heading' => '<script>alert(1)</script>',
        'message' => 'Safe',
    ]))->toThrow(PageOperationException::class, 'unsupported content');
});

test('page edit remains available when a selected media disk has no public URL', function () {
    $this->withoutVite();
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $media = MediaFixtures::seedMedia(['alt' => 'Hero']);
    $pages = app(PageManager::class);
    $page = $pages->create('en', 'about', 'About', name: 'About');
    $pages->saveFields($page->page_id, 'en', 'about', 'About', ['hero.media' => $media->public_id]);
    config(['filesystems.disks.media.url' => null]);

    $this->actingAs($admin)->get('/admin/pages/'.$page->page_id)
        ->assertOk()
        ->assertSee('About');
});

test('saveFields rejects a media reference that does not exist', function () {
    $pages = app(PageManager::class);
    $page = $pages->create('en', 'about', 'About', name: 'About');

    expect(fn () => $pages->saveFields($page->page_id, 'en', 'about', 'About', [
        'hero.media' => str_repeat('0', 26),
    ]))->toThrow(PageOperationException::class, 'does not exist')
        ->and(PageTranslationContent::query()->where('page_translation_id', $page->id)->count())->toBe(0);
});

test('system.static renders heading, message and image instead of the Base fallback', function () {
    $page = Page::query()->where('content_type', 'system.static')->first();
    $media = MediaFixtures::seedMedia(['alt' => 'Construction']);

    app(PageManager::class)->saveFields($page->id, 'en', 'home', 'Under construction', [
        'heading' => 'Welcome',
        'message' => 'Hello world',
        'image' => $media->public_id,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('<h1>Welcome</h1>', false)
        ->assertSee('Hello world')
        ->assertSee('<picture>', false)
        ->assertSee('alt="Construction"', false);
});

test('system.static falls back to the Base catalog when heading and message are empty', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Under construction')
        ->assertSee('This site is being prepared.');
});

test('a media field without a value renders nothing', function () {
    $page = Page::query()->where('content_type', 'system.static')->first();

    app(PageManager::class)->saveFields($page->id, 'en', 'home', 'Under construction', [
        'heading' => 'Welcome',
        'message' => 'Hi',
        'image' => '',
    ]);

    $this->get('/')->assertOk()->assertDontSee('<picture>', false);
});

test('a deleted media reference degrades to the placeholder', function () {
    $page = Page::query()->where('content_type', 'system.static')->first();
    $media = MediaFixtures::seedMedia(['alt' => 'Construction']);
    $publicId = $media->public_id;

    app(PageManager::class)->saveFields($page->id, 'en', 'home', 'Under construction', [
        'heading' => 'Welcome',
        'message' => 'Hi',
        'image' => $publicId,
    ]);
    MediaFixtures::removeMedia($media);

    $this->get('/')
        ->assertOk()
        ->assertSee('data-embed-degraded="1"', false)
        ->assertDontSee('<picture>', false);
});

test('rich-text renders an optional hero.media and the body content with embeds', function () {
    $media = MediaFixtures::seedMedia(['alt' => 'Hero']);
    $pages = app(PageManager::class);
    $page = $pages->create('en', 'about', 'About', name: 'About');

    $pages->saveFields($page->page_id, 'en', 'about', 'About', [
        'hero.media' => $media->public_id,
        'body.content' => '<p>Body text</p>',
    ]);
    $pages->publish($page->page_id, 'en');

    $this->get('/about')
        ->assertOk()
        ->assertSee('<picture>', false)
        ->assertSee('<p>Body text</p>', false);
});

test('a multiline text field preserves line breaks', function () {
    $page = Page::query()->where('content_type', 'system.static')->first();
    $pages = app(PageManager::class);

    $pages->saveFields($page->id, 'en', 'home', 'Under construction', [
        'heading' => 'Welcome',
        'message' => "First line\nSecond line",
    ]);

    expect(PageTranslationContent::query()->where('page_translation_id', $page->id)->where('key', 'message')->sole()->content)
        ->toBe("First line\nSecond line");
});
