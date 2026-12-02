<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Pages\Services\PageManager;

uses(RefreshDatabase::class);

test('media is valid as a root page slug without a reserved delivery prefix', function () {
    $pages = app(PageManager::class);
    $translation = $pages->create('en', 'media', 'Media', name: 'Media');

    expect($translation->slug)->toBe('media')
        ->and($translation->page->fresh()->parent_id)->toBeNull();

    $pages->publish($translation->page_id, 'en');

    $this->get('/media')->assertOk()->assertSee('Media');
});
