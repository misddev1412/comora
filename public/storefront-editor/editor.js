(() => {
    const settings = window.homeEditor;
    const get = id => document.getElementById(id);
    const frame = get('preview');
    const list = get('section-list');
    const publishButton = get('publish');
    const discardButton = get('discard');
    const fieldSelect = get('field');
    const resetText = get('reset-text');
    const status = get('status');
    const blocks = new Map();
    const dataNodes = new Map();
    const dataField = get('data-field');
    const dataValue = get('data-value');
    const updateDataImage = attachImagePreview(get('data-image-preview'));
    const recordDialog = get('record-dialog');
    const itemList = get('item-list');
    const itemDialog = get('item-dialog');
    const itemForm = get('item-form');
    const colorInputs = ['background', 'color', 'field-color'];
    let revision = settings.revision;
    const knownRevisions = new Set([revision ?? '']);
    let published = cleanLayout(settings.layout);
    let draft = structuredClone(published);
    let selectedBlock;
    let selectedField;
    let root;
    let editingItem;
    let saving = false;
    let previewScroll = null;

    function blockType(name) {
        return name.split('--', 1)[0];
    }

    function blockLabel(name) {
        const type = blockType(name);
        const label = settings.sections[type][0];
        const siblings = draft.order.filter(section => blockType(section) === type);
        return siblings.length > 1 ? `${label} ${siblings.indexOf(name) + 1}` : label;
    }

    function cleanLayout(layout) {
        const sections = {};
        for (const name of layout.order) {
            const type = blockType(name);
            const [, fields] = settings.sections[type];
            const block = layout.sections?.[name] ?? {};
            const text = {};
            const colors = {};
            const data = {};
            for (const field of Object.keys(fields)) {
                if (block.text?.[field] !== undefined) text[field] = block.text[field];
                if (block.colors?.[field]) colors[field] = block.colors[field];
            }
            for (const field of Object.keys(settings.dataFields[type] ?? {})) {
                if (block.data?.[field]) data[field] = block.data[field];
            }
            const section = {};
            if (block.hidden) section.hidden = true;
            if (block.background) section.background = block.background;
            if (block.color) section.color = block.color;
            if (Object.keys(text).length) section.text = text;
            if (Object.keys(colors).length) section.colors = colors;
            if (Object.keys(data).length) section.data = data;
            if (Array.isArray(block.items)) {
                const fields = Object.keys(settings.itemLists[type].fields);
                section.items = block.items.map(item => Object.fromEntries(fields.map(field => [field, item[field] ?? ''])));
            }
            if (Object.keys(section).length) sections[name] = section;
        }
        return { order: [...layout.order], sections };
    }

    function report(message, error = false) {
        status.textContent = message;
        status.toggleAttribute('data-error', error);
    }

    function hasChanges() {
        return JSON.stringify(cleanLayout(draft)) !== JSON.stringify(published);
    }

    function refreshActions(message) {
        const dirty = hasChanges();
        publishButton.disabled = discardButton.disabled = !root || !dirty || saving;
        const atLimit = draft.order.length >= settings.sectionLimit;
        get('add-section').disabled = !root || atLimit;
        get('duplicate-section').disabled = !root || atLimit;
        get('toggle-section').disabled = get('remove-section').disabled = !root;
        root?.querySelectorAll('[data-preview-section-action="before"], [data-preview-section-action="after"], [data-preview-section-action="duplicate"]')
            .forEach(button => { button.disabled = atLimit; });
        if (message) report(message);
        else report(dirty ? 'Có thay đổi chưa xuất bản.' : 'Chọn văn bản trên bản xem trước để sửa.');
    }

    function applyColors(name) {
        const block = blocks.get(name);
        const state = draft.sections[name] ?? {};
        function setColor(node, property, value) {
            if (value) node.style.setProperty(property, value);
            else node.style.removeProperty(property);
        }
        setColor(block.surface, '--home-background', state.background);
        setColor(block.surface, '--home-section-color', state.color);
        for (const [field, node] of block.fields) {
            setColor(node, '--home-field-color', state.colors?.[field]);
        }
    }

    function computedHex(node, property, fallback) {
        const rgb = frame.contentWindow.getComputedStyle(node)[property].match(/^(?:rgb|rgba)\((\d+), (\d+), (\d+)(?:, ([\d.]+))?\)$/);
        if (!rgb || rgb[4] === '0') return fallback;
        return '#' + rgb.slice(1, 4).map(value => Number(value).toString(16).padStart(2, '0')).join('');
    }

    function refreshColors() {
        const block = blocks.get(selectedBlock);
        const state = draft.sections[selectedBlock] ?? {};
        const field = block.fields.get(selectedField);
        get('field-color').disabled = !field;
        for (const id of colorInputs) {
            const value = id === 'field-color' ? state.colors?.[selectedField] : state[id];
            const isBackground = id === 'background';
            get(id).value = value ?? computedHex(
                (id === 'field-color' ? field : null) ?? block.surface,
                isBackground ? 'backgroundColor' : 'color',
                isBackground ? '#ffffff' : '#162236',
            );
            document.querySelector(`[data-reset="${id}"]`).disabled = !value;
        }
        resetText.disabled = state.text?.[selectedField] === undefined;
    }

    function activate(name, field = '', scroll = false) {
        if (!name) {
            selectedBlock = selectedField = undefined;
            get('inspector').hidden = true;
            return;
        }
        const type = blockType(name);
        get('section-title').textContent = blockLabel(name);
        if (selectedBlock !== name) {
            const options = Object.entries(settings.sections[type][1]).map(([key, label]) => new Option(label, key));
            fieldSelect.replaceChildren(new Option('Chọn trên bản xem trước', ''), ...options);
            get('text-controls').hidden = options.length === 0;
            get('inspector').hidden = false;
            const dataFields = Object.entries(settings.dataFields[type] ?? {});
            dataField.replaceChildren(...dataFields.map(([key, [label]]) => new Option(label, key)));
            get('data-controls').hidden = dataFields.length === 0 || Boolean(settings.itemLists[type]);
            get('item-controls').hidden = !settings.itemLists[type];
            if (settings.itemLists[type]) renderItems(name);
        }

        selectedBlock = name;
        get('toggle-section').textContent = draft.sections[name]?.hidden ? 'Hiện khối' : 'Ẩn khối';
        selectedField = field;
        fieldSelect.value = field;
        for (const block of blocks.values()) {
            block.element.toggleAttribute('data-selected', block.element.dataset.homeBlock === name);
            for (const node of block.fields.values()) node.toggleAttribute('data-selected', node === blocks.get(name).fields.get(field));
        }
        for (const row of list.children) {
            const active = row.dataset.section === name;
            row.classList.toggle('is-selected', active);
            row.querySelector('.layer-name').setAttribute('aria-pressed', String(active));
        }
        refreshColors();
        if (!settings.itemLists[type]) refreshDataField();
        if (scroll && !blocks.get(name).element.hidden) {
            (blocks.get(name).fields.get(field) ?? blocks.get(name).element).scrollIntoView({ block: 'nearest' });
        }
    }

    function refreshDataField() {
        const field = dataField.value;
        if (!field) return;
        const [label, type] = settings.dataFields[blockType(selectedBlock)][field];
        const nodes = dataNodes.get(selectedBlock)?.get(field) ?? [];
        const value = draft.sections[selectedBlock]?.data?.[field];
        get('data-label').textContent = label;
        dataValue.value = value ?? nodes[0]?.dataset.homeDataDefault ?? '';
        dataValue.inputMode = type === 'phone' ? 'tel' : (type === 'text' ? 'text' : 'url');
        dataValue.maxLength = type === 'text' ? 500 : 2048;
        get('reset-data').disabled = !value;
        const picker = get('pick-data-media');
        picker.hidden = !['image', 'video'].includes(type);
        picker.textContent = type === 'video' ? 'Chọn video' : 'Chọn ảnh';
        const imageUrl = type === 'image' ? dataValue.value || (
            nodes[0]?.dataset.homeDataProperty === 'hero-image' ? '/themes/forklift/fleet.jpg' : ''
        ) : '';
        updateDataImage(imageUrl, label);
    }

    function attachImagePreview(container) {
        const preview = get('image-preview-template').content.firstElementChild.cloneNode(true);
        const link = preview.querySelector('a');
        const image = preview.querySelector('img');
        const error = preview.querySelector('[role="status"]');

        image.addEventListener('error', () => {
            link.hidden = true;
            error.hidden = false;
        });
        container.append(preview);

        return (source, label) => {
            const url = URL.canParse(source, window.location.origin) ? new URL(source, window.location.origin) : null;
            preview.hidden = !source || !url || (url.origin !== window.location.origin && url.protocol !== 'https:');
            if (preview.hidden) {
                image.removeAttribute('src');
                link.removeAttribute('href');
                return;
            }

            image.alt = label;
            if (image.src !== url.href) {
                link.hidden = false;
                error.hidden = true;
                link.href = url.href;
                image.src = url.href;
            }
        };
    }

    function applyData(name, onlyField = null) {
        for (const [field, nodes] of dataNodes.get(name) ?? []) {
            if (onlyField && field !== onlyField) continue;
            for (const node of nodes) {
                const { homeDataDefault: defaultValue, homeDataProperty: property } = node.dataset;
                const value = draft.sections[name]?.data?.[field] ?? defaultValue;
                if (property === 'text') node.textContent = value;
                else if (property === 'hero-image') {
                    node.classList.toggle('custom-photo', Boolean(value));
                    if (value) {
                        const img = node.firstElementChild ?? node.appendChild(node.ownerDocument.createElement('img'));
                        img.alt = '';
                        img.src = value;
                    } else node.replaceChildren();
                } else node.setAttribute(property, value);
            }
        }
        if (blockType(name) === 'image') {
            const image = blocks.get(name).element.querySelector('[data-home-alt-default]');
            image.alt = draft.sections[name]?.data?.alt ?? image.dataset.homeAltDefault;
        }
    }

    function changeData(value) {
        const field = dataField.value;
        const [, type] = settings.dataFields[blockType(selectedBlock)][field];
        const fallback = dataNodes.get(selectedBlock)?.get(field)?.[0]?.dataset.homeDataDefault;
        if (value && value !== fallback) {
            const https = /^https:\/\/[^\s\\]+$/i.test(value) && URL.canParse(value);
            const valid = type === 'text'
                || (type === 'phone' && /^\+?\d[\d ()-]{7,19}$/.test(value) && value.replace(/\D/g, '').length >= 8)
                || (['url', 'image', 'video'].includes(type) && https)
                || (type === 'url' && /^(?:\/(?![/\\])[^\s\\]*|#[a-z][\w-]*)$/i.test(value));
            if (!valid) {
                refreshDataField();
                report(type === 'phone' ? 'Nhập số điện thoại hợp lệ.' : 'Nhập URL hợp lệ. Ảnh và video dùng URL HTTPS.', true);
                return;
            }
            ((draft.sections[selectedBlock] ??= {}).data ??= {})[field] = value;
        } else {
            delete draft.sections[selectedBlock]?.data?.[field];
        }
        applyData(selectedBlock, field);
        refreshDataField();
        refreshActions();
    }

    dataField.addEventListener('change', refreshDataField);
    dataValue.addEventListener('change', () => changeData(dataValue.value.trim()));
    dataValue.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) dataValue.blur();
    });
    get('reset-data').addEventListener('click', () => changeData(''));
    get('pick-data-media').addEventListener('click', () => {
        const [, type] = settings.dataFields[blockType(selectedBlock)][dataField.value];
        window.storefrontMediaPicker.open(type, changeData);
    });

    function itemsFor(section) {
        const type = blockType(section);
        const definition = settings.itemLists[type];
        return draft.sections[section]?.items ?? (type === section ? definition.items : definition.defaults);
    }

    function itemButton(label, caption, action) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = caption;
        button.setAttribute('aria-label', label);
        button.addEventListener('click', action);
        return button;
    }

    function renderItems(section) {
        const items = itemsFor(section);
        itemList.replaceChildren();
        get('empty-items').hidden = items.length !== 0;
        get('add-item').disabled = items.length >= settings.itemLimit;
        items.forEach((item, index) => {
            const label = item.name ?? item.title;
            const row = document.createElement('li');
            row.className = 'layer';
            row.dataset.section = index;
            const edit = itemButton('Sửa ' + label, label, () => editItem(section, index));
            edit.className = 'layer-name';
            const up = itemButton('Đưa lên · ' + label, '↑', () => moveItem(index, index - 1, false));
            const down = itemButton('Đưa xuống · ' + label, '↓', () => moveItem(index, index + 1, true));
            up.disabled = index === 0;
            down.disabled = index === items.length - 1;
            const remove = itemButton('Xóa ' + label, '×', () => {
                updateItems(section, itemsFor(section).filter((_, position) => position !== index), Math.max(0, index - 1));
                focusItem(index);
            });
            remove.className = 'remove-item';
            row.append(dragHandle(), edit, up, down, remove);
            itemList.append(row);
        });
    }

    function focusItem(index) {
        const row = itemList.children[Math.min(index, itemList.children.length - 1)];
        (row?.querySelector('.layer-name') ?? get('add-item')).focus();
    }

    function editItem(section, index) {
        const definition = settings.itemLists[blockType(section)];
        const item = itemsFor(section)[index];
        editingItem = { section, index };
        get('item-dialog-title').textContent = (item ? 'Sửa ' : 'Thêm ') + definition.label.toLowerCase();
        const fields = get('item-fields');
        fields.replaceChildren();
        for (const [key, [label, type, required = true]] of Object.entries(definition.fields)) {
            const wrapper = document.createElement('div');
            const caption = document.createElement('label');
            caption.textContent = label;
            caption.htmlFor = 'item-field-' + key;
            const control = document.createElement(key === 'description' || key === 'quote' ? 'textarea' : 'input');
            control.id = caption.htmlFor;
            control.name = key;
            control.required = required;
            control.maxLength = type === 'text' ? 500 : 2048;
            control.inputMode = type === 'phone' ? 'tel' : (type === 'text' ? 'text' : 'url');
            control.value = item?.[key] ?? '';
            control.addEventListener('input', () => control.setCustomValidity(''));
            wrapper.append(caption);
            if (['image', 'video'].includes(type)) {
                const media = document.createElement('div');
                media.className = 'media-field';
                const text = type === 'video' ? 'Chọn video' : 'Chọn ảnh';
                const pick = itemButton(text + ' · ' + label, text, () => {
                    window.storefrontMediaPicker.open(type, url => {
                        control.value = url;
                        control.setCustomValidity('');
                        control.dispatchEvent(new Event('change'));
                    });
                });
                media.append(control, pick);
                wrapper.append(media);
            } else wrapper.append(control);
            fields.append(wrapper);
            if (type === 'image') {
                const updateImage = attachImagePreview(fields);
                const refreshImage = () => updateImage(control.value.trim(), label);
                control.addEventListener('change', refreshImage);
                refreshImage();
            }
        }
        itemDialog.showModal();
        selectSlide(section, index);
    }

    get('add-item').addEventListener('click', () => editItem(selectedBlock, itemsFor(selectedBlock).length));
    get('cancel-item').addEventListener('click', () => itemDialog.close());
    itemForm.addEventListener('submit', event => {
        event.preventDefault();
        const { section, index } = editingItem;
        const fields = settings.itemLists[blockType(section)].fields;
        const item = {};
        for (const [key, [, type, required = true]] of Object.entries(fields)) {
            const control = itemForm.elements.namedItem(key);
            const value = control.value.trim();
            const assetPattern = type === 'image' ? /^\/themes\/forklift\/[a-z0-9_-]+\.(?:webp|png|jpe?g|avif)$/i
                : /^\/themes\/forklift\/[a-z0-9_-]+\.(?:mp4|webm)$/i;
            const https = /^https:\/\/[^\s\\]+$/.test(value) && URL.canParse(value);
            const valid = (!value && !required) || (value && (type === 'text'
                || (type === 'phone' && /^\+?\d[\d ()-]{7,19}$/.test(value) && value.replace(/\D/g, '').length >= 8)
                || (['image', 'video'].includes(type) && (https || assetPattern.test(value)))));
            if (!valid) {
                control.setCustomValidity(type === 'phone' ? 'Nhập số điện thoại hợp lệ.' : (type === 'text' ? 'Vui lòng nhập nội dung.' : 'Nhập URL HTTPS hoặc đường dẫn tệp có sẵn.'));
                control.reportValidity();
                return;
            }
            item[key] = value;
        }
        const items = [...itemsFor(section)];
        items[index] = item;
        itemDialog.close();
        updateItems(section, items, index);
        focusItem(index);
    });

    function selectSlide(section, index) {
        blocks.get(section)?.surface.dispatchEvent(new CustomEvent('home-items-change', {
            bubbles: true,
            detail: { index },
        }));
    }

    function renderPreviewItems(section, index = 0) {
        const doc = frame.contentDocument;
        const items = itemsFor(section);
        const type = blockType(section);
        for (const container of doc.querySelectorAll(`[data-item-list="${section}"]`)) {
            const template = get(`item-template-${container.hasAttribute('data-phone-footer') ? 'phone-footer' : type}`);
            container.replaceChildren(...items.map((item, position) => {
                const node = doc.importNode(template.content.firstElementChild, true);
                node.dataset.previewItem = position;
                if (node.matches('a')) node.tabIndex = -1;
                for (const el of node.querySelectorAll('[data-item-text]')) el.textContent = item[el.dataset.itemText] ?? '';
                for (const el of node.querySelectorAll('[data-item-alt]')) el.alt = item[el.dataset.itemAlt];
                for (const el of node.querySelectorAll('[data-item-media]')) el.src = item[el.dataset.itemMedia];
                for (const el of node.querySelectorAll('[data-item-media-text]')) el.textContent = item[el.dataset.itemMediaText];
                if (node.hasAttribute('data-item-phone')) node.href = 'tel:' + item.number.replace(/[^+0-9]/g, '');
                return node;
            }));
        }
        for (const el of doc.querySelectorAll(`[data-hide-empty="${section}"]`)) el.hidden = items.length === 0;
        if (section === 'phones') {
            for (const el of doc.querySelectorAll('[data-primary-phone]')) el.textContent = items[0]?.[el.dataset.primaryPhone] ?? '';
        }
        selectSlide(section, index);
    }

    function updateItems(section, items, index) {
        const block = draft.sections[section] ??= {};
        const type = blockType(section);
        const definition = settings.itemLists[type];
        const baseline = published.sections[section]?.items ?? (type === section ? definition.items : definition.defaults);
        const sameAsBaseline = baseline.length === items.length && items.every((item, position) =>
            Object.keys(definition.fields).every(field => (item[field] ?? '') === (baseline[position][field] ?? '')));
        if (!sameAsBaseline) block.items = items;
        else if (published.sections[section]?.items) block.items = structuredClone(published.sections[section].items);
        else delete block.items;
        renderItems(section);
        renderPreviewItems(section, index);
        refreshActions();
    }

    function moveItem(source, target, after) {
        const items = [...itemsFor(selectedBlock)];
        if (source === target || target < 0 || target >= items.length) return;
        const position = target - Number(source < target) + Number(after);
        if (source === position) return;
        const [item] = items.splice(source, 1);
        items.splice(position, 0, item);
        updateItems(selectedBlock, items, position);
        focusItem(position);
    }

    function openRecord(type, id = '') {
        const [label, path] = settings.resources[type];
        const url = new URL(path, window.location.origin);
        if (id) {
            url.searchParams.set('tableAction', 'edit');
            url.searchParams.set('tableActionRecord', id);
        }
        get('record-title').textContent = label;
        get('record-frame').src = url.href;
        recordDialog.showModal();
    }

    for (const button of document.querySelectorAll('button[data-record-type]')) {
        button.addEventListener('click', () => openRecord(button.dataset.recordType));
    }
    recordDialog.addEventListener('close', () => {
        get('record-frame').removeAttribute('src');
        previewScroll = frame.contentWindow.scrollY;
        root = null;
        refreshActions('Đang cập nhật dữ liệu bản xem trước…');
        frame.contentWindow.location.reload();
    });

    function renderList() {
        list.replaceChildren();
        get('empty-sections').hidden = draft.order.length > 0;
        draft.order.forEach((name, index) => {
            const label = blockLabel(name);
            const row = document.createElement('li');
            row.className = 'layer';
            row.dataset.section = name;
            row.toggleAttribute('data-section-hidden', Boolean(draft.sections[name]?.hidden));

            const select = document.createElement('button');
            select.type = 'button';
            select.className = 'layer-name';
            select.textContent = label;
            if (draft.sections[name]?.hidden) {
                const badge = document.createElement('span');
                badge.className = 'section-hidden-label';
                badge.textContent = 'Đang ẩn';
                select.append(badge);
            }
            select.addEventListener('click', () => activate(name, '', true));

            row.append(dragHandle(), select);
            for (const [offset, arrow, action] of [[-1, '↑', 'Lên'], [1, '↓', 'Xuống']]) {
                const move = document.createElement('button');
                move.type = 'button';
                move.textContent = arrow;
                move.setAttribute('aria-label', `${action} · ${label}`);
                move.disabled = !draft.order[index + offset];
                move.addEventListener('click', () => moveBlock(name, draft.order[index + offset], offset > 0));
                row.append(move);
            }
            const hidden = Boolean(draft.sections[name]?.hidden);
            const visibility = itemButton((hidden ? 'Hiện · ' : 'Ẩn · ') + label, hidden ? '○' : '◉', () => {
                activate(name);
                toggleSection(name);
                list.querySelector(`[data-section="${name}"] .section-visibility`).focus({ preventScroll: true });
            });
            visibility.className = 'section-visibility';
            visibility.title = hidden ? 'Hiện khối' : 'Ẩn khối';
            row.append(visibility);
            list.append(row);
        });
    }

    const sectionDialog = get('section-dialog');
    const sectionType = get('section-type');
    let insertion;

    function openSectionPicker(anchor = selectedBlock, placement = 'after', preview = false) {
        if (!root || draft.order.length >= settings.sectionLimit) return;
        insertion = { anchor, placement, preview };
        get('section-dialog-title').textContent = preview && anchor
            ? `Thêm khối phía ${placement === 'before' ? 'trên' : 'dưới'}`
            : 'Thêm khối trang chủ';
        sectionType.replaceChildren(new Option('Chọn loại khối', ''), ...Object.keys(settings.sections)
            .map(type => new Option(settings.sections[type][0], type)));
        sectionDialog.showModal();
    }
    get('add-section').addEventListener('click', () => openSectionPicker());
    get('cancel-section').addEventListener('click', () => sectionDialog.close());
    get('section-form').addEventListener('submit', event => {
        event.preventDefault();
        const type = sectionType.value;
        if (!Object.hasOwn(settings.sections, type)) return;
        sectionDialog.close();
        insertSection(type, insertion);
    });

    get('duplicate-section').addEventListener('click', () => {
        if (selectedBlock) insertSection(blockType(selectedBlock), { source: selectedBlock });
    });

    function insertSection(type, { anchor = selectedBlock, placement = 'after', source = null, preview = false } = {}) {
        if (!root || draft.order.length >= settings.sectionLimit) return;
        let name = type;
        if (source || draft.order.includes(type)) {
            do {
                const bytes = crypto.getRandomValues(new Uint8Array(6));
                const suffix = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
                name = `${type}--${suffix}`;
            } while (blocks.has(name));
        }
        const reference = draft.order.indexOf(anchor);
        const index = reference === -1 ? draft.order.length : reference + Number(placement === 'after');
        draft.order.splice(index, 0, name);
        if (source) draft.sections[name] = structuredClone(draft.sections[source] ?? {});
        if (settings.itemLists[type]) {
            (draft.sections[name] ??= {}).items = structuredClone(source ? itemsFor(source) : settings.itemLists[type].defaults);
        }
        applyDraft();
        renderList();
        activate(name, '', true);
        if (preview && !blocks.get(name).element.hidden) blocks.get(name).handle.focus();
        else focusSection(name);
        refreshActions(source ? 'Đã nhân bản khối vào bản nháp.' : 'Đã thêm khối vào bản nháp.');
    }

    function focusSection(name) {
        (list.querySelector(`[data-section="${name}"] .layer-name`) ?? get('add-section')).focus({ preventScroll: true });
    }

    function toggleSection(name, preview = false) {
        if (!root) return;
        const block = draft.sections[name] ??= {};
        block.hidden = !block.hidden;
        blocks.get(name).element.hidden = block.hidden;
        renderList();
        activate(name, selectedBlock === name ? selectedField : '', !block.hidden);
        if (preview && block.hidden) focusSection(name);
        refreshActions(block.hidden ? 'Đã ẩn khối trong bản nháp.' : 'Đã hiện khối trong bản nháp.');
    }
    get('toggle-section').addEventListener('click', () => toggleSection(selectedBlock));

    function removeSection(name, preview = false) {
        const index = draft.order.indexOf(name);
        if (!root || index === -1) return;
        draft.order.splice(index, 1);
        delete draft.sections[name];
        if (name === blockType(name)) blocks.get(name).element.hidden = true;
        else removePreviewBlock(name);
        if (settings.itemLists[name]) renderPreviewItems(name);
        renderList();
        const next = preview
            ? (draft.order.slice(index).find(section => !blocks.get(section).element.hidden)
                ?? draft.order.slice(0, index).reverse().find(section => !blocks.get(section).element.hidden))
            : draft.order[Math.min(index, draft.order.length - 1)];
        activate(next);
        if (preview && next) blocks.get(next).handle.focus({ preventScroll: true });
        else focusSection(next);
        refreshActions('Đã xóa khối khỏi bản nháp.');
    }
    get('remove-section').addEventListener('click', () => removeSection(selectedBlock));

    function moveBlock(name, target, after, preview = false) {
        const order = draft.order.filter(section => section !== name);
        order.splice(order.indexOf(target) + Number(after), 0, name);
        if (order.every((section, index) => section === draft.order[index])) return;

        draft.order = order;
        const element = blocks.get(name).element;
        const reference = blocks.get(target).element;
        if (after) reference.after(element);
        else reference.before(element);
        renderList();
        activate(name, '', !preview);
        if (preview) blocks.get(name).handle.focus({ preventScroll: true });
        else focusSection(name);
        refreshActions(`Đã chuyển “${blockLabel(name)}” đến vị trí ${order.indexOf(name) + 1}.`);
    }

    function dragHandle() {
        const handle = document.createElement('span');
        handle.className = 'drag-handle';
        handle.draggable = true;
        handle.setAttribute('aria-hidden', 'true');
        handle.title = 'Kéo để đổi thứ tự';
        handle.textContent = '⠿';
        return handle;
    }

    function enableReordering(container, move) {
        let dragged;
        let pendingDrop;
        function clearDrop() {
            pendingDrop?.row.classList.remove('drop-before', 'drop-after');
            pendingDrop = null;
        }

        container.addEventListener('dragstart', event => {
            if (!event.target.matches('.drag-handle')) return;
            dragged = event.target.closest('.layer').dataset.section;
            event.dataTransfer.setData('text/plain', dragged);
            event.dataTransfer.effectAllowed = 'move';
        });
        container.addEventListener('dragover', event => {
            const row = event.target.closest('.layer');
            clearDrop();
            if (dragged === undefined || !row || row.dataset.section === dragged) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            const bounds = row.getBoundingClientRect();
            const after = event.clientY > bounds.top + bounds.height / 2;
            pendingDrop = { row, after };
            row.classList.add(after ? 'drop-after' : 'drop-before');
        });
        container.addEventListener('dragleave', event => {
            if (!container.contains(event.relatedTarget)) clearDrop();
        });
        container.addEventListener('drop', event => {
            event.preventDefault();
            if (dragged !== undefined && pendingDrop) move(dragged, pendingDrop.row.dataset.section, pendingDrop.after);
            clearDrop();
            dragged = undefined;
        });
        container.addEventListener('dragend', () => {
            clearDrop();
            dragged = undefined;
        });
    }

    enableReordering(list, moveBlock);
    enableReordering(itemList, (source, target, after) => moveItem(Number(source), Number(target), after));

    function enablePreviewReordering(container) {
        const doc = container.ownerDocument;
        const view = doc.defaultView;
        const marker = doc.createElement('div');
        marker.className = 'preview-drop-marker';
        marker.hidden = true;
        marker.setAttribute('aria-hidden', 'true');
        doc.body.append(marker);
        let drag;
        let animation;

        function visibleSections() {
            return [...container.children].filter(element => !element.hidden);
        }

        function dropPosition() {
            const others = visibleSections().filter(element => element !== drag.source);
            if (!others.length || drag.x < 0 || drag.x >= doc.documentElement.clientWidth
                || drag.y < 0 || drag.y >= doc.documentElement.clientHeight) return null;
            const next = others.find(element => {
                const bounds = element.getBoundingClientRect();
                return drag.y < bounds.top + bounds.height / 2;
            });
            const target = next ?? others.at(-1);
            const after = !next;
            const neighbour = visibleSections()[visibleSections().indexOf(drag.source) + (after ? -1 : 1)];
            return neighbour === target ? null : { target, after };
        }

        function updateDropMarker() {
            const position = dropPosition();
            marker.hidden = !position;
            if (!position) return;
            const bounds = position.target.getBoundingClientRect();
            marker.style.left = `${bounds.left}px`;
            marker.style.top = `${position.after ? bounds.bottom : bounds.top}px`;
            marker.style.width = `${bounds.width}px`;
        }

        function scrollPreview() {
            const edge = 72;
            const maxSpeed = 15;
            const height = doc.documentElement.clientHeight;
            if (drag.y >= 0 && drag.y <= height) {
                const delta = drag.y < edge ? drag.y - edge : Math.max(0, drag.y - (height - edge));
                if (delta) view.scrollBy(0, maxSpeed * delta / edge);
            }
            updateDropMarker();
            animation = view.requestAnimationFrame(scrollPreview);
        }

        function finish(drop = null) {
            if (!drag) return;
            const { source, handle, pointer } = drag;
            drag = null;
            view.cancelAnimationFrame(animation);
            marker.hidden = true;
            source.removeAttribute('data-preview-dragging');
            if (handle.hasPointerCapture(pointer)) handle.releasePointerCapture(pointer);
            if (drop) moveBlock(source.dataset.homeBlock, drop.target.dataset.homeBlock, drop.after, true);
        }

        container.addEventListener('pointerdown', event => {
            const handle = event.target.closest('.preview-section-handle');
            if (!handle || !event.isPrimary || event.button !== 0 || drag || saving) return;
            event.preventDefault();
            const source = handle.closest('[data-home-block]');
            activate(source.dataset.homeBlock);
            handle.focus({ preventScroll: true });
            handle.setPointerCapture(event.pointerId);
            drag = { source, handle, pointer: event.pointerId, x: event.clientX, y: event.clientY, startY: event.clientY };
        });

        container.addEventListener('pointermove', event => {
            if (drag?.pointer !== event.pointerId) return;
            drag.x = event.clientX;
            drag.y = event.clientY;
            if (!drag.active && Math.abs(drag.y - drag.startY) >= 5) {
                drag.active = true;
                drag.source.setAttribute('data-preview-dragging', '');
                scrollPreview();
            }
        });

        container.addEventListener('pointerup', event => {
            if (drag?.pointer !== event.pointerId) return;
            drag.x = event.clientX;
            drag.y = event.clientY;
            finish(drag.active ? dropPosition() : null);
        });
        for (const event of ['pointercancel', 'lostpointercapture']) {
            container.addEventListener(event, event => {
                if (drag?.pointer === event.pointerId) finish();
            });
        }
        container.addEventListener('keydown', event => {
            if (event.key === 'Escape' && drag) {
                finish();
                return;
            }
            if (!event.target.matches('.preview-section-handle') || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            const after = event.key === 'ArrowDown';
            const source = event.target.closest('[data-home-block]');
            const sections = visibleSections();
            const target = sections[sections.indexOf(source) + (after ? 1 : -1)];
            if (target) {
                moveBlock(source.dataset.homeBlock, target.dataset.homeBlock, after, true);
                event.target.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function setColor(id, value) {
        const block = draft.sections[selectedBlock] ??= {};
        const target = id === 'field-color' ? (block.colors ??= {}) : block;
        const key = id === 'field-color' ? selectedField : id;
        if (value) target[key] = value;
        else delete target[key];
        applyColors(selectedBlock);
        refreshColors();
        refreshActions();
    }
    for (const id of colorInputs) {
        get(id).addEventListener('input', event => setColor(id, event.target.value));
        document.querySelector(`[data-reset="${id}"]`).addEventListener('click', () => setColor(id, null));
    }

    fieldSelect.addEventListener('change', () => {
        activate(selectedBlock, fieldSelect.value, true);
        blocks.get(selectedBlock).fields.get(selectedField)?.focus();
    });
    resetText.addEventListener('click', () => {
        const field = blocks.get(selectedBlock).fields.get(selectedField);
        delete draft.sections[selectedBlock].text[selectedField];
        field.textContent = field.dataset.homeDefault;
        refreshColors();
        refreshActions();
    });

    function registerData(node) {
        const section = node.dataset.homeDataSection;
        const field = node.dataset.homeData;
        if (!dataNodes.has(section)) dataNodes.set(section, new Map());
        const fields = dataNodes.get(section);
        fields.set(field, [...(fields.get(field) ?? []), node]);
    }

    function registerBlock(element) {
        const name = element.dataset.homeBlock;
        const surface = element.matches('[data-home-section]') ? element : element.querySelector('[data-home-section]');
        const fields = new Map([...element.querySelectorAll('[data-home-text]')].map(node => [node.dataset.homeText, node]));
        const doc = element.ownerDocument;
        element.querySelector(':scope > .preview-section-toolbar')?.remove();
        const toolbar = doc.createElement('div');
        toolbar.className = 'preview-section-toolbar';
        toolbar.setAttribute('role', 'group');
        toolbar.setAttribute('aria-label', 'Thao tác khối '+settings.sections[blockType(name)][0]);
        const handle = doc.createElement('button');
        handle.type = 'button';
        handle.className = 'preview-section-handle';
        handle.textContent = '⠿';
        handle.title = 'Kéo để đổi thứ tự khối';
        handle.setAttribute('aria-label', 'Đổi vị trí khối '+settings.sections[blockType(name)][0]);
        handle.setAttribute('aria-keyshortcuts', 'ArrowUp ArrowDown');
        for (const [action, label, caption] of [
            ['before', 'Thêm khối phía trên', '+ Trên'],
            ['after', 'Thêm khối phía dưới', '+ Dưới'],
            ['duplicate', 'Nhân bản khối', 'Nhân bản'],
            ['hide', 'Ẩn khối', 'Ẩn'],
            ['remove', 'Xóa khối', 'Xóa'],
        ]) {
            const button = doc.createElement('button');
            button.type = 'button';
            button.dataset.previewSectionAction = action;
            button.textContent = caption;
            button.title = label;
            button.setAttribute('aria-label', label);
            toolbar.append(button);
        }
        toolbar.append(handle);
        element.append(toolbar);
        blocks.set(name, { element, surface, fields, handle });
        for (const [key, node] of fields) {
            node.contentEditable = 'plaintext-only';
            node.setAttribute('aria-label', settings.sections[blockType(name)][1][key]);
            node.setAttribute('tabindex', '0');
            node.setAttribute('role', 'textbox');
            node.addEventListener('focus', () => activate(name, key));
            node.addEventListener('keydown', event => {
                if (event.key === 'Enter' && !event.isComposing) {
                    event.preventDefault();
                    node.blur();
                }
            });
            node.addEventListener('input', () => {
                const text = (draft.sections[name] ??= {}).text ??= {};
                const value = node.textContent.trim();
                if (value === node.dataset.homeDefault) delete text[key];
                else text[key] = value;
                refreshColors();
                refreshActions();
            });
            node.addEventListener('blur', () => {
                const value = node.textContent.trim();
                if (value) {
                    if (node.textContent !== value) node.textContent = value;
                    return;
                }
                node.textContent = node.dataset.homeDefault;
                delete draft.sections[name]?.text?.[key];
                refreshColors();
                refreshActions('Đã dùng nội dung mặc định cho văn bản trống.');
            });
        }
    }

    function addPreviewBlock(name) {
        const type = blockType(name);
        const element = blocks.get(type).element.cloneNode(true);
        const surface = element.matches('[data-home-section]') ? element : element.querySelector('[data-home-section]');
        element.dataset.homeBlock = name;
        surface.dataset.homeSection = name;
        for (const node of [element, ...element.querySelectorAll('[data-home-element]')]) {
            if (node.dataset.homeElement) node.id = node.dataset.homeElement + '--' + name;
        }
        for (const node of element.querySelectorAll('[data-item-list]')) node.dataset.itemList = name;
        for (const node of element.querySelectorAll('[data-hide-empty]')) node.dataset.hideEmpty = name;
        element.removeAttribute('data-selected');
        for (const node of element.querySelectorAll('[data-home-data]')) {
            node.dataset.homeDataSection = name;
            registerData(node);
        }
        registerBlock(element);
    }

    function removePreviewBlock(name) {
        blocks.get(name).element.remove();
        blocks.delete(name);
        dataNodes.delete(name);
    }

    function prepareFrame() {
        if (saving) return;
        const doc = frame.contentDocument;
        if (doc?.URL === 'about:blank' || root === doc?.querySelector('[data-home-sections]')) return;
        root = null;
        const container = doc?.querySelector('[data-home-sections]');
        if (!container) {
            report('Không tải được bản xem trước. Tải lại trình chỉnh sửa để thử lại.', true);
            return;
        }
        if (container.dataset.homeTheme !== settings.theme || !knownRevisions.has(container.dataset.homeRevision)) {
            report('Trang chủ đã thay đổi. Hãy tải lại trình chỉnh sửa.', true);
            return;
        }

        blocks.clear();
        dataNodes.clear();
        for (const node of doc.querySelectorAll('[data-home-data]')) registerData(node);
        for (const element of container.children) registerBlock(element);

        doc.addEventListener('click', event => {
            const control = event.target.closest('[data-preview-section-action]');
            if (control) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (control.disabled || saving || !root) return;
                const name = control.closest('[data-home-block]').dataset.homeBlock;
                switch (control.dataset.previewSectionAction) {
                    case 'before':
                    case 'after':
                        openSectionPicker(name, control.dataset.previewSectionAction, true);
                        break;
                    case 'duplicate':
                        insertSection(blockType(name), { anchor: name, source: name, preview: true });
                        break;
                    case 'hide':
                        toggleSection(name, true);
                        break;
                    case 'remove':
                        removeSection(name, true);
                        break;
                }
                return;
            }
            const field = event.target.closest('[data-home-text]');
            const item = event.target.closest('[data-preview-item]');
            if (item) {
                event.preventDefault();
                event.stopImmediatePropagation();
                const section = item.parentElement.dataset.itemList;
                activate(section);
                editItem(section, Number(item.dataset.previewItem));
                return;
            }
            const record = event.target.closest('[data-home-record]');
            if (record && !field) {
                event.preventDefault();
                event.stopImmediatePropagation();
                openRecord(record.dataset.homeRecord, record.dataset.recordId);
                return;
            }
            const block = event.target.closest('[data-home-block]');
            const data = event.target.closest('[data-home-data]');
            if (block) activate(block.dataset.homeBlock, field?.dataset.homeText ?? '');
            if (data && !field && !settings.itemLists[data.dataset.homeDataSection]) {
                activate(data.dataset.homeDataSection);
                dataField.value = data.dataset.homeData;
                refreshDataField();
            }
            if (event.target.closest('a, button, summary, form')) {
                event.preventDefault();
                event.stopImmediatePropagation();
                field?.focus();
            }
        }, true);
        doc.addEventListener('auxclick', event => event.preventDefault(), true);
        doc.addEventListener('submit', event => {
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
        for (const control of doc.querySelectorAll('a, button, input, textarea, select')) {
            if (!control.matches('[data-home-record], .preview-section-toolbar button')) control.setAttribute('tabindex', '-1');
        }
        doc.querySelectorAll('header, footer, input, textarea, select').forEach(element => { element.inert = true; });

        root = container;
        applyDraft();
        enablePreviewReordering(container);
        renderList();
        const section = draft.order.includes(selectedBlock) ? selectedBlock : draft.order[0];
        const field = selectedField ?? '';
        selectedBlock = null;
        activate(section, field);
        if (previewScroll !== null) {
            frame.contentWindow.scrollTo(0, previewScroll);
            previewScroll = null;
        }
        const justPublished = status.textContent === 'Đã xuất bản trang chủ.' && !hasChanges();
        refreshActions(justPublished ? status.textContent : undefined);
    }

    function applyDraft() {
        for (const [name, block] of blocks) {
            if (name !== blockType(name) && !draft.order.includes(name)) removePreviewBlock(name);
            else block.element.hidden = !draft.order.includes(name) || Boolean(draft.sections[name]?.hidden);
        }
        for (const name of draft.order) {
            if (!blocks.has(name)) addPreviewBlock(name);
            const { element, fields } = blocks.get(name);
            element.hidden = Boolean(draft.sections[name]?.hidden);
            root.append(element);
            for (const [key, field] of fields) {
                field.textContent = draft.sections[name]?.text?.[key] ?? field.dataset.homeDefault;
            }
            applyColors(name);
            applyData(name);
        }
        for (const name of blocks.keys()) {
            if (settings.itemLists[blockType(name)]) renderPreviewItems(name);
        }
    }

    discardButton.addEventListener('click', () => {
        draft = structuredClone(published);
        applyDraft();
        renderList();
        const available = draft.order.includes(selectedBlock);
        const section = available ? selectedBlock : draft.order[0];
        const field = available ? selectedField : '';
        selectedBlock = null;
        activate(section, field);
        refreshActions('Đã hoàn tác các thay đổi chưa xuất bản.');
    });

    publishButton.addEventListener('click', async () => {
        const layout = cleanLayout(draft);
        for (const [section, values] of Object.entries(layout.sections)) {
            for (const [field, value] of Object.entries(values.text ?? {})) {
                if ([...value].length > 300) {
                    activate(section, field, true);
                    report('Mỗi đoạn văn bản được tối đa 300 ký tự.', true);
                    return;
                }
            }
        }

        saving = true;
        let message;
        let failed = false;
        frame.inert = get('controls').inert = true;
        refreshActions('Đang xuất bản…');
        try {
            const response = await fetch(document.body.dataset.publishUrl, {
                method: 'PUT',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ theme: settings.theme, revision, layout }),
            });
            if (!response.ok) {
                const problem = await response.json().catch(() => ({}));
                const message = response.status === 409 ? problem.message
                    : (Object.values(problem.errors ?? {}).flat()[0] ?? 'Chưa xuất bản được. Các thay đổi vẫn còn trong bản nháp.');
                throw new Error(message);
            }
            revision = (await response.json()).revision;
            knownRevisions.add(revision);
            published = layout;
            message = 'Đã xuất bản trang chủ.';
        } catch (error) {
            failed = true;
            message = error instanceof TypeError ? 'Không kết nối được. Các thay đổi vẫn còn trong bản nháp.' : error.message;
        } finally {
            saving = false;
            frame.inert = get('controls').inert = false;
            if (frame.contentDocument?.readyState === 'complete') prepareFrame();
            if (root) {
                refreshActions();
                report(message, failed);
            }
        }
    });

    document.querySelectorAll('button[data-viewport]').forEach(button => {
        button.addEventListener('click', () => {
            get('stage').dataset.viewport = button.dataset.viewport;
            document.querySelectorAll('button[data-viewport]').forEach(option => {
                option.setAttribute('aria-pressed', String(option === button));
            });
        });
    });
    function guardUnload(event) {
        if (hasChanges()) {
            event.preventDefault();
            event.returnValue = '';
        }
    }
    window.addEventListener('beforeunload', guardUnload);
    frame.addEventListener('load', prepareFrame);
    if (frame.contentDocument?.readyState === 'complete') prepareFrame();
})();
