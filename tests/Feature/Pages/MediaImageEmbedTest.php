<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Pages\Services\EmbedTypeRegistry;
use Modules\Pages\Services\MediaImageResolver;
use Modules\Pages\Services\PageManager;
use Tests\Support\MediaFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('media', ['url' => 'https://example.test/media']);
});

test('the media.image embed type is registered with a single default variant', function () {
    $type = app(EmbedTypeRegistry::class)->get('media.image');

    expect($type->identifier())->toBe('media.image')
        ->and($type->variants())->toBe(['default'])
        ->and($type->defaultVariant())->toBe('default');
});

test('media.image resolves a public_id into a typed localized payload', function () {
    $media = MediaFixtures::seedMedia(['alt' => 'A cat', 'title' => 'Cat photo']);

    $payload = app(MediaImageResolver::class)->resolve($media->public_id, 'en', 'en');

    expect($payload)->not->toBeNull()
        ->and($payload['public_id'])->toBe($media->public_id)
        ->and($payload['alt'])->toBe('A cat')
        ->and($payload['title'])->toBe('Cat photo')
        ->and($payload['fallback'])->toHaveKey('src')
        ->and($payload['sources'])->toBeArray();
});

test('media.image degrades when the media does not exist or was deleted', function () {
    expect(app(MediaImageResolver::class)->resolve('01J000000000000000000000', 'en', 'en'))->toBeNull();

    $media = MediaFixtures::seedMedia(['alt' => 'A cat']);
    $publicId = $media->public_id;
    MediaFixtures::removeMedia($media);

    expect(app(MediaImageResolver::class)->resolve($publicId, 'en', 'en'))->toBeNull();
});

test('a media.image embed renders the picture partial and not the marker', function () {
    $media = MediaFixtures::seedMedia(['alt' => 'A cat']);

    $pages = app(PageManager::class);
    $page = $pages->create('en', 'about', 'About', name: 'About');
    $pages->setContent($page->page_id, 'en', 'body.content', '<p>Before</p><cms-embed data-type="media.image" data-ref="'.$media->public_id.'" data-variant="default"></cms-embed><p>After</p>');
    $pages->publish($page->page_id, 'en');

    $this->get('/about')
        ->assertOk()
        ->assertDontSee('<cms-embed', false)
        ->assertSee('<picture>', false)
        ->assertSee('alt="A cat"', false)
        ->assertSee('Before')
        ->assertSee('After');
});

test('a media.image embed for a deleted media degrades to the placeholder', function () {
    $media = MediaFixtures::seedMedia(['alt' => 'A cat']);
    $publicId = $media->public_id;
    MediaFixtures::removeMedia($media);

    $pages = app(PageManager::class);
    $page = $pages->create('en', 'about', 'About', name: 'About');
    $pages->setContent($page->page_id, 'en', 'body.content', '<cms-embed data-type="media.image" data-ref="'.$publicId.'" data-variant="default"></cms-embed>');
    $pages->publish($page->page_id, 'en');

    $this->get('/about')
        ->assertOk()
        ->assertDontSee('<cms-embed', false)
        ->assertSee('data-embed-degraded="1"', false)
        ->assertSee('data-embed-type="media.image"', false)
        ->assertDontSee('<picture>', false);
});
