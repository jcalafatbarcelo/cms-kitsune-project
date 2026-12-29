<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $text('admin.media.create') }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin/page-edit.js', 'resources/js/admin/media-upload.js'])
</head>
<body>
@include('cms-template-base::system.admin._navbar')
<main class="c-adminshell">
    <p><a href="{{ route('admin.media.index') }}">← {{ $text('admin.media.title') }}</a></p>
    <h1>{{ $text('admin.media.create') }}</h1>
    @include('cms-template-base::system.admin._alerts')

    @php($activeLocale = old('locale', $defaultLocale))
    @if(! $languages->contains('locale', $activeLocale))
        @php($activeLocale = $languages->first()?->locale)
    @endif

    <form class="c-adminform c--contents" method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="locale" value="{{ $activeLocale }}" data-active-locale-input>

        <section class="c-adminpanel">
            <header class="c-adminpanel__header">
                <h2>{{ $text('admin.media.original-file') }}</h2>
                <p class="c-adminpanel__help">{{ $uploadHelp }}</p>
            </header>
            <div class="c-admindropzone" data-media-dropzone data-media-multiple-message="{{ $text('admin.media.errors.multiple-files') }}">
                <label class="c-adminbutton c--secondary" for="create-file">{{ $text('admin.media.choose-file') }}</label>
                <input class="c-admindropzone__input" id="create-file" name="file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required data-media-file-input>
                <p class="c-admindropzone__hint">{{ $text('admin.media.dropzone-help') }}</p>
                <p class="c-admindropzone__name" data-media-file-name aria-live="polite"></p>
                <p class="c-admindropzone__error" data-media-file-error role="alert"></p>
            </div>
            <input type="hidden" name="decorative" value="0">
            <label for="decorative"><input id="decorative" name="decorative" type="checkbox" value="1" @checked(old('decorative'))> {{ $text('admin.media.decorative') }}</label>
            <p class="c-adminform__help">{{ $text('admin.media.decorative-help') }}</p>
        </section>

        <section class="c-adminpanel" data-media-sources>
            <header class="c-adminpanel__header">
                <h2>{{ $text('admin.media.sources') }}</h2>
                <p class="c-adminpanel__help">{{ $text('admin.media.sources-help') }}</p>
            </header>
            @php($oldSources = old('sources', []))
            @php($sourceBlocks = is_array($oldSources) && $oldSources !== [] ? array_values($oldSources) : [['breakpoint' => 'sm']])
            @php($optionValues = array_column($sourceOptions, 'value'))
            <div class="c-adminsource__list" data-media-source-list>
                @foreach($sourceBlocks as $index => $block)
                    @php($oldBreakpoint = is_array($block) && is_string($block['breakpoint'] ?? null) ? $block['breakpoint'] : 'sm')
                    <fieldset class="c-adminfieldset" data-media-source data-source-index="{{ $index }}">
                        <legend>{{ $text('admin.media.variant') }} <span data-source-number>{{ $loop->iteration }}</span></legend>
                        <label for="source-{{ $index }}-breakpoint">{{ $text('admin.media.breakpoint') }}</label>
                        <select id="source-{{ $index }}-breakpoint" name="sources[{{ $index }}][breakpoint]" data-media-breakpoint-select>
                            @if(! in_array($oldBreakpoint, $optionValues, true))
                                <option value="{{ $oldBreakpoint }}" selected>{{ $oldBreakpoint }}</option>
                            @endif
                            @foreach($sourceOptions as $option)
                                <option value="{{ $option['value'] }}" @selected($oldBreakpoint === $option['value'])>{{ $option['value'] }}@if($option['mediaQuery'] !== null) — {{ $option['mediaQuery'] }}@else — {{ $text('admin.media.source-none') }}@endif</option>
                            @endforeach
                        </select>
                        <div class="c-admindropzone" data-media-dropzone data-media-multiple-message="{{ $text('admin.media.errors.multiple-files') }}">
                            <label class="c-adminbutton c--secondary" for="source-{{ $index }}-file">{{ $text('admin.media.choose-file') }}</label>
                            <input class="c-admindropzone__input" id="source-{{ $index }}-file" name="sources[{{ $index }}][file]" type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-media-file-input>
                            <p class="c-admindropzone__hint">{{ $text('admin.media.dropzone-help') }}</p>
                            <p class="c-admindropzone__name" data-media-file-name aria-live="polite"></p>
                            <p class="c-admindropzone__error" data-media-file-error role="alert"></p>
                        </div>
                        <div class="c-adminactions">
                            <button class="c-adminbutton c--danger" type="button" data-media-remove-variant hidden>{{ $text('admin.media.remove-variant') }}</button>
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <div class="c-adminactions">
                <button class="c-adminbutton c--secondary" type="button" data-media-add-variant hidden>{{ $text('admin.media.add-variant') }}</button>
            </div>
        </section>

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

            @foreach($languages as $language)
                @php($oldAlt = old('translations.'.$language->locale.'.alt'))
                @php($oldTitle = old('translations.'.$language->locale.'.title'))
                <fieldset class="c-adminfieldset c-admintabs__panel" id="media-translation-panel-{{ $language->id }}" @if($languages->count() <= 6) role="tabpanel" aria-labelledby="media-translation-tab-{{ $language->id }}" @endif data-translation-panel="{{ $language->locale }}">
                    <legend>{{ $language->native_name }} ({{ $language->locale }})</legend>
                    <label for="alt-{{ $language->id }}">{{ $text('admin.media.alt') }}</label>
                    <input id="alt-{{ $language->id }}" name="translations[{{ $language->locale }}][alt]" maxlength="255" value="{{ is_string($oldAlt) ? $oldAlt : '' }}">
                    <label for="title-{{ $language->id }}">{{ $text('admin.media.image-title') }}</label>
                    <input id="title-{{ $language->id }}" name="translations[{{ $language->locale }}][title]" maxlength="255" value="{{ is_string($oldTitle) ? $oldTitle : '' }}">
                </fieldset>
            @endforeach
        </section>

        <div class="c-adminactions">
            <button class="c-adminbutton" type="submit">{{ $text('admin.media.upload') }}</button>
        </div>
    </form>
</main>
@include('cms-template-base::system.admin._footer')
</body>
</html>
