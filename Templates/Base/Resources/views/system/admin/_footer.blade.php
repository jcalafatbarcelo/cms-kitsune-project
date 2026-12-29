<footer class="c-adminfooter">
    <div class="c-adminfooter__inner">
        <p class="c-adminfooter__copy">{{ $text('admin.footer.copy') }}</p>
        <p class="c-adminfooter__version">{{ $text('admin.footer.version') }} {{ $version === \App\Support\Version\CmsVersion::UNKNOWN ? $version : 'v'.$version }}</p>
    </div>
</footer>
