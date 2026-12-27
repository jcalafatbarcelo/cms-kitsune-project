export function bindDropzone(zone) {
    const input = zone.querySelector('[data-media-file-input]');
    const name = zone.querySelector('[data-media-file-name]');
    const error = zone.querySelector('[data-media-file-error]');

    if (!input) {
        return;
    }

    const show = () => {
        if (error) {
            error.textContent = '';
        }
        if (name) {
            name.textContent = input.files?.[0]?.name ?? '';
        }
    };

    zone.addEventListener('dragover', (event) => {
        event.preventDefault();
        zone.classList.add('is-dragover');
    });

    zone.addEventListener('dragleave', () => {
        zone.classList.remove('is-dragover');
    });

    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        zone.classList.remove('is-dragover');

        const files = event.dataTransfer?.files;

        if (!files || files.length === 0) {
            return;
        }

        if (files.length > 1) {
            input.value = '';
            if (name) {
                name.textContent = '';
            }
            if (error) {
                error.textContent = zone.dataset.mediaMultipleMessage ?? '';
            }

            return;
        }

        if (error) {
            error.textContent = '';
        }
        input.files = files;
        show();
    });

    input.addEventListener('change', show);
    show();
}

export function initializeMediaUploads(root = document) {
    root.querySelectorAll('[data-media-dropzone]').forEach((zone) => bindDropzone(zone));
}

if (typeof document !== 'undefined') {
    initializeMediaUploads();
}
