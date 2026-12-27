export function bindDropzone(zone) {
    const input = zone.querySelector('[data-media-file-input]');
    const name = zone.querySelector('[data-media-file-name]');

    if (!input) {
        return;
    }

    const show = () => {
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
