<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $text('admin.media.edit') }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin/page-edit.js'])
</head>
<body>
@include('cms-template-base::system.admin._navbar')
<main class="c-adminshell">
    <h1>{{ $text('admin.media.edit') }}</h1>
    @include('cms-template-base::system.admin._alerts')
    @if($urlWarning !== null)
        <p class="c-adminalert c--warning" role="alert">{{ $urlWarning }}</p>
    @endif

    @php($file = $media->files->first())
    @if($file !== null)
        <section class="c-adminsection">
            <h2>{{ $text('admin.media.current-file') }}</h2>
            <div class="c-adminmedia">
                @if($url !== null)
                    <img class="c-adminmedia__preview" src="{{ $url }}" alt="{{ $media->localized($defaultLocale, $defaultLocale)['alt'] }}">
                @endif
                <p>{{ $file->original_name }} · {{ strtoupper($file->format) }} · {{ $file->width }}×{{ $file->height }} · {{ $file->humanSize() }}</p>
            </div>
        </section>
    @endif

    @php($activeLocale = old('locale', $defaultLocale))
    @if(! $languages->contains('locale', $activeLocale))
        @php($activeLocale = $languages->first()?->locale)
    @endif

    <section class="c-adminsection c-admintranslations js-page-edit" data-page-edit data-active-locale="{{ $activeLocale }}">
        <h2>{{ $text('admin.media.language') }}</h2>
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

    <section class="c-adminsection">
        <h2>{{ $text('admin.media.replace') }}</h2>
        <form class="c-adminform" method="POST" action="{{ route('admin.media.replace', $media->id) }}" enctype="multipart/form-data">
            @csrf
            <label for="replacement">{{ $text('admin.media.replace') }}</label>
            <input id="replacement" name="file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required>
            <p class="c-adminform__help">{{ $text('admin.media.replace-help') }}</p>
            <button class="c-adminbutton" type="submit">{{ $text('admin.media.replace') }}</button>
        </form>
    </section>

    <section class="c-adminsection">
        <h2>{{ $text('admin.media.delete') }}</h2>
        <p class="c-adminform__help">{{ $text('admin.media.delete-confirm') }}</p>
        <div class="c-adminactions">
            <form method="POST" action="{{ route('admin.media.delete', $media->id) }}">
                @csrf
                <label for="confirm-delete"><input id="confirm-delete" name="confirm_delete" type="checkbox" value="1" required> {{ $text('admin.media.delete-confirm-checkbox') }}</label>
                <button class="c-adminbutton c--danger" type="submit">{{ $text('admin.media.delete') }}</button>
            </form>
        </div>
    </section>
</main>
</body>
</html>
