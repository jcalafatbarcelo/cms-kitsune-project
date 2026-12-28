<!doctype html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $translation->title }}</title>
    @vite('resources/css/public.css')
</head>
<body>
<main>
    @if($content !== null)
        @if(($fields['hero.media'] ?? null) !== null)
            <x-cms-embed :embed="$fields['hero.media']" :effective-template="$effectiveTemplate" :locale="$locale" />
        @endif
        <article>{!! $content !!}</article>
    @else
        <h1>{{ $fields['heading'] ?? $templateUi->text($effectiveTemplate, $presentationTemplate, 'page.home.under-construction.heading', $locale) }}</h1>
        <p>{{ $fields['message'] ?? $templateUi->text($effectiveTemplate, $presentationTemplate, 'page.home.under-construction.message', $locale) }}</p>
        @if(($fields['image'] ?? null) !== null)
            <x-cms-embed :embed="$fields['image']" :effective-template="$effectiveTemplate" :locale="$locale" />
        @endif
    @endif
</main>
</body>
</html>
