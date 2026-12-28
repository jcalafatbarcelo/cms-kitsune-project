@php
    $value = (string) ($value ?? '');
    $option = $option ?? null;
    $name = $option['name'] ?? '';
    $url = $option['url'] ?? '';
    $inputId = 'media-field-input-'.$uid;
    $previewId = 'media-field-preview-'.$uid;
    $labelId = 'media-field-label-'.$uid;
    $selectTextId = 'media-field-select-'.$uid;
@endphp
<div class="c-adminmediafield" data-media-field>
    <label id="{{ $labelId }}" for="{{ $inputId }}">{{ $text($field->labelKey) }}</label>
    <input id="{{ $inputId }}" type="hidden" name="{{ $fieldName }}" value="{{ $value }}" data-media-field-input>
    <span class="c-adminmediafield__preview" id="{{ $previewId }}" data-media-field-preview @if($url === '') hidden @endif>
        <img class="c-adminmediafield__thumb" src="{{ $url }}" alt="" data-media-field-thumb @if($url === '') hidden @endif>
        <span class="c-adminmediafield__name" data-media-field-name>{{ $name }}</span>
    </span>
    <span class="c-adminmediafield__actions">
        <button type="button" class="c-adminbutton c--secondary" data-media-field-open aria-controls="{{ $previewId }}" aria-haspopup="dialog" aria-labelledby="{{ $labelId }} {{ $selectTextId }}"><span id="{{ $selectTextId }}">{{ $text('admin.media.select') }}</span></button>
        @if(! $field->required)
            <button type="button" class="c-adminbutton c--secondary" data-media-field-remove @if($value === '') hidden @endif>{{ $text('admin.media.clear') }}</button>
        @endif
    </span>
</div>
