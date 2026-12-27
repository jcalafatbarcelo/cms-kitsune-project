@inject('renderer', 'Modules\Media\Services\MediaRenderData')
@php
    $image = $renderer->content($media, $locale, $defaultLocale ?? null);
    $options = $options ?? [];
    $loadingMode = array_key_exists('loading', $options) ? $options['loading'] : 'lazy';
    $decoding = $options['decoding'] ?? 'async';
@endphp
@if($image !== null)
    <picture>
        @foreach($image['sources'] as $source)
            <source @if($source['media'] !== null) media="{{ $source['media'] }}" @endif type="{{ $source['type'] }}" srcset="{{ $source['srcset'] }}">
        @endforeach
        <img src="{{ $image['fallback']['src'] }}" width="{{ $image['fallback']['width'] }}" height="{{ $image['fallback']['height'] }}" alt="{{ $image['alt'] }}"@if($image['title'] !== null) title="{{ $image['title'] }}"@endif @if(in_array($loadingMode, ['lazy', 'eager'], true)) loading="{{ $loadingMode }}"@endif decoding="{{ $decoding }}">
    </picture>
@endif
