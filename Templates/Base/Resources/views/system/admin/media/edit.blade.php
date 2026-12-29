<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $text('admin.media.edit') }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin/page-edit.js', 'resources/js/admin/media-upload.js'])
</head>
<body>
@include('cms-template-base::system.admin._navbar')
<main class="c-adminshell">
    <p><a href="{{ route('admin.media.index') }}">← {{ $text('admin.media.title') }}</a></p>
    <h1>{{ $text('admin.media.edit') }}</h1>
    @include('cms-template-base::system.admin._alerts')
    @if($urlWarning !== null)
        <p class="c-adminalert c--warning" role="alert">{{ $urlWarning }}</p>
    @endif

    <section class="c-adminpanel">
        <header class="c-adminpanel__header">
            <h2>{{ $text('admin.media.files') }}</h2>
            <p class="c-adminpanel__help">{{ $text('admin.media.replace-help') }}</p>
        </header>
        <div class="c-adminsource__list">
            @foreach($sources as $source)
                @php($isDefaultSource = $source->key === 'default')
                <section class="c-adminsource" aria-labelledby="source-heading-{{ $source->id }}">
                    <header class="c-adminsource__header">
                        <h3 class="c-adminsource__title" id="source-heading-{{ $source->id }}">
                            {{ $text('admin.media.'.$source->profile) }} · {{ $source->key }}@if($source->mediaQuery() !== null) — {{ $source->mediaQuery() }}@elseif($source->key === 'none') — {{ $text('admin.media.source-none') }}@endif
                        </h3>
                        <p class="c-adminsource__meta">
                            @if($isDefaultSource)
                                {{ $text('admin.media.original') }}
                            @else
                                {{ $text('admin.media.priority') }}: {{ $source->priority }}
                            @endif
                        </p>
                    </header>
                    <ul class="c-adminfilelist">
                        @foreach($source->files->sortBy('id') as $file)
                            <li class="c-adminfilelist__item">
                                <div class="c-adminfilelist__thumb">
                                    @isset($urls[$file->id])
                                        <img src="{{ $urls[$file->id] }}" alt="" width="56" height="56" loading="lazy">
                                    @endisset
                                </div>
                                <div class="c-adminfilelist__identity">
                                    <span class="c-adminfilelist__name">{{ $file->original_name }}</span>
                                    <span class="c-adminfilelist__slot">
                                        {{ $text('admin.media.'.$source->profile) }} · {{ $source->key }}@if($file->is_original) · {{ $text('admin.media.original') }}@endif
                                    </span>
                                </div>
                                <p class="c-adminfilelist__meta">
                                    <span>{{ strtoupper($file->format) }}</span>
                                    <span>{{ $file->width }}×{{ $file->height }}</span>
                                    <span>{{ $file->humanSize() }}</span>
                                </p>
                                <div class="c-adminfilelist__actions">
                                    <details class="c-admindisclosure">
                                        <summary aria-label="{{ $text('admin.media.replace') }}: {{ $file->original_name }} ({{ $source->key }})">{{ $text('admin.media.replace-action') }}</summary>
                                        <form class="c-adminform" method="POST" action="{{ route('admin.media.files.replace', [$media->id, $file->id]) }}" enctype="multipart/form-data">
                                            @csrf
                                            <div class="c-admindropzone" data-media-dropzone data-media-multiple-message="{{ $text('admin.media.errors.multiple-files') }}">
                                                <label class="c-adminbutton c--secondary" for="replace-file-{{ $file->id }}">{{ $text('admin.media.choose-file') }}</label>
                                                <input class="c-admindropzone__input" id="replace-file-{{ $file->id }}" name="file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required data-media-file-input>
                                                <p class="c-admindropzone__hint">{{ $text('admin.media.dropzone-help') }}</p>
                                                <p class="c-admindropzone__name" data-media-file-name aria-live="polite"></p>
                                                <p class="c-admindropzone__error" data-media-file-error role="alert"></p>
                                            </div>
                                            <button class="c-adminbutton" type="submit" aria-label="{{ $text('admin.media.replace') }}: {{ $file->original_name }} ({{ $source->key }})">{{ $text('admin.media.replace') }}</button>
                                        </form>
                                    </details>
                                    @unless($source->profile === 'content' && $source->key === 'default')
                                        <details class="c-admindisclosure">
                                            <summary aria-label="{{ $text('admin.media.remove-file') }}: {{ $file->original_name }} ({{ $source->key }})">{{ $text('admin.media.remove-action') }}</summary>
                                            <form class="c-adminform" method="POST" action="{{ route('admin.media.files.delete', [$media->id, $file->id]) }}">
                                                @csrf
                                                <label><input type="checkbox" name="confirm_delete" value="1" required> {{ $text('admin.media.remove-file') }}: {{ $file->original_name }}</label>
                                                <button class="c-adminbutton c--danger" type="submit" aria-label="{{ $text('admin.media.remove-file') }}: {{ $file->original_name }} ({{ $source->key }})">{{ $text('admin.media.remove-file') }}</button>
                                            </form>
                                        </details>
                                    @endunless
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @unless($isDefaultSource)
                        <div class="c-adminsource__actions">
                            <details class="c-admindisclosure">
                                <summary aria-label="{{ $text('admin.media.update-source') }}: {{ $source->key }}">{{ $text('admin.media.update-source-action') }}</summary>
                                <form class="c-adminform" method="POST" action="{{ route('admin.media.sources.update', [$media->id, $source->id]) }}">
                                    @csrf
                                    <label for="source-key-{{ $source->id }}">{{ $text('admin.media.breakpoint') }}</label>
                                    <select id="source-key-{{ $source->id }}" name="breakpoint">
                                        @foreach($sourceOptions as $option)
                                            <option value="{{ $option['value'] }}" @selected($source->key === $option['value'])>{{ $option['value'] }}@if($option['mediaQuery'] !== null) — {{ $option['mediaQuery'] }}@else — {{ $text('admin.media.source-none') }}@endif</option>
                                        @endforeach
                                    </select>
                                    <button class="c-adminbutton" type="submit">{{ $text('admin.media.update-source') }}</button>
                                </form>
                            </details>
                            <details class="c-admindisclosure">
                                <summary aria-label="{{ $text('admin.media.delete-source') }}: {{ $source->key }}">{{ $text('admin.media.delete-source') }}</summary>
                                <form class="c-adminform" method="POST" action="{{ route('admin.media.sources.delete', [$media->id, $source->id]) }}">
                                    @csrf
                                    <p class="c-adminform__help">{{ $text('admin.media.delete-source-confirm') }}</p>
                                    <label><input type="checkbox" name="confirm_delete" value="1" required> {{ $text('admin.media.delete-source-confirm-checkbox') }}</label>
                                    <button class="c-adminbutton c--danger" type="submit" aria-label="{{ $text('admin.media.delete-source') }}: {{ $source->key }}">{{ $text('admin.media.delete-source') }}</button>
                                </form>
                            </details>
                        </div>
                    @endunless
                </section>
            @endforeach
        </div>
    </section>

    <section class="c-adminpanel">
        <header class="c-adminpanel__header">
            <h2>{{ $text('admin.media.add-file') }}</h2>
            <p class="c-adminpanel__help">{{ $text('admin.media.add-file-help') }}</p>
        </header>
        <form class="c-adminform" method="POST" action="{{ route('admin.media.files.add', $media->id) }}" enctype="multipart/form-data" data-media-add-file>
            @csrf
            <label for="add-file-profile-{{ $media->id }}">{{ $text('admin.media.profile') }}</label>
            <select id="add-file-profile-{{ $media->id }}" name="profile" data-media-profile-select>
                @foreach(['content', 'opengraph'] as $profile)
                    <option value="{{ $profile }}">{{ $text('admin.media.'.$profile) }}</option>
                @endforeach
            </select>
            <label for="add-file-source-{{ $media->id }}">{{ $text('admin.media.source-key') }}</label>
            <select id="add-file-source-{{ $media->id }}" name="source_key" data-media-source-key-select>
                @foreach($sourceOptions as $option)
                    <option value="{{ $option['value'] }}" data-media-source-profile="content">{{ $option['value'] }}@if($option['mediaQuery'] !== null) — {{ $option['mediaQuery'] }}@else — {{ $text('admin.media.source-none') }}@endif @if($option['existing']) · {{ $text('admin.media.existing-source') }} @endif</option>
                @endforeach
                <option value="default" data-media-source-profile="opengraph">default</option>
            </select>
            <div class="c-admindropzone" data-media-dropzone data-media-multiple-message="{{ $text('admin.media.errors.multiple-files') }}">
                <label class="c-adminbutton c--secondary" for="add-file-{{ $media->id }}">{{ $text('admin.media.choose-file') }}</label>
                <input class="c-admindropzone__input" id="add-file-{{ $media->id }}" name="file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required data-media-file-input>
                <p class="c-admindropzone__hint">{{ $text('admin.media.dropzone-help') }}</p>
                <p class="c-admindropzone__name" data-media-file-name aria-live="polite"></p>
                <p class="c-admindropzone__error" data-media-file-error role="alert"></p>
            </div>
            <button class="c-adminbutton" type="submit">{{ $text('admin.media.add-file') }}</button>
        </form>
    </section>

    @php($activeLocale = old('locale', $defaultLocale))
    @if(! $languages->contains('locale', $activeLocale))
        @php($activeLocale = $languages->first()?->locale)
    @endif

    <section class="c-adminpanel c-admintranslations js-page-edit" data-page-edit data-active-locale="{{ $activeLocale }}">
        <header class="c-adminpanel__header">
            <h2>{{ $text('admin.media.language') }}</h2>
        </header>
        @if($languages->count() <= 6)
            <div class="c-admintabs" role="tablist" aria-label="{{ $text('admin.media.language') }}">
                @foreach($languages as $language)
                    <button class="c-admintabs__tab" type="button" role="tab" id="media-translation-tab-{{ $language->id }}" aria-controls="media-translation-panel-{{ $language->id }}" aria-selected="{{ $language->locale === $activeLocale ? 'true' : 'false' }}" data-translation-tab="{{ $language->locale }}">{{ $language->locale }} - {{ $language->native_name }}</button>
                @endforeach
            </div>
        @else
            <div class="c-adminlanguage-selector">
                <label for="media-language-search">{{ $text('admin.media.search-language') }}</label>
                <input id="media-language-search" type="search" data-language-search>
                <label for="media-language-locale">{{ $text('admin.media.current-language') }}</label>
                <select id="media-language-locale" data-language-select>
                    @foreach($languages as $language)
                        <option value="{{ $language->locale }}" @selected($language->locale === $activeLocale)>{{ $language->locale }} - {{ $language->native_name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <form class="c-adminform" method="POST" action="{{ route('admin.media.update', $media->id) }}">
            @csrf
            <input type="hidden" name="locale" value="{{ $activeLocale }}" data-active-locale-input>
            <input type="hidden" name="decorative" value="0">
            <label for="decorative"><input id="decorative" name="decorative" type="checkbox" value="1" @checked(old('decorative', $media->is_decorative))> {{ $text('admin.media.decorative') }}</label>
            <p class="c-adminform__help">{{ $text('admin.media.decorative-help') }}</p>
            @foreach($languages as $language)
                @php($translation = $media->translations->firstWhere('language_id', $language->id))
                @php($oldAlt = old('translations.'.$language->locale.'.alt'))
                @php($oldTitle = old('translations.'.$language->locale.'.title'))
                <fieldset class="c-adminfieldset c-admintabs__panel" id="media-translation-panel-{{ $language->id }}" @if($languages->count() <= 6) role="tabpanel" aria-labelledby="media-translation-tab-{{ $language->id }}" @endif data-translation-panel="{{ $language->locale }}">
                    <legend>{{ $language->native_name }} ({{ $language->locale }})</legend>
                    @php($preview = $previews[$language->id])
                    <div class="c-adminmedia" data-media-preview-locale="{{ $language->locale }}">
                        @if($url !== null)
                            <img class="c-adminmedia__preview" src="{{ $url }}" alt="{{ $preview['alt'] }}">
                        @endif
                        <dl class="c-adminmedia__meta">
                            <dt>{{ $text('admin.media.preview') }}</dt>
                            <dd>{{ $language->native_name }} ({{ $language->locale }})</dd>
                            <dt>{{ $text('admin.media.effective-alt') }}</dt>
                            <dd>
                                {{ $preview['alt'] }}
                                @if($preview['alt_fallback'])
                                    <span class="c-adminbadge c--home">{{ $text('admin.media.fallback-from') }}</span>
                                @endif
                                @if($media->is_decorative)
                                    <span class="c-adminbadge c--unpublished">{{ $text('admin.media.decorative') }}</span>
                                @endif
                            </dd>
                            <dt>{{ $text('admin.media.effective-title') }}</dt>
                            <dd>
                                {{ $preview['title'] ?? '—' }}
                                @if($preview['title_fallback'])
                                    <span class="c-adminbadge c--home">{{ $text('admin.media.fallback-from') }}</span>
                                @endif
                            </dd>
                        </dl>
                    </div>
                    <label for="alt-{{ $language->id }}">{{ $text('admin.media.alt') }}</label>
                    <input id="alt-{{ $language->id }}" name="translations[{{ $language->locale }}][alt]" maxlength="255" value="{{ is_string($oldAlt) ? $oldAlt : $translation?->alt }}">
                    <label for="title-{{ $language->id }}">{{ $text('admin.media.image-title') }}</label>
                    <input id="title-{{ $language->id }}" name="translations[{{ $language->locale }}][title]" maxlength="255" value="{{ is_string($oldTitle) ? $oldTitle : $translation?->title }}">
                </fieldset>
            @endforeach
            <button class="c-adminbutton" type="submit">{{ $text('admin.media.save') }}</button>
        </form>
    </section>

    <section class="c-adminpanel c--danger">
        <header class="c-adminpanel__header">
            <h2>{{ $text('admin.media.delete') }}</h2>
            <p class="c-adminpanel__help">{{ $text('admin.media.delete-confirm') }}</p>
        </header>
        <details class="c-admindisclosure">
            <summary>{{ $text('admin.media.delete') }}</summary>
            <form class="c-adminform" method="POST" action="{{ route('admin.media.delete', $media->id) }}">
                @csrf
                <label for="confirm-delete"><input id="confirm-delete" name="confirm_delete" type="checkbox" value="1" required> {{ $text('admin.media.delete-confirm-checkbox') }}</label>
                <button class="c-adminbutton c--danger" type="submit">{{ $text('admin.media.delete') }}</button>
            </form>
        </details>
    </section>
</main>
@include('cms-template-base::system.admin._footer')
</body>
</html>
