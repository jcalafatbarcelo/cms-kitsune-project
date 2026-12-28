import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildEmbedMarker,
    buildMediaEmbedPreviewCss,
    createMediaPicker,
    fetchMediaOptions,
    filterMediaOptions,
    initializeMediaFields,
} from '../../resources/js/admin/media-selector.js';

test('builds a validated media.image embed marker', () => {
    const publicId = '01arz3ndektsv4rrffq69g5fav';
    assert.equal(
        buildEmbedMarker(publicId),
        `<cms-embed data-type="media.image" data-ref="${publicId}" data-variant="default"></cms-embed>`,
    );
});

test('builds an editor preview style for media image embeds', () => {
    const css = buildMediaEmbedPreviewCss([
        { public_id: '01arz3ndektsv4rrffq69g5fav', name: 'Logo "principal"', url: 'https://example.test/logo.png' },
        { public_id: 'not-a-ulid', name: 'Ignored', url: 'https://example.test/x.png' },
    ]);

    assert.match(css, /cms-embed\[data-type="media\.image"\]/);
    assert.match(css, /background-image: url\("https:\/\/example\.test\/logo\.png"\)/);
    assert.match(css, /content: "Logo \\"principal\\""/);
    assert.doesNotMatch(css, /not-a-ulid/);
});

test('filters media options by name, public id and alt text', () => {
    const options = [
        { public_id: '01JAAA', name: 'Sunset', alt: 'A sunset' },
        { public_id: '01JBBB', name: 'Portrait', alt: 'A person' },
    ];

    assert.deepEqual(filterMediaOptions(options, 'sun'), [options[0]]);
    assert.deepEqual(filterMediaOptions(options, '01JBBB'), [options[1]]);
    assert.deepEqual(filterMediaOptions(options, 'person'), [options[1]]);
    assert.deepEqual(filterMediaOptions(options, ''), options);
    assert.deepEqual(filterMediaOptions(null, 'x'), []);
});

test('fetches media options with same-origin credentials and tolerates malformed payloads', async () => {
    let options;
    const ok = async (_url, requestOptions) => {
        options = requestOptions;
        return { ok: true, json: async () => ({ media: [{ public_id: 'a' }] }) };
    };
    assert.deepEqual(await fetchMediaOptions(ok, '/options'), [{ public_id: 'a' }]);
    assert.equal(options.credentials, 'same-origin');

    const empty = async () => ({ ok: true, json: async () => ({}) });
    assert.deepEqual(await fetchMediaOptions(empty, '/options'), []);

    await assert.rejects(
        fetchMediaOptions(async () => ({ ok: false, json: async () => ({}) }), '/options'),
        /unavailable/,
    );
});

test('applies a picked media option to the field controls and clears it', () => {
    const input = { value: '' };
    const thumb = { src: '', hidden: false };
    const name = { textContent: '' };
    const preview = { hidden: false };
    let openHandler;
    let removeHandler;
    const open = { addEventListener: (type, callback) => { openHandler = callback; } };
    const remove = { hidden: true, addEventListener: (type, callback) => { removeHandler = callback; } };

    const field = {
        querySelector(selector) {
            return {
                '[data-media-field-input]': input,
                '[data-media-field-thumb]': thumb,
                '[data-media-field-name]': name,
                '[data-media-field-preview]': preview,
                '[data-media-field-open]': open,
                '[data-media-field-remove]': remove,
            }[selector];
        },
    };

    const root = { querySelectorAll: (selector) => (selector === '[data-media-field]' ? [field] : []) };
    let pick;
    const picker = { open: (callback) => { pick = callback; } };

    initializeMediaFields(root, picker);

    openHandler();
    pick({ public_id: '01JCCC', name: 'Logo', url: '/thumb' });

    assert.equal(input.value, '01JCCC');
    assert.equal(name.textContent, 'Logo');
    assert.equal(thumb.src, '/thumb');
    assert.equal(thumb.hidden, false);
    assert.equal(remove.hidden, false);

    removeHandler();

    assert.equal(input.value, '');
    assert.equal(name.textContent, '');
    assert.equal(thumb.hidden, true);
    assert.equal(remove.hidden, true);
});

test('the picker degrades to an unusable state when the dialog is absent', () => {
    const root = {
        ownerDocument: { querySelector: () => null },
        getAttribute: () => '/options',
    };

    assert.equal(createMediaPicker(root).open(() => {}), false);
});

