let sharedPicker = null;

export function fetchMediaOptions(fetchImpl, endpoint) {
    return fetchImpl(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((response) => {
            if (!response.ok) {
                throw new Error('Media options unavailable');
            }

            return response.json();
        })
        .then((payload) => (Array.isArray(payload?.media) ? payload.media : []));
}

export function filterMediaOptions(options, query) {
    const normalized = String(query ?? '').trim().toLocaleLowerCase();
    const items = Array.isArray(options) ? options : [];

    if (normalized === '') {
        return items;
    }

    return items.filter((option) => (
        (option.name ?? '').toLocaleLowerCase().includes(normalized)
        || (option.public_id ?? '').toLocaleLowerCase().includes(normalized)
        || (option.alt ?? '').toLocaleLowerCase().includes(normalized)
    ));
}

export function buildEmbedMarker(publicId) {
    return `<cms-embed data-type="media.image" data-ref="${publicId}" data-variant="default"></cms-embed>`;
}

export function buildMediaEmbedPreviewCss(options = []) {
    const base = `
cms-embed[data-type="media.image"] {
    display: block;
    position: relative;
    min-height: 10rem;
    margin: .75rem 0;
    border: 1px dashed #64748b;
    border-radius: .375rem;
    background: #e2e8f0 center / cover no-repeat;
    overflow: hidden;
}
cms-embed[data-type="media.image"]::before {
    content: attr(data-ref);
    position: absolute;
    left: .5rem;
    bottom: .5rem;
    padding: .25rem .5rem;
    border-radius: .25rem;
    background: rgba(255, 255, 255, .92);
    color: #172033;
    font: 600 .75rem/1.3 ui-sans-serif, system-ui, sans-serif;
}
cms-embed[data-type="media.image"]::after {
    content: "Media image";
    position: absolute;
    left: .5rem;
    top: .5rem;
    padding: .25rem .5rem;
    border-radius: .25rem;
    background: rgba(23, 32, 51, .88);
    color: #ffffff;
    font: 600 .75rem/1.3 ui-sans-serif, system-ui, sans-serif;
}`;

    const rules = (Array.isArray(options) ? options : []).flatMap((option) => {
        const publicId = String(option?.public_id ?? '');
        if (!/^[0-9a-hjkmnp-tv-z]{26}$/.test(publicId)) {
            return [];
        }
        const selector = `cms-embed[data-type="media.image"][data-ref="${publicId}"]`;
        const optionRules = [];
        if (option.url) {
            optionRules.push(`${selector} { background-image: url(${JSON.stringify(String(option.url))}); }`);
        }
        if (option.name) {
            optionRules.push(`${selector}::before { content: ${JSON.stringify(String(option.name))}; }`);
        }

        return optionRules;
    });

    return [base, ...rules].join('\n');
}

export function createMediaPicker(root, fetchImpl = globalThis.fetch) {
    const doc = root.ownerDocument ?? document;
    const dialog = doc.querySelector('[data-media-picker]');
    const search = dialog?.querySelector('[data-media-picker-search]');
    const list = dialog?.querySelector('[data-media-picker-list]');
    const empty = dialog?.querySelector('[data-media-picker-empty]');
    const close = dialog?.querySelector('[data-media-picker-close]');
    const endpoint = root.getAttribute('data-media-options-url');

    if (!dialog || !search || !list || !close) {
        return { open: () => false, endpoint };
    }

    let options = [];
    let onPick = null;
    let opening = 0;

    const render = () => {
        const items = filterMediaOptions(options, search.value);
        list.replaceChildren();
        if (empty) {
            empty.hidden = items.length !== 0;
        }
        items.forEach((option) => {
            const item = doc.createElement('li');
            item.setAttribute('role', 'option');
            item.setAttribute('id', `media-option-${option.public_id}`);

            const button = doc.createElement('button');
            button.type = 'button';
            button.className = 'c-adminmediapicker__option';
            button.setAttribute('data-media-option', option.public_id);

            if (option.url) {
                const image = doc.createElement('img');
                image.src = option.url;
                image.alt = '';
                button.appendChild(image);
            }

            const label = doc.createElement('span');
            label.textContent = option.name ?? option.public_id;
            button.appendChild(label);

            item.appendChild(button);
            list.appendChild(item);
        });
    };

    const closeDialog = () => {
        onPick = null;
        opening += 1;
        dialog.close();
    };

    const open = (pick) => {
        onPick = pick;
        const currentOpening = ++opening;
        search.value = '';
        dialog.showModal();

        return fetchMediaOptions(fetchImpl, endpoint)
            .then((items) => {
                if (currentOpening !== opening) {
                    return;
                }
                options = items;
                render();
            })
            .catch(() => {
                if (currentOpening !== opening) {
                    return;
                }
                options = [];
                render();
            });
    };

    search.addEventListener('input', render);
    close.addEventListener('click', closeDialog);
    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-media-option]');
        if (!button) {
            return;
        }

        const publicId = button.getAttribute('data-media-option');
        const option = options.find((item) => item.public_id === publicId);
        const pick = onPick;
        closeDialog();
        if (pick) {
            pick(option);
        }
    });

    return { open, endpoint };
}

export function initializeMediaFields(root, picker) {
    root.querySelectorAll('[data-media-field]').forEach((field) => {
        const input = field.querySelector('[data-media-field-input]');
        const preview = field.querySelector('[data-media-field-preview]');
        const thumb = field.querySelector('[data-media-field-thumb]');
        const name = field.querySelector('[data-media-field-name]');
        const openButton = field.querySelector('[data-media-field-open]');
        const removeButton = field.querySelector('[data-media-field-remove]');

        const apply = (option) => {
            const value = option?.public_id ?? '';
            if (input) {
                input.value = value;
            }
            if (name) {
                name.textContent = option?.name ?? '';
            }
            if (thumb) {
                thumb.src = option?.url ?? '';
                thumb.hidden = !option;
            }
            if (preview) {
                preview.hidden = !option;
            }
            if (removeButton) {
                removeButton.hidden = !option;
            }
        };

        openButton?.addEventListener('click', () => picker.open(apply));
        removeButton?.addEventListener('click', () => apply(null));
    });
}

export function initializeMediaPicker(root, fetchImpl = globalThis.fetch) {
    const picker = createMediaPicker(root, fetchImpl);
    initializeMediaFields(root, picker);
    sharedPicker = picker;

    return picker;
}

export function openMediaPicker(callback) {
    if (!sharedPicker) {
        return false;
    }

    sharedPicker.open(callback);

    return true;
}
