import assert from 'node:assert/strict';
import test from 'node:test';
import {
    bindDropzone,
    bindProfileSourceSelect,
    cloneSourceBlock,
    initializeSourceBlocks,
    replaceSourceIndex,
} from '../../resources/js/admin/media-upload.js';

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
    constructor(input, name, error = { textContent: '' }, dataset = {}) {
        this.input = input;
        this.name = name;
        this.error = error;
        this.dataset = { mediaMultipleMessage: 'Drop one image at a time.', ...dataset };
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

    const files = [{ name: 'sm.webp' }];
    zone.dispatch('drop', {
        preventDefault() {},
        dataTransfer: { files },
    });

    assert.deepEqual(input.files, files);
    assert.equal(name.textContent, 'sm.webp');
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

test('a file chosen through the input shows its name', () => {
    const input = new FakeInput();
    const name = { textContent: '' };
    const error = { textContent: '' };
    const zone = new FakeZone(input, name, error);
    bindDropzone(zone);

    const files = [{ name: 'sm.jpg' }];
    input.files = files;
    input.dispatch('change', {});

    assert.equal(name.textContent, 'sm.jpg');
    assert.equal(error.textContent, '');
});

class FakeClassList {
    constructor(owner) {
        this.owner = owner;
    }

    add(value) {
        this.owner.classes.add(value);
    }

    remove(value) {
        this.owner.classes.delete(value);
    }
}

class FakeElement {
    constructor(tag, attributes = {}, dataset = {}) {
        this.tag = tag;
        this.attributes = { ...attributes };
        this.dataset = { ...dataset };
        this.classes = new Set();
        this.classList = new FakeClassList(this);
        this.children = [];
        this.parent = null;
        this.listeners = new Map();
        this.hidden = false;
        this.disabled = false;
        this.textContent = '';
        this.value = '';
        this.files = null;
        this.options = [];
    }

    hasAttribute(name) {
        return Object.prototype.hasOwnProperty.call(this.attributes, name);
    }

    getAttribute(name) {
        return this.hasAttribute(name) ? this.attributes[name] : null;
    }

    setAttribute(name, value) {
        this.attributes[name] = String(value);
    }

    removeAttribute(name) {
        delete this.attributes[name];
    }

    appendChild(child) {
        child.parent = this;
        this.children.push(child);

        return child;
    }

    remove() {
        if (!this.parent) {
            return;
        }
        this.parent.children = this.parent.children.filter((child) => child !== this);
        this.parent = null;
    }

    addEventListener(type, callback) {
        if (!this.listeners.has(type)) {
            this.listeners.set(type, []);
        }
        this.listeners.get(type).push(callback);
    }

    dispatch(type, event = {}) {
        for (const callback of this.listeners.get(type) ?? []) {
            callback(event);
        }
    }

    matchesSelector(selector) {
        const match = selector.match(/^\[([a-z0-9-]+)\]$/i);

        return match ? this.hasAttribute(match[1]) : false;
    }

    findDescendants(selectors, results = []) {
        for (const child of this.children) {
            if (selectors.some((selector) => child.matchesSelector(selector))) {
                results.push(child);
            }
            child.findDescendants(selectors, results);
        }

        return results;
    }

    querySelectorAll(selector) {
        const selectors = selector.split(',').map((part) => part.trim()).filter(Boolean);

        return this.findDescendants(selectors);
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    cloneNode(deep = false) {
        const clone = new FakeElement(this.tag, this.attributes, this.dataset);
        clone.classes = new Set(this.classes);
        clone.classList = new FakeClassList(clone);
        clone.hidden = this.hidden;
        clone.disabled = this.disabled;
        clone.textContent = this.textContent;
        clone.value = this.value;
        clone.options = this.options.map((option) => option.cloneNode(true));

        if (deep) {
            for (const child of this.children) {
                clone.appendChild(child.cloneNode(true));
            }
        }

        return clone;
    }
}

function element(tag, attributes = {}, dataset = {}) {
    return new FakeElement(tag, attributes, dataset);
}

function option(value, dataset = {}) {
    const node = element('option', { value }, dataset);
    node.value = value;

    return node;
}

function buildSourceBlock(index = 0, { removable = false } = {}) {
    const block = element('fieldset', { 'data-media-source': '' }, { sourceIndex: String(index) });
    const legend = element('legend');
    const number = element('span', { 'data-source-number': '' });
    number.textContent = String(index + 1);
    legend.appendChild(number);
    block.appendChild(legend);

    const select = element('select', {
        id: `source-${index}-breakpoint`,
        name: `sources[${index}][breakpoint]`,
        'data-media-breakpoint-select': '',
    });
    select.value = 'sm';
    select.options = [option('sm'), option('t')];
    block.appendChild(select);

    const zone = element('div', { 'data-media-dropzone': '' }, { mediaMultipleMessage: 'Drop one image at a time.' });
    const input = element('input', {
        id: `source-${index}-file`,
        name: `sources[${index}][file]`,
        'data-media-file-input': '',
    });
    input.files = [{ name: 'old.png' }];
    input.value = 'old.png';
    const name = element('p', { 'data-media-file-name': '' });
    name.textContent = 'old.png';
    const error = element('p', { 'data-media-file-error': '' });
    error.textContent = 'Old error';
    zone.appendChild(input);
    zone.appendChild(name);
    zone.appendChild(error);
    block.appendChild(zone);

    const remove = element('button', { 'data-media-remove-variant': '' });
    remove.hidden = !removable;
    block.appendChild(remove);

    return block;
}

function buildCreateSection() {
    const section = element('section', { 'data-media-sources': '' });
    const list = element('div', { 'data-media-source-list': '' });
    list.appendChild(buildSourceBlock(0));
    section.appendChild(list);
    const add = element('button', { 'data-media-add-variant': '' });
    add.hidden = true;
    section.appendChild(add);

    return { section, list, add };
}

test('replaceSourceIndex rewrites bracket names and prefixed ids', () => {
    assert.equal(replaceSourceIndex('sources[0][breakpoint]', 0, 2), 'sources[2][breakpoint]');
    assert.equal(replaceSourceIndex('source-0-file', 0, 2), 'source-2-file');
    assert.equal(replaceSourceIndex('sources[10][file]', 10, 11), 'sources[11][file]');
});

test('Add variant clones a source block with unique ids and names and clears only its file', () => {
    const { section, list, add } = buildCreateSection();
    initializeSourceBlocks(section);

    assert.equal(add.hidden, false);
    assert.equal(list.querySelectorAll('[data-media-source]').length, 1);
    assert.equal(list.querySelector('[data-media-remove-variant]').hidden, false);

    add.dispatch('click');
    const blocks = list.querySelectorAll('[data-media-source]');
    assert.equal(blocks.length, 2);

    const clone = blocks[1];
    const cloneSelect = clone.children.find((child) => child.tag === 'select');
    assert.equal(clone.getAttribute('data-source-index'), '1');
    assert.equal(cloneSelect.getAttribute('name'), 'sources[1][breakpoint]');
    assert.equal(cloneSelect.getAttribute('id'), 'source-1-breakpoint');
    assert.equal(clone.querySelector('[data-media-file-input]').getAttribute('id'), 'source-1-file');
    assert.equal(clone.querySelector('[data-media-file-input]').getAttribute('name'), 'sources[1][file]');
    assert.equal(clone.querySelector('[data-media-file-input]').value, '');
    assert.equal(clone.querySelector('[data-media-file-name]').textContent, '');
    assert.equal(clone.querySelector('[data-media-file-error]').textContent, '');
    assert.equal(cloneSelect.value, 'sm');
    assert.equal(clone.querySelector('[data-media-priority-input]'), null);
    assert.equal(clone.querySelector('[data-media-remove-variant]').hidden, false);

    add.dispatch('click');
    const third = list.querySelectorAll('[data-media-source]')[2];
    assert.equal(third.querySelector('[data-media-file-input]').getAttribute('name'), 'sources[2][file]');
    assert.equal(third.querySelector('[data-source-number]').textContent, '3');

    clone.querySelector('[data-media-remove-variant]').dispatch('click');
    const remaining = list.querySelectorAll('[data-media-source]');
    assert.equal(remaining.length, 2);
    assert.equal(remaining[0].querySelector('[data-source-number]').textContent, '1');
    assert.equal(remaining[1].querySelector('[data-source-number]').textContent, '2');
});

test('Remove variant clears the only source block and keeps it as an empty template', () => {
    const { section, list, add } = buildCreateSection();
    initializeSourceBlocks(section);

    const initial = list.querySelector('[data-media-source]');
    const select = initial.querySelector('[data-media-breakpoint-select]');
    select.value = 't';

    initial.querySelector('[data-media-remove-variant]').dispatch('click');

    assert.equal(list.querySelectorAll('[data-media-source]').length, 1);
    assert.equal(list.querySelector('[data-media-file-input]').value, '');
    assert.equal(list.querySelector('[data-media-file-name]').textContent, '');
    assert.equal(list.querySelector('[data-media-file-error]').textContent, '');
    assert.equal(select.value, 'sm');
    assert.equal(list.querySelector('[data-media-remove-variant]').hidden, false);

    add.dispatch('click');
    const blocks = list.querySelectorAll('[data-media-source]');
    assert.equal(blocks.length, 2);
    assert.equal(blocks[1].querySelector('[data-media-file-input]').getAttribute('name'), 'sources[1][file]');
    assert.equal(blocks[1].querySelector('[data-media-breakpoint-select]').value, 'sm');
});

test('Remove variant resets an invalid old breakpoint placeholder to sm', () => {
    const { section, list } = buildCreateSection();
    const block = list.querySelector('[data-media-source]');
    const select = block.querySelector('[data-media-breakpoint-select]');
    select.options = [option('w640'), option('sm'), option('t')];
    select.value = 'w640';
    initializeSourceBlocks(section);

    block.querySelector('[data-media-remove-variant]').dispatch('click');

    assert.equal(list.querySelectorAll('[data-media-source]').length, 1);
    assert.equal(select.value, 'sm');
});

test('Remove variant deletes the first block when another block remains', () => {
    const { section, list, add } = buildCreateSection();
    initializeSourceBlocks(section);
    add.dispatch('click');

    const blocks = list.querySelectorAll('[data-media-source]');
    blocks[0].querySelector('[data-media-remove-variant]').dispatch('click');

    const remaining = list.querySelectorAll('[data-media-source]');
    assert.equal(remaining.length, 1);
    assert.equal(remaining[0].getAttribute('data-source-index'), '1');
    assert.equal(remaining[0].querySelector('[data-source-number]').textContent, '1');
});

test('cloneSourceBlock keeps the original block untouched', () => {
    const original = buildSourceBlock(0);
    const clone = cloneSourceBlock(original, 3);

    assert.equal(clone.querySelector('[data-media-file-input]').getAttribute('name'), 'sources[3][file]');
    assert.equal(original.querySelector('[data-media-file-input]').value, 'old.png');
    assert.equal(original.querySelector('[data-media-file-name]').textContent, 'old.png');
});

test('add file profile switch enables only the matching source options', () => {
    const form = element('form', { 'data-media-add-file': '' });
    const profile = element('select', { 'data-media-profile-select': '' });
    profile.options = [option('content'), option('opengraph')];
    profile.value = 'content';
    const source = element('select', {
        'data-media-source-key-select': '',
    });
    source.options = [
        option('sm', { mediaSourceProfile: 'content' }),
        option('t', { mediaSourceProfile: 'content' }),
        option('default', { mediaSourceProfile: 'opengraph' }),
    ];
    source.value = 'default';
    form.appendChild(profile);
    form.appendChild(source);
    bindProfileSourceSelect(form);

    assert.equal(source.options[0].disabled, false);
    assert.equal(source.options[2].disabled, true);
    assert.equal(source.value, 'sm');

    profile.value = 'opengraph';
    profile.dispatch('change');

    assert.equal(source.options[0].disabled, true);
    assert.equal(source.options[2].disabled, false);
    assert.equal(source.value, 'default');

    profile.value = 'content';
    profile.dispatch('change');
    assert.equal(source.value, 'sm');
});
