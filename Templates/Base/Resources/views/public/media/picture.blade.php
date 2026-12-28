@inject('renderer', 'Modules\Media\Services\MediaRenderData')
@php
    $image = $renderer->content($media, $locale, $defaultLocale ?? null);
    $options = $options ?? [];
@endphp
@if($image !== null)
    @include('cms-template-base::public.media.picture-image', ['image' => $image, 'options' => $options])
@endif
