import assert from 'node:assert/strict';
import test from 'node:test';
import { bindDropzone } from '../../resources/js/admin/media-upload.js';

class FakeInput {
    constructor() {
        this.files = null;
        this.listeners = new Map();
    }

    addEventListener(type, callback) {
        this.listeners.set(type, callback);
    }

    dispatch(type, event = {}) {
        this.listeners.get(type)?.(event);
    }
}

class FakeZone {
    constructor(input, name) {
        this.input = input;
        this.name = name;
        this.listeners = new Map();
        this.classes = new Set();
        this.classList = {
            add: (value) => this.classes.add(value),
            remove: (value) => this.classes.delete(value),
        };
    }

    querySelector(selector) {
        return selector === '[data-media-file-input]' ? this.input : this.name;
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
    const zone = new FakeZone(input, name);
    bindDropzone(zone);

    const files = [{ name: 'variant.webp' }];
    zone.dispatch('drop', {
        preventDefault() {},
        dataTransfer: { files },
    });

    assert.deepEqual(input.files, files);
    assert.equal(name.textContent, 'variant.webp');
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
