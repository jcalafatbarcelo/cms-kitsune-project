@if($embed->type === 'media.image' && ! $embed->degraded && is_array($embed->payload))
    @include('cms-template-base::public.embed.media-image', ['embed' => $embed])
@else
    <span data-embed-type="{{ $embed->type }}" data-embed-variant="{{ $embed->variant }}"@if($embed->degraded) data-embed-degraded="1"@endif>{{ $templateUi->text($effectiveTemplate, $presentationTemplate, 'embed.default.placeholder', $locale) }}</span>
@endif
