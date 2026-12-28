import tinymce from 'tinymce/tinymce';
import 'tinymce/icons/default';
import 'tinymce/themes/silver';
import 'tinymce/models/dom';
import 'tinymce/skins/ui/oxide/skin.min.css';
import 'tinymce/skins/content/default/content.min.css';
import 'tinymce/plugins/lists';
import 'tinymce/plugins/link';
import 'tinymce/plugins/table';
import 'tinymce/plugins/code';
import { buildEmbedMarker, buildMediaEmbedPreviewCss, fetchMediaOptions, openMediaPicker } from './media-selector.js';

export function initialize(textarea) {
    const pageEdit = textarea.closest?.('[data-page-edit]');
    const optionsUrl = pageEdit?.getAttribute?.('data-media-options-url');

    return tinymce.init({
        target: textarea,
        license_key: 'gpl',
        skin: false,
        content_css: false,
        branding: false,
        promotion: false,
        plugins: 'lists link table code',
        toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link | table | kitsunemedia | code',
        menubar: false,
        height: 320,
        custom_elements: 'cms-embed',
        extended_valid_elements: 'cms-embed[data-type|data-ref|data-variant]',
        content_style: buildMediaEmbedPreviewCss(),
        setup: (editor) => {
            editor.on('init', () => {
                if (!optionsUrl) {
                    return;
                }
                fetchMediaOptions(globalThis.fetch, optionsUrl)
                    .then((options) => {
                        const doc = editor.getDoc();
                        const style = doc.createElement('style');
                        style.setAttribute('data-media-embed-preview', '');
                        style.textContent = buildMediaEmbedPreviewCss(options);
                        doc.head.appendChild(style);
                    })
                    .catch(() => {});
            });
            editor.ui.registry.addButton('kitsunemedia', {
                icon: 'image',
                tooltip: 'Insert media',
                onAction: () => {
                    openMediaPicker((option) => {
                        if (option) {
                            editor.insertContent(buildEmbedMarker(option.public_id));
                        }
                    });
                },
            });
        },
    });
}

export function saveAndDestroy(textarea) {
    const editor = tinymce.get(textarea.id);

    if (editor) {
        editor.save();
        editor.remove();
    }
}
