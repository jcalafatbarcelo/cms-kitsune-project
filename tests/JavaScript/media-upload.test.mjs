import assert from 'node:assert/strict';
import test from 'node:test';
import { bindDropzone } from '../../resources/js/admin/media-upload.js';

class FakeInput {
    constructor() {
        this.files = null;
        this._value = '';
        this.listeners = new Map();
    }

    get value() {
        return this._value;
    }

    set value(value) {
        this._value = value;
        if (value === '') {
            this.files = null;
        }
    }

    addEventListener(type, callback) {
        this.listeners.set(type, callback);
    }

    dispatch(type, event = {}) {
        this.listeners.get(type)?.(event);
    }
}

class FakeZone {
    constructor(input, name, error = { textContent: '' }) {
        this.input = input;
        this.name = name;
        this.error = error;
        this.dataset = { mediaMultipleMessage: 'Drop one image at a time.' };
        this.listeners = new Map();
        this.classes = new Set();
        this.classList = {
            add: (value) => this.classes.add(value),
            remove: (value) => this.classes.delete(value),
        };
    }

    querySelector(selector) {
        if (selector === '[data-media-file-input]') {
            return this.input;
        }

        if (selector === '[data-media-file-error]') {
            return this.error;
        }

        return this.name;
    }

    addEventListener(type, callback) {
        this.listeners.set(type, callback);
    }

    dispatch(type, event = {}) {
        this.listeners.get(type)?.(event);
    }
}

test('a dropped file is assigned to the input and its name is shown', () => {
    const input = new FakeInput();
    const name = { textContent: '' };
    const error = { textContent: '' };
    const zone = new FakeZone(input, name, error);
    bindDropzone(zone);

    const files = [{ name: 'variant.webp' }];
    zone.dispatch('drop', {
        preventDefault() {},
        dataTransfer: { files },
    });

    assert.deepEqual(input.files, files);
    assert.equal(name.textContent, 'variant.webp');
    assert.equal(error.textContent, '');
    assert.equal(zone.classes.has('is-dragover'), false);
});

test('dragover prevents navigation and marks the zone', () => {
    const zone = new FakeZone(new FakeInput(), { textContent: '' });
    bindDropzone(zone);
    let prevented = false;

    zone.dispatch('dragover', { preventDefault: () => { prevented = true; } });

    assert.equal(prevented, true);
    assert.equal(zone.classes.has('is-dragover'), true);
});

test('an empty drop leaves the input untouched', () => {
    const input = new FakeInput();
    const zone = new FakeZone(input, { textContent: '' });
    bindDropzone(zone);

    zone.dispatch('drop', {
        preventDefault() {},
        dataTransfer: { files: [] },
    });

    assert.equal(input.files, null);
});

test('dropping several files is rejected with a message', () => {
    const input = new FakeInput();
    input.files = [{ name: 'existing.png' }];
    const name = { textContent: 'existing.png' };
    const error = { textContent: '' };
    const zone = new FakeZone(input, name, error);
    bindDropzone(zone);

    zone.dispatch('drop', {
        preventDefault() {},
        dataTransfer: { files: [{ name: 'a.png' }, { name: 'b.png' }] },
    });

    assert.equal(input.files, null);
    assert.equal(name.textContent, '');
    assert.equal(error.textContent, 'Drop one image at a time.');
    assert.equal(input.value, '');
});

test('a later single drop clears the multi-file message', () => {
    const input = new FakeInput();
    const name = { textContent: '' };
    const error = { textContent: '' };
    const zone = new FakeZone(input, name, error);
    bindDropzone(zone);

    zone.dispatch('drop', {
        preventDefault() {},
        dataTransfer: { files: [{ name: 'a.png' }, { name: 'b.png' }] },
    });
    assert.equal(error.textContent, 'Drop one image at a time.');

    const files = [{ name: 'single.png' }];
    zone.dispatch('drop', {
        preventDefault() {},
        dataTransfer: { files },
    });

    assert.deepEqual(input.files, files);
    assert.equal(name.textContent, 'single.png');
    assert.equal(error.textContent, '');
});
