@inject('renderer', 'Modules\Media\Services\MediaRenderData')
@php
    $image = $renderer->content($media, $locale, $defaultLocale ?? null);
    $options = $options ?? [];
    $sizes = $options['sizes'] ?? '100vw';
    $loadingMode = array_key_exists('loading', $options) ? $options['loading'] : 'lazy';
    $decoding = $options['decoding'] ?? 'async';
@endphp
@if($image !== null)
    <picture>
        @foreach($image['sources'] as $source)
            <source type="{{ $source['type'] }}" srcset="{{ $source['srcset'] }}" sizes="{{ $sizes }}">
        @endforeach
        <img src="{{ $image['fallback']['src'] }}" srcset="{{ $image['fallback']['srcset'] }}" sizes="{{ $sizes }}"
             width="{{ $image['fallback']['width'] }}" height="{{ $image['fallback']['height'] }}" alt="{{ $image['alt'] }}"
             @if($image['title'] !== null) title="{{ $image['title'] }}" @endif
             @if(in_array($loadingMode, ['lazy', 'eager'], true)) loading="{{ $loadingMode }}" @endif decoding="{{ $decoding }}">
    </picture>
@endif
