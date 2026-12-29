<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $text('admin.media.title') }}</title>
    @vite('resources/css/admin.css')
</head>
<body>
@include('cms-template-base::system.admin._navbar')
<main class="c-adminshell">
    <h1>{{ $text('admin.media.title') }}</h1>
    @include('cms-template-base::system.admin._alerts')
    @if($urlWarning !== null)
        <p class="c-adminalert c--warning" role="alert">{{ $urlWarning }}</p>
    @endif

    <p><a class="c-adminbutton" href="{{ route('admin.media.create') }}">{{ $text('admin.media.create') }}</a></p>

    <section class="c-adminsection">
        @if($media->isEmpty())
            <p class="c-adminshell__lead">{{ $text('admin.media.empty') }}</p>
        @else
            <div class="c-admintable" role="region" aria-label="{{ $text('admin.media.title') }}" tabindex="0">
                <table>
                    <thead>
                    <tr>
                        <th scope="col">{{ $text('admin.media.file') }}</th>
                        <th scope="col">{{ $text('admin.media.format') }}</th>
                        <th scope="col">{{ $text('admin.media.dimensions') }}</th>
                        <th scope="col">{{ $text('admin.media.size') }}</th>
                        <th scope="col">{{ $text('admin.pages.actions') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($media as $item)
                        @php($defaultSource = $item->sources->first(fn ($source) => $source->profile === 'content' && $source->key === 'default'))
                        @php($file = $defaultSource?->files->sortBy('id')->first())
                        @php($localized = $item->localized($defaultLocale, $defaultLocale))
                        <tr>
                            <td>
                                <div class="c-adminmedia">
                                    @if($file !== null)
                                        @if(isset($urls[$file->id]))
                                            <img class="c-adminmedia__thumb" src="{{ $urls[$file->id] }}" alt="{{ $localized['alt'] }}" width="48" height="48" loading="lazy">
                                        @endif
                                    @endif
                                    <span>{{ $file?->original_name }}</span>
                                </div>
                            </td>
                            <td>{{ $file === null ? '' : strtoupper($file->format) }}</td>
                            <td>{{ $file === null ? '' : $file->width.'×'.$file->height }}</td>
                            <td>{{ $file?->humanSize() }}</td>
                            <td><a href="{{ route('admin.media.edit', $item->id) }}">{{ $text('admin.media.edit') }}</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($media->hasPages())
                {{ $media->links() }}
            @endif
        @endif
    </section>
</main>
@include('cms-template-base::system.admin._footer')
</body>
</html>
