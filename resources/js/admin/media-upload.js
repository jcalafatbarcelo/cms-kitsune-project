const boundDropzones = new WeakSet();

export function bindDropzone(zone) {
    if (boundDropzones.has(zone)) {
        return;
    }
    boundDropzones.add(zone);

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
            const files = Array.from(input.files ?? []);
            name.textContent = files.map((file) => file.name).join(', ');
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

export function replaceSourceIndex(value, oldIndex, newIndex) {
    return String(value)
        .replaceAll(`sources[${oldIndex}]`, `sources[${newIndex}]`)
        .replaceAll(`source-${oldIndex}-`, `source-${newIndex}-`);
}

export function nextSourceIndex(list) {
    const blocks = Array.from(list.querySelectorAll('[data-media-source]'));

    return blocks.reduce((max, block) => {
        const index = Number(block.dataset?.sourceIndex ?? block.getAttribute?.('data-source-index') ?? 0);

        return Number.isFinite(index) ? Math.max(max, index) : max;
    }, -1) + 1;
}

export function cloneSourceBlock(block, newIndex) {
    const clone = block.cloneNode(true);
    const oldIndex = block.dataset?.sourceIndex ?? block.getAttribute?.('data-source-index') ?? '0';

    if (clone.dataset) {
        clone.dataset.sourceIndex = String(newIndex);
    }
    clone.setAttribute?.('data-source-index', String(newIndex));

    const attributes = ['name', 'id', 'for', 'aria-describedby', 'aria-labelledby', 'aria-controls'];
    clone.querySelectorAll(attributes.map((attribute) => `[${attribute}]`).join(', ')).forEach((element) => {
        attributes.forEach((attribute) => {
            const value = element.getAttribute?.(attribute);
            if (value !== null && value !== undefined) {
                element.setAttribute?.(attribute, replaceSourceIndex(value, oldIndex, newIndex));
            }
        });
    });

    const fileInput = clone.querySelector('[data-media-file-input]');
    if (fileInput) {
        fileInput.value = '';
    }

    const name = clone.querySelector('[data-media-file-name]');
    if (name) {
        name.textContent = '';
    }

    const error = clone.querySelector('[data-media-file-error]');
    if (error) {
        error.textContent = '';
    }

    const dropzone = clone.querySelector('[data-media-dropzone]');
    if (dropzone) {
        dropzone.classList?.remove('is-dragover');
    }

    const removeButton = clone.querySelector('[data-media-remove-variant]');
    if (removeButton) {
        removeButton.hidden = false;
        removeButton.removeAttribute?.('hidden');
    }

    return clone;
}

export function renumberSourceBlocks(list) {
    Array.from(list.querySelectorAll('[data-media-source]')).forEach((block, position) => {
        const number = block.querySelector('[data-source-number]');
        if (number) {
            number.textContent = String(position + 1);
        }
    });
}

export function clearSourceBlock(block) {
    const fileInput = block.querySelector('[data-media-file-input]');
    if (fileInput) {
        fileInput.value = '';
    }

    const name = block.querySelector('[data-media-file-name]');
    if (name) {
        name.textContent = '';
    }

    const error = block.querySelector('[data-media-file-error]');
    if (error) {
        error.textContent = '';
    }

    const dropzone = block.querySelector('[data-media-dropzone]');
    if (dropzone) {
        dropzone.classList?.remove('is-dragover');
    }

    const select = block.querySelector('[data-media-breakpoint-select]');
    if (select && select.options?.length > 0) {
        const options = Array.from(select.options);
        const initial = options.find((option) => option.value === 'sm' && !option.disabled)
            ?? options.find((option) => !option.disabled && !option.hidden)
            ?? options[0];
        select.value = initial.value;
    }
}

export function initializeSourceBlocks(container) {
    const list = container.querySelector('[data-media-source-list]') ?? container;
    const addButton = container.querySelector('[data-media-add-variant]');

    if (addButton) {
        addButton.hidden = false;
    }

    const bindBlock = (block) => {
        const removeButton = block.querySelector('[data-media-remove-variant]');

        if (removeButton) {
            removeButton.hidden = false;
            removeButton.removeAttribute?.('hidden');
            removeButton.addEventListener('click', () => {
                const blocks = Array.from(list.querySelectorAll('[data-media-source]'));

                if (blocks.length > 1) {
                    block.remove();
                    renumberSourceBlocks(list);
                } else {
                    clearSourceBlock(block);
                }
            });
        }

        const dropzone = block.querySelector('[data-media-dropzone]');
        if (dropzone) {
            bindDropzone(dropzone);
        }
    };

    Array.from(list.querySelectorAll('[data-media-source]')).forEach(bindBlock);

    if (addButton) {
        addButton.addEventListener('click', () => {
            const blocks = Array.from(list.querySelectorAll('[data-media-source]'));
            const source = blocks[blocks.length - 1];

            if (!source) {
                return;
            }

            const index = nextSourceIndex(list);
            const clone = cloneSourceBlock(source, index);
            list.appendChild(clone);
            bindBlock(clone);
            renumberSourceBlocks(list);
        });
    }
}

export function bindProfileSourceSelect(form) {
    const profile = form.querySelector('[data-media-profile-select]');
    const source = form.querySelector('[data-media-source-key-select]');

    if (!profile || !source) {
        return;
    }

    const apply = () => {
        const currentProfile = profile.value;
        const options = Array.from(source.options ?? []);
        let firstEnabled = null;

        options.forEach((option) => {
            const optionProfile = option?.dataset?.mediaSourceProfile
                ?? option?.getAttribute?.('data-media-source-profile');
            const enabled = optionProfile === currentProfile;
            option.disabled = !enabled;
            option.hidden = !enabled;

            if (enabled && firstEnabled === null) {
                firstEnabled = option;
            }
        });

        const selected = options.find((option) => option.value === source.value);
        if ((!selected || selected.disabled) && firstEnabled) {
            source.value = firstEnabled.value;
        }
    };

    profile.addEventListener('change', apply);
    apply();
}

export function initializeMediaUploads(root = document) {
    root.querySelectorAll('[data-media-dropzone]').forEach((zone) => bindDropzone(zone));
    root.querySelectorAll('[data-media-sources]').forEach((container) => initializeSourceBlocks(container));
    root.querySelectorAll('[data-media-add-file]').forEach((form) => bindProfileSourceSelect(form));
}

if (typeof document !== 'undefined') {
    initializeMediaUploads();
}
