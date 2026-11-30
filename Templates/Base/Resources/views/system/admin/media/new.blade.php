<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $text('admin.media.create') }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin/page-edit.js'])
</head>
<body>
@include('cms-template-base::system.admin._navbar')
<main class="c-adminshell">
    <h1>{{ $text('admin.media.create') }}</h1>
    @include('cms-template-base::system.admin._alerts')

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

        <form class="c-adminform" method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="locale" value="{{ $activeLocale }}" data-active-locale-input>
            <label for="file">{{ $text('admin.media.file') }}</label>
            <input id="file" name="file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required>
            <p class="c-adminform__help">{{ $text('admin.media.upload-help') }}</p>
            <input type="hidden" name="decorative" value="0">
            <label for="decorative"><input id="decorative" name="decorative" type="checkbox" value="1" @checked(old('decorative'))> {{ $text('admin.media.decorative') }}</label>
            <p class="c-adminform__help">{{ $text('admin.media.decorative-help') }}</p>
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
            <button class="c-adminbutton" type="submit">{{ $text('admin.media.upload') }}</button>
        </form>
    </section>
</main>
</body>
</html>