class FakeElement {
    constructor(tag) {
        this.tagName = tag;
        this.attrs = {};
        this.children = [];
        this.parent = null;
        this.listeners = {};
        this.hidden = false;
        this.value = '';
        this.textContent = '';
        this.src = '';
        this.className = '';
        this.type = '';
        this.open = false;
    }

    setAttribute(name, value) {
        this.attrs[name] = String(value);
    }

    getAttribute(name) {
        return this.attrs[name] ?? null;
    }

    appendChild(child) {
        child.parent = this;
        this.children.push(child);
        return child;
    }

    replaceChildren(...nodes) {
        this.children = [];
        nodes.forEach((node) => this.appendChild(node));
    }

    addEventListener(type, callback) {
        (this.listeners[type] ??= []).push(callback);
    }

    dispatch(type, event) {
        (this.listeners[type] ?? []).forEach((callback) => callback(event));
    }

    closest(selector) {
        if (selector === '[data-media-option]' && this.getAttribute('data-media-option') !== null) {
            return this;
        }

        return this.parent?.closest(selector) ?? null;
    }

    querySelector(selector) {
        return this.children.find((child) => child.matches(selector)) ?? null;
    }

    matches(selector) {
        return selector.startsWith('[')
            && this.getAttribute(selector.slice(1, -1)) !== null;
    }

    showModal() {
        this.open = true;
    }

    close() {
        this.open = false;
    }
}

test('the picker invokes the callback with the selected option and not on cancel', async () => {
    const dialog = new FakeElement('dialog');
    const search = new FakeElement('input');
    const list = new FakeElement('ul');
    const empty = new FakeElement('p');
    const close = new FakeElement('button');
    dialog.appendChild(search);
    search.setAttribute('data-media-picker-search', '');
    dialog.appendChild(list);
    list.setAttribute('data-media-picker-list', '');
    dialog.appendChild(empty);
    empty.setAttribute('data-media-picker-empty', '');
    dialog.appendChild(close);
    close.setAttribute('data-media-picker-close', '');

    const document = {
        querySelector: (selector) => (selector === '[data-media-picker]' ? dialog : null),
        createElement: (tag) => new FakeElement(tag),
    };
    const root = {
        ownerDocument: document,
        getAttribute: () => '/admin/media/options',
    };
    const fetchImpl = async () => ({
        ok: true,
        json: async () => ({ media: [{ public_id: '01JCCC', name: 'Logo', url: '/thumb' }] }),
    });

    const picker = createMediaPicker(root, fetchImpl);
    let picked = null;
    await picker.open((option) => { picked = option; });

    const button = list.children[0].children[0];
    list.dispatch('click', { target: button });

    assert.equal(dialog.open, false);
    assert.equal(picked.public_id, '01JCCC');

    let cancelled = false;
    await picker.open(() => { cancelled = true; });
    close.dispatch('click', {});

    assert.equal(dialog.open, false);
    assert.equal(cancelled, false);
});

test('the picker ignores stale responses from an earlier opening', async () => {
    const dialog = new FakeElement('dialog');
    const search = new FakeElement('input');
    const list = new FakeElement('ul');
    const empty = new FakeElement('p');
    const close = new FakeElement('button');
    dialog.appendChild(search);
    search.setAttribute('data-media-picker-search', '');
    dialog.appendChild(list);
    list.setAttribute('data-media-picker-list', '');
    dialog.appendChild(empty);
    empty.setAttribute('data-media-picker-empty', '');
    dialog.appendChild(close);
    close.setAttribute('data-media-picker-close', '');

    const document = {
        querySelector: (selector) => (selector === '[data-media-picker]' ? dialog : null),
        createElement: (tag) => new FakeElement(tag),
    };
    const root = {
        ownerDocument: document,
        getAttribute: () => '/admin/media/options',
    };

    let resolveFirst;
    const firstResponse = new Promise((resolve) => { resolveFirst = resolve; });
    let calls = 0;
    const fetchImpl = () => {
        calls += 1;
        if (calls === 1) {
            return firstResponse;
        }
        return Promise.resolve({
            ok: true,
            json: async () => ({ media: [{ public_id: '01second', name: 'Second', url: '/second' }] }),
        });
    };

    const picker = createMediaPicker(root, fetchImpl);
    const first = picker.open(() => {});
    const second = picker.open(() => {});
    await second;

    resolveFirst({
        ok: true,
        json: async () => ({ media: [{ public_id: '01first', name: 'First', url: '/first' }] }),
    });
    await first;

    assert.equal(list.children.length, 1);
    assert.equal(list.children[0].children[0].getAttribute('data-media-option'), '01second');
});
