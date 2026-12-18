(() => {
    const settings = window.homeEditor;
    const get = id => document.getElementById(id);
    const frame = get('preview');
    const list = get('section-list');
    const publishButton = get('publish');
    const discardButton = get('discard');
    const undoButton = get('undo');
    const redoButton = get('redo');
    const fieldSelect = get('field');
    const resetText = get('reset-text');
    const status = get('status');
    const blocks = new Map();
    const dataNodes = new Map();
    const categoryFragments = new Map();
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
    const draftKey = `comora-home-draft:${settings.draftOwner}:${settings.theme}`;
    const undoHistory = [];
    const redoHistory = [];
    let lastSnapshot = JSON.stringify(published);
    let lastGroup;
    let lastEditTime = 0;
    let storageTimer;
    let restored = false;
    try {
        const saved = JSON.parse(localStorage.getItem(draftKey));
        if (saved?.revision === revision) {
            const layout = cleanLayout(saved.layout);
            const snapshot = JSON.stringify(layout);
            if (snapshot !== lastSnapshot) {
                undoHistory.push(lastSnapshot);
                lastSnapshot = snapshot;
                draft = layout;
                restored = true;
            }
        }
    } catch {
        // Editing remains available if browser storage is blocked.
    }
    let selectedBlock;
    let selectedField;
    let root;
    let editingItem;
    let saving = false;
    let previewScroll = null;
    let recordNotice = '';
    let recordObserver;
    let previewReloadNotice = '';

    function updateLink(key, value) {
        const url = new URL(window.location.href);
        if (value) url.searchParams.set(key, value);
        else url.searchParams.delete(key);
        if (url.href !== window.location.href) history.replaceState(history.state, '', url);
    }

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
        for (const name of new Set([...layout.order, ...(layout.sections?.phones ? ['phones'] : [])])) {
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
        return { order: [...layout.order], sections, ...(layout.dock ? { dock: { ...layout.dock } } : {}) };
    }

    function report(message, error = false) {
        status.textContent = message;
        status.toggleAttribute('data-error', error);
    }

    function hasChanges() {
        return JSON.stringify(cleanLayout(draft)) !== JSON.stringify(published);
    }

    function storeDraft() {
        try {
            const saved = JSON.parse(localStorage.getItem(draftKey));
            if (hasChanges()) localStorage.setItem(draftKey, JSON.stringify({ revision, layout: JSON.parse(lastSnapshot) }));
            else if (saved?.revision === revision) localStorage.removeItem(draftKey);
        } catch {
            // Browser storage may be unavailable.
        }
    }

    function recordHistory(group) {
        const snapshot = JSON.stringify(cleanLayout(draft));
        if (snapshot === lastSnapshot) return;
        const now = Date.now();
        if (!group || group !== lastGroup || now - lastEditTime > 850) {
            undoHistory.push(lastSnapshot);
            if (undoHistory.length > 60) undoHistory.shift();
        }
        redoHistory.length = 0;
        lastSnapshot = snapshot;
        lastGroup = group;
        lastEditTime = now;
        clearTimeout(storageTimer);
        storageTimer = setTimeout(storeDraft, 250);
    }

    function refreshActions(message, group) {
        recordHistory(group);
        const dirty = hasChanges();
        publishButton.disabled = discardButton.disabled = !root || !dirty || saving;
        undoButton.disabled = !root || saving || !undoHistory.length;
        redoButton.disabled = !root || saving || !redoHistory.length;
        const atLimit = draft.order.length >= settings.sectionLimit;
        get('add-section').disabled = !root || atLimit;
        get('duplicate-section').disabled = !root || atLimit;
        get('toggle-section').disabled = get('remove-section').disabled = !root;
        if (get('edit-hotlines')) get('edit-hotlines').disabled = !root;
        root?.querySelectorAll('[data-preview-section-action="before"], [data-preview-section-action="after"], [data-preview-section-action="duplicate"]')
            .forEach(button => { button.disabled = atLimit; });
        for (const [name, { element }] of blocks) {
            for (const [action, offset] of [['up', -1], ['down', 1]]) {
                element.querySelector(`:scope > .preview-section-toolbar [data-preview-section-action="${action}"]`).disabled
                    = !adjacentPreviewBlock(name, offset);
            }
            const visibility = element.querySelector(':scope > .preview-section-toolbar [data-preview-section-action="hide"]');
            const label = draft.sections[name]?.hidden ? 'Hiện khối' : 'Ẩn khối';
            visibility.textContent = visibility.title = label;
            visibility.setAttribute('aria-label', label);
            const addChild = element.querySelector(':scope > .preview-section-toolbar [data-preview-section-action="add-child"]');
            if (addChild) addChild.disabled = itemsFor(name).length >= settings.itemLimit;
        }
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
        const inspectorTab = document.querySelector('[data-editor-panel="inspector"]');
        inspectorTab.disabled = !name;
        if (!name) {
            selectedBlock = selectedField = undefined;
            updateLink('section', '');
            get('inspector').hidden = true;
            showPanel('layers');
            return;
        }
        const type = blockType(name);
        get('section-title').textContent = blockLabel(name);
        if (selectedBlock !== name) {
            const options = Object.entries(settings.sections[type][1]).map(([key, label]) => new Option(label, key));
            fieldSelect.replaceChildren(new Option('Chọn trên bản xem trước', ''), ...options);
            get('text-controls').hidden = options.length === 0 || Boolean(settings.itemLists[type]?.sources || settings.itemLists[type]?.options);
            get('inspector').hidden = false;
            const dataFields = Object.entries(settings.dataFields[type] ?? {})
                .filter(([key]) => type !== 'hero' || dataNodes.get(name)?.has(key));
            dataField.replaceChildren(...dataFields.map(([key, [label]]) => new Option(label, key)));
            get('data-controls').hidden = dataFields.length === 0 || Boolean(settings.itemLists[type]);
            get('item-controls').hidden = !settings.itemLists[type];
            if (settings.itemLists[type]) renderItems(name);
        }

        selectedBlock = name;
        updateLink('section', name);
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
        if (scroll) showPanel('inspector');
        if (scroll && !blocks.get(name).element.hidden) {
            (blocks.get(name).fields.get(field) ?? blocks.get(name).element).scrollIntoView({ block: 'nearest' });
        }
    }

    function showPanel(panel) {
        const workspace = get('editor-workspace');
        const previous = workspace.dataset.panel;
        workspace.dataset.panel = panel;
        updateLink('panel', panel === 'preview' ? '' : panel);
        for (const button of document.querySelectorAll('[data-editor-panel]')) {
            const active = button.dataset.editorPanel === panel;
            button.setAttribute('aria-pressed', String(active));
            if (active && previous !== panel && button.offsetWidth && (
                document.activeElement === frame || get('controls').contains(document.activeElement)
            )) {
                button.focus({ preventScroll: true });
            }
        }
    }

    document.querySelectorAll('[data-editor-panel]').forEach(button => {
        button.addEventListener('click', () => showPanel(button.dataset.editorPanel));
    });

    function refreshDataField() {
        const field = dataField.value;
        if (!field) return;
        const [label, type, size] = settings.dataFields[blockType(selectedBlock)][field];
        const nodes = dataNodes.get(selectedBlock)?.get(field) ?? [];
        const value = draft.sections[selectedBlock]?.data?.[field];
        get('data-label').textContent = label;
        dataValue.value = value ?? nodes[0]?.dataset.homeDataDefault ?? '';
        const linkPicker = get('pick-data-link');
        dataValue.hidden = type === 'url';
        linkPicker.hidden = type !== 'url';
        get('data-label').htmlFor = type === 'url' ? linkPicker.id : dataValue.id;
        linkPicker.textContent = dataValue.value || 'Chọn đích liên kết';
        linkPicker.title = dataValue.value || 'Chọn đích liên kết';
        dataValue.inputMode = type === 'phone' ? 'tel' : (type === 'text' ? 'text' : 'url');
        dataValue.maxLength = type === 'text' ? 500 : 2048;
        get('reset-data').disabled = !value;
        const picker = get('pick-data-media');
        picker.hidden = !['image', 'video'].includes(type);
        picker.textContent = type === 'video' ? 'Chọn video từ thư viện' : 'Chọn hoặc tải ảnh';
        updateDataImage(dataValue.value, label, type === 'image' ? size : null);
    }

    function attachImagePreview(container) {
        const preview = get('image-preview-template').content.firstElementChild.cloneNode(true);
        const button = preview.querySelector('button');
        const image = preview.querySelector('img');
        const placeholder = preview.querySelector('.editor-image-placeholder');
        const error = preview.querySelector('[role="status"]');

        image.addEventListener('load', () => {
            button.hidden = false;
            placeholder.hidden = true;
            error.hidden = true;
        });
        image.addEventListener('error', () => {
            button.hidden = true;
            placeholder.hidden = false;
            error.hidden = false;
        });
        container.append(preview);

        return (source, label, size) => {
            preview.hidden = !size;
            const url = size && source && URL.canParse(source, location.origin) ? new URL(source, location.origin) : null;
            if (size) {
                const [width, height] = size;
                preview.style.setProperty('--image-preview-ratio', `${width} / ${height}`);
                placeholder.querySelector('span').textContent = `${width} × ${height} px`;
                image.width = width;
                image.height = height;
            }
            if (!url || (url.origin !== location.origin && url.protocol !== 'https:')) {
                image.removeAttribute('src');
                button.dataset.mediaPreview = '';
                button.hidden = true;
                placeholder.hidden = false;
                error.hidden = !size || !source;
                return;
            }

            image.alt = label;
            button.setAttribute('aria-label', 'Xem ảnh · ' + label);
            button.dataset.mediaTitle = label;
            if (image.src !== url.href) {
                button.hidden = true;
                placeholder.hidden = false;
                error.hidden = true;
                button.dataset.mediaPreview = url.href;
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
                else if (property === 'srcset' && !value) node.removeAttribute('srcset');
                else node.setAttribute(property, value);
            }
        }
        if (blockType(name) === 'hero') {
            for (const picture of blocks.get(name).surface.querySelectorAll('.store-preview-theme-photo ~ .store-hero-images picture')) {
                const desktop = picture.querySelector('img');
                const source = picture.querySelector('source');
                picture.toggleAttribute('data-hero-theme-fallback', desktop.hasAttribute('data-theme-cover-default')
                    && desktop.getAttribute('src') === desktop.dataset.homeDataDefault && !source?.getAttribute('srcset'));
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

    function showSelectedCover() {
        if (blockType(selectedBlock) !== 'hero') return;
        const hero = blocks.get(selectedBlock).surface;
        const picture = dataNodes.get(selectedBlock)?.get(dataField.value)?.[0]?.closest('picture');
        if (picture) {
            const index = [...hero.querySelectorAll('[data-hero-slide]')].indexOf(picture);
            hero.dispatchEvent(new CustomEvent('hero-preview-slide', { detail: index }));
        }
    }

    dataField.addEventListener('change', () => {
        refreshDataField();
        showSelectedCover();
    });
    dataValue.addEventListener('change', () => changeData(dataValue.value.trim()));
    dataValue.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) dataValue.blur();
    });
    get('reset-data').addEventListener('click', () => changeData(''));
    get('pick-data-link').addEventListener('click', () => openCategoryPicker(
        item => changeData(item.path), 'all', dataValue.value,
    ));
    get('pick-data-media').addEventListener('click', () => {
        const [, type, size] = settings.dataFields[blockType(selectedBlock)][dataField.value];
        window.storefrontMediaPicker.open(type, changeData, size);
    });

    function openBlockImage(name, field) {
        activate(name);
        dataField.value = field;
        refreshDataField();
        showSelectedCover();
        get('pick-data-media').click();
    }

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

    function catalogTypeLabel(definition, source = '') {
        return source.startsWith('category-')
            ? (definition.categories[source]?.label ?? 'Danh mục đã gỡ')
            : (definition.sources[source] ?? 'Chọn loại khối');
    }

    function renderItems(section) {
        const items = itemsFor(section);
        const definition = settings.itemLists[blockType(section)];
        const isCatalog = Boolean(definition.sources);
        get('item-heading').textContent = isCatalog ? 'Khối con trong danh mục' : 'Các mục trong khối';
        get('add-item').textContent = isCatalog ? '+ Thêm khối con' : '+ Thêm mục';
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
            if (isCatalog) {
                const type = catalogTypeLabel(definition, item.source);
                const title = document.createElement('span');
                const changeType = itemButton('Đổi loại khối · '+label, type, () => editItem(section, index, true));
                title.textContent = label;
                title.className = 'catalog-item-title';
                changeType.className = 'catalog-item-type';
                changeType.title = 'Đổi loại khối · '+type;
                edit.replaceChildren(title);
                const identity = document.createElement('div');
                identity.className = 'catalog-item-identity';
                identity.append(edit, changeType);
                row.append(dragHandle(), identity);
            } else {
                row.append(dragHandle(), edit);
            }
            const up = itemButton('Đưa lên · ' + label, '↑', () => moveItem(index, index - 1, false));
            const down = itemButton('Đưa xuống · ' + label, '↓', () => moveItem(index, index + 1, true));
            up.disabled = index === 0;
            down.disabled = index === items.length - 1;
            const remove = itemButton('Xóa ' + label, '×', () => {
                updateItems(section, itemsFor(section).filter((_, position) => position !== index), Math.max(0, index - 1));
                focusItem(index);
            });
            remove.className = 'remove-item';
            row.append(up, down, remove);
            itemList.append(row);
        });
    }

    function focusItem(index) {
        const row = itemList.children[Math.min(index, itemList.children.length - 1)];
        (row?.querySelector('.layer-name') ?? get('add-item')).focus();
    }

    const categoryPicker = get('category-picker');
    const categorySearch = get('category-search');
    let categoryRequest;
    let categoryTimer;
    let categoryPage = 1;
    let chooseCategory;
    let targetType = 'category';
    let pickerMode = 'category';
    let currentTarget = '';
    const targetLabels = { category: 'danh mục', product: 'sản phẩm', article: 'bài viết', page: 'trang' };

    function pickTarget(item) {
        chooseCategory(item);
        categoryPicker.close();
    }

    function showTargetType(type) {
        clearTimeout(categoryTimer);
        categoryRequest?.abort();
        targetType = type;
        categorySearch.value = '';
        const external = type === 'external';
        get('external-link-form').hidden = !external;
        for (const id of ['link-search-label', 'category-search', 'category-results', 'category-status']) get(id).hidden = external;
        get('category-pagination').hidden = external || type === 'page';
        get('link-search-label').textContent = 'Tìm '+(targetLabels[type] ?? '');
        for (const button of document.querySelectorAll('[data-link-type]')) {
            button.setAttribute('aria-pressed', String(button.dataset.linkType === type));
            button.hidden = pickerMode === 'internal' && button.dataset.linkType === 'external';
        }
        if (external) {
            const url = get('external-link-url');
            url.value = currentTarget.startsWith('https://') ? currentTarget : '';
            url.setCustomValidity('');
            url.focus();
        } else {
            categorySearch.focus();
            searchCategories();
        }
    }

    async function searchCategories(page = 1) {
        categoryRequest?.abort();
        const request = new AbortController();
        categoryRequest = request;
        const status = get('category-status');
        const results = get('category-results');
        const previous = get('category-previous');
        const next = get('category-next');
        previous.disabled = next.disabled = true;
        results.replaceChildren();
        status.textContent = 'Đang tìm '+targetLabels[targetType]+'…';
        const url = new URL(targetType === 'category' ? settings.categoryUrl
            : settings.linkTargetsUrl.replace(/\/product$/, '/' + targetType), location.origin);
        url.search = new URLSearchParams({ q: categorySearch.value, page });
        try {
            let data;
            if (targetType === 'page') {
                const anchors = settings.theme === 'forklift'
                    ? { catalog: ['#parts', 'Danh mục trên trang chủ'], contact: ['#contact', 'Liên hệ trên trang chủ'], services: ['#service', 'Dịch vụ trên trang chủ'] }
                    : {};
                const pages = [
                    ['/', 'Trang chủ'], ['/phu-tung', 'Tất cả phụ tùng'],
                    ['/tin-tuc', 'Danh sách tin tức'], ['/gio-bao-gia', 'Giỏ báo giá'],
                ];
                for (const [type, [anchor, label]] of Object.entries(anchors)) {
                    const section = draft.order.find(name => blockType(name) === type && !draft.sections[name]?.hidden);
                    if (section) pages.push([section === type ? anchor : anchor+'--'+section, label]);
                }
                const query = categorySearch.value.trim().toLocaleLowerCase('vi');
                data = { page: 1, lastPage: 1, items: pages
                    .filter(([path, name]) => (name+' '+path).toLocaleLowerCase('vi').includes(query))
                    .map(([path, name]) => ({ path, name })) };
            } else {
                const response = await fetch(url, { signal: request.signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                data = await response.json();
            }
            if (request.signal.aborted) return;
            categoryPage = data.page;
            get('category-page').textContent = `Trang ${data.page} / ${data.lastPage}`;
            previous.disabled = data.page <= 1;
            next.disabled = data.page >= data.lastPage;
            status.textContent = data.items.length ? '' : 'Không tìm thấy '+targetLabels[targetType]+'.';
            for (const item of data.items) {
                const row = document.createElement('li');
                const button = itemButton('Chọn '+item.name, '', () => pickTarget(item));
                if (item.image) {
                    const image = document.createElement('img');
                    image.alt = '';
                    image.loading = 'lazy';
                    image.src = item.image;
                    button.append(image);
                }
                const text = document.createElement('span');
                const title = document.createElement('strong');
                title.textContent = item.name;
                const detail = document.createElement('small');
                detail.textContent = item.count === undefined
                    ? (item.detail || item.path) : [item.parent, `${item.count} sản phẩm trực tiếp`].filter(Boolean).join(' · ');
                text.append(title, detail);
                button.append(text);
                row.append(button);
                results.append(row);
            }
        } catch {
            if (!request.signal.aborted) status.textContent = 'Không tải được danh sách. Thử tìm lại.';
        }
    }

    function openCategoryPicker(onChoose, mode = 'category', path = '') {
        chooseCategory = onChoose;
        pickerMode = mode;
        currentTarget = path;
        get('link-types').hidden = !['all', 'internal'].includes(mode);
        get('category-picker-title').textContent = mode === 'category' ? 'Chọn danh mục' : 'Chọn đích liên kết';
        get('category-page').textContent = '';
        categoryPicker.showModal();
        const initial = mode === 'category' ? 'category'
            : mode === 'external' || (mode === 'all' && path.startsWith('https://')) ? 'external'
            : path.startsWith('/san-pham/') ? 'product' : path.startsWith('/tin-tuc/') ? 'article'
            : path && !path.startsWith('/danh-muc/') ? 'page' : 'category';
        showTargetType(initial);
    }

    document.querySelectorAll('[data-link-type]').forEach(button => {
        button.addEventListener('click', () => showTargetType(button.dataset.linkType));
    });
    get('external-link-url').addEventListener('input', event => event.target.setCustomValidity(''));
    get('external-link-form').addEventListener('submit', event => {
        event.preventDefault();
        const input = get('external-link-url');
        const path = input.value.trim();
        if (!/^https:\/\/[^\s\\]+$/.test(path) || !URL.canParse(path)) {
            input.setCustomValidity('Nhập liên kết bắt đầu bằng https://.');
            input.reportValidity();
            return;
        }
        pickTarget({ path });
    });

    categorySearch.addEventListener('input', () => {
        categoryRequest?.abort();
        clearTimeout(categoryTimer);
        categoryTimer = setTimeout(searchCategories, 220);
    });
    get('category-previous').addEventListener('click', () => searchCategories(categoryPage - 1));
    get('category-next').addEventListener('click', () => searchCategories(categoryPage + 1));
    categoryPicker.addEventListener('close', () => {
        clearTimeout(categoryTimer);
        categoryRequest?.abort();
    });

    function editItem(section, index, focusType = false) {
        const definition = settings.itemLists[blockType(section)];
        const item = itemsFor(section)[index];
        editingItem = { section, index };
        get('item-dialog-title').textContent = (item ? 'Sửa ' : 'Thêm ') + definition.label.toLowerCase();
        const fields = get('item-fields');
        fields.replaceChildren();
        let refreshCatalogFields;
        let refreshItemLink;
        const options = definition.options ?? {};
        for (const [key, [label, type, required = true, size]] of Object.entries(definition.fields)) {
            const wrapper = document.createElement('div');
            const caption = document.createElement('label');
            caption.textContent = label;
            caption.htmlFor = 'item-field-' + key;
            const control = document.createElement(type === 'catalog-source' || options[type] ? 'select'
                : (key === 'description' || key === 'quote' ? 'textarea' : 'input'));
            control.id = caption.htmlFor;
            control.name = key;
            control.required = required;
            if (options[type]) {
                control.add(new Option('Chọn '+label.toLowerCase(), ''));
                for (const [value, caption] of Object.entries(options[type])) control.add(new Option(caption, value));
            }
            if (type === 'catalog-source') {
                control.add(new Option('Chọn loại khối', ''));
                for (const [source, name] of Object.entries(definition.sources)) control.add(new Option(name, source));
                const selectedCategory = item?.source?.startsWith('category-') ? item.source : '';
                control.value = selectedCategory ? 'category' : (item?.source ?? '');
                const categoryField = document.createElement('div');
                const categoryLabel = document.createElement('label');
                categoryLabel.htmlFor = 'item-field-category';
                categoryLabel.textContent = 'Danh mục';
                const category = document.createElement('input');
                category.id = categoryLabel.htmlFor;
                category.name = 'category';
                category.type = 'hidden';
                category.value = selectedCategory;
                const categoryButton = itemButton('Chọn danh mục', '', () => openCategoryPicker(option => {
                    category.value = 'category-'+option.id;
                    definition.categories[category.value] = { name: option.name, label: [option.parent, option.name].filter(Boolean).join(' › ') };
                    refreshCatalogFields(true);
                }));
                categoryButton.id = 'item-category-choice';
                categoryLabel.htmlFor = categoryButton.id;
                categoryField.append(categoryLabel, category, categoryButton);
                wrapper.append(caption, control);
                fields.append(wrapper, categoryField);
                const titleForSource = () => control.value === 'category'
                    ? (definition.categories[category.value]?.name ?? '')
                    : (definition.sources[control.value] ?? '');
                let suggestedTitle = titleForSource();
                refreshCatalogFields = (suggestTitle = false) => {
                    const isCategory = control.value === 'category';
                    categoryField.hidden = category.disabled = !isCategory;
                    categoryButton.textContent = definition.categories[category.value]?.label
                        ?? (category.value ? 'Danh mục đã gỡ · Chọn lại' : 'Tìm và chọn danh mục');
                    const eyebrow = fields.querySelector('[data-catalog-eyebrow]');
                    eyebrow.hidden = eyebrow.querySelector('input').disabled = control.value !== 'promotion';
                    const title = itemForm.elements.namedItem('title');
                    const nextTitle = titleForSource();
                    if (suggestTitle && (!title.value.trim() || title.value === suggestedTitle)) {
                        title.value = nextTitle;
                        title.setCustomValidity('');
                    }
                    suggestedTitle = nextTitle;
                };
                control.addEventListener('change', () => refreshCatalogFields(true));
                continue;
            }
            control.maxLength = type === 'text' ? 500 : 2048;
            control.inputMode = type === 'phone' ? 'tel' : (type === 'text' ? 'text' : 'url');
            if (key === 'eyebrow') {
                wrapper.dataset.catalogEyebrow = '';
            }
            control.value = item?.[key] ?? '';
            control.addEventListener('input', () => control.setCustomValidity(''));
            wrapper.append(caption);
            if (type === 'url') {
                control.type = 'hidden';
                const linkType = itemForm.elements.namedItem('link_type');
                const pick = itemButton('Chọn đích liên kết', '', () => openCategoryPicker(target => {
                    control.value = target.path;
                    refreshItemLink();
                }, linkType?.value ?? 'all', control.value));
                pick.id = 'item-field-url-choice';
                pick.className = 'link-choice';
                caption.htmlFor = pick.id;
                const reset = itemButton('Dùng liên kết mặc định', 'Dùng mặc định', () => {
                    control.value = '';
                    refreshItemLink();
                });
                const actions = document.createElement('div');
                actions.className = 'item-link-actions';
                actions.append(pick, reset);
                wrapper.append(control, actions);
                refreshItemLink = (changed = false) => {
                    const mode = linkType?.value;
                    control.required = linkType ? ['external', 'internal'].includes(mode) : required;
                    wrapper.hidden = control.disabled = Boolean(linkType && !control.required);
                    if (changed && control.required && control.value
                        && (mode === 'external') !== control.value.startsWith('https://')) control.value = '';
                    pick.textContent = control.value || (mode === 'external' ? 'Nhập liên kết ngoài' : 'Chọn đích liên kết');
                    reset.hidden = control.required || !control.value;
                };
                linkType?.addEventListener('change', () => refreshItemLink(true));
            } else if (['image', 'video'].includes(type)) {
                const media = document.createElement('div');
                media.className = 'media-field';
                const text = type === 'video' ? 'Chọn video' : 'Chọn ảnh';
                const pick = itemButton(text + ' · ' + label, text, () => {
                    window.storefrontMediaPicker.open(type, url => {
                        control.value = url;
                        control.setCustomValidity('');
                        control.dispatchEvent(new Event('change'));
                    }, size);
                });
                media.append(control, pick);
                wrapper.append(media);
            } else wrapper.append(control);
            fields.append(wrapper);
            if (type === 'image') {
                const updateImage = attachImagePreview(wrapper);
                const refreshImage = () => updateImage(control.value.trim(), label, size);
                control.addEventListener('change', refreshImage);
                refreshImage();
            }
        }
        refreshItemLink?.();
        refreshCatalogFields?.();
        itemDialog.showModal();
        if (focusType) itemForm.elements.namedItem('source').focus();
        selectSlide(section, index);
    }

    get('add-item').addEventListener('click', () => editItem(selectedBlock, itemsFor(selectedBlock).length));
    get('cancel-item').addEventListener('click', () => itemDialog.close());
    itemForm.addEventListener('submit', event => {
        event.preventDefault();
        const { section, index } = editingItem;
        const definition = settings.itemLists[blockType(section)];
        const fields = definition.fields;
        const item = {};
        for (const [key, [, type, required = true]] of Object.entries(fields)) {
            const control = itemForm.elements.namedItem(key);
            if (control.disabled) continue;
            const value = type === 'catalog-source' && control.value === 'category'
                ? itemForm.elements.namedItem('category').value : control.value.trim();
            const assetPattern = type === 'image' ? /^\/themes\/forklift\/[a-z0-9_-]+\.(?:webp|png|jpe?g|avif)$/i
                : /^\/themes\/forklift\/[a-z0-9_-]+\.(?:mp4|webm)$/i;
            const https = /^https:\/\/[^\s\\]+$/.test(value) && URL.canParse(value);
            const internal = /^\/(?![/\\])[^\s\\]*$|^#[a-z][a-z0-9_-]*$/i.test(value);
            const linkType = fields.link_type ? itemForm.elements.namedItem('link_type').value : '';
            const link = linkType === 'external' ? https : linkType === 'internal' ? internal : https || internal;
            if (type === 'url' && (value ? !link : control.required)) {
                get('item-field-url-choice').click();
                return;
            }
            const valid = (!value && !required) || (value && (type === 'text'
                || (definition.options?.[type] && Object.hasOwn(definition.options[type], value))
                || (type === 'catalog-source' && (control.value === 'category'
                    ? /^category-[1-9][0-9]{0,17}$/.test(value) : Object.hasOwn(definition.sources, value)))
                || (type === 'url' && link)
                || (type === 'phone' && /^\+?\d[\d ()-]{7,19}$/.test(value) && value.replace(/\D/g, '').length >= 8)
                || (['image', 'video'].includes(type) && (https || assetPattern.test(value)))));
            if (!valid) {
                if (type === 'catalog-source' && control.value === 'category') {
                    get('item-category-choice').click();
                    return;
                }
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
            if (type === 'catalog') {
                renderPreviewCatalog(container, items);
                continue;
            }
            const template = get(`item-template-${container.hasAttribute('data-phone-footer') ? 'phone-footer' : type}`);
            container.replaceChildren(...items.map((item, position) => {
                const node = doc.importNode(template.content.firstElementChild, true);
                node.dataset.previewItem = position;
                if (type === 'services') {
                    node.querySelector('.service-card-icon').dataset.i = item.icon;
                    node.tabIndex = 0;
                    node.title = 'Sửa thẻ dịch vụ';
                    node.setAttribute('aria-label', 'Sửa '+item.title);
                } else if (node.matches('a')) node.tabIndex = -1;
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

    function renderPreviewCatalog(container, items) {
        const doc = container.ownerDocument;
        const definition = settings.itemLists.catalog;
        function toolbar(actions, index, title) {
            const group = doc.createElement('div');
            group.className = 'preview-section-toolbar preview-catalog-actions';
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', 'Thao tác khối con '+title);
            for (const [action, caption, disabled = false, label = caption] of actions) {
                const button = doc.createElement('button');
                button.type = 'button';
                button.dataset.catalogEdit = action;
                button.dataset.itemIndex = index;
                button.textContent = caption;
                button.setAttribute('aria-label', label);
                button.title = label+' · '+title;
                button.disabled = disabled;
                group.append(button);
            }
            return group;
        }
        container.replaceChildren(...items.map((item, index) => {
            const template = doc.getElementById(`catalog-item-${item.source}`) ?? doc.getElementById('catalog-item-empty');
            const node = template.content.firstElementChild.cloneNode(true);
            node.dataset.previewCatalogItem = '';
            for (const field of node.querySelectorAll('[data-item-text]')) field.textContent = item[field.dataset.itemText] ?? '';
            const link = node.querySelector('[data-catalog-link]');
            link.dataset.catalogEdit = 'link';
            link.dataset.itemIndex = index;
            link.title = 'Chọn đích liên kết';
            if (item.action) link.querySelector('span').textContent = item.action;
            if (item.url) {
                link.href = item.url;
                link.removeAttribute('data-catalog-group-urls');
            }
            const heading = node.querySelector('[data-catalog-heading]');
            heading.dataset.previewItem = index;
            heading.tabIndex = 0;
            heading.title = 'Sửa khối con';
            heading.addEventListener('keydown', event => {
                if (!['Enter', ' '].includes(event.key)) return;
                event.preventDefault();
                heading.click();
            });
            const actions = toolbar([
                ['edit', 'Sửa khối con'],
                ['type', 'Đổi loại', false, 'Đổi loại khối · '+catalogTypeLabel(definition, item.source)],
                ['up', '↑', index === 0, 'Đưa lên'],
                ['down', '↓', index === items.length - 1, 'Đưa xuống'],
                ['remove', 'Xóa khối con'],
            ], index, item.title);
            const row = link.closest('.row');
            if (row) row.append(actions);
            else node.prepend(actions);
            if (/^category-[1-9][0-9]{0,17}$/.test(item.source)) loadCategoryPreview(node, item);
            return node;
        }));
    }

    function loadCategoryPreview(node, item) {
        const grid = node.querySelector('.grid');
        const status = grid.querySelector('.catalog-empty');
        status.textContent = 'Đang tải sản phẩm…';
        const id = item.source.slice('category-'.length);
        if (!categoryFragments.has(id)) {
            const pending = fetch(`${settings.categoryUrl}/${id}/preview`).then(async response => {
                if (!response.ok) throw new Error();
                const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
                const result = fragment.querySelector('[data-category-group]');
                if (!result) throw new Error();
                return result;
            }).catch(error => {
                if (categoryFragments.get(id) === pending) categoryFragments.delete(id);
                throw error;
            });
            categoryFragments.set(id, pending);
        }
        categoryFragments.get(id).then(result => {
            if (!node.isConnected) return;
            node.dataset.categoryGroup = result.dataset.categoryGroup;
            if (!item.url) node.querySelector('[data-catalog-link]').href = result.dataset.categoryUrl;
            if (!item.action) node.querySelector('[data-catalog-link] span').textContent = result.querySelector('[data-catalog-link] span').textContent;
            grid.replaceChildren(...[...result.querySelector('.grid').children].map(child => {
                const card = node.ownerDocument.importNode(child, true);
                for (const link of card.querySelectorAll('a:not([data-home-record])')) link.tabIndex = -1;
                return card;
            }));
        }).catch(() => {
            if (!node.isConnected) return;
            status.textContent = 'Không tải được sản phẩm danh mục.';
            const retry = itemButton('Thử tải lại danh mục', 'Thử lại', event => {
                event.stopPropagation();
                retry.remove();
                loadCategoryPreview(node, item);
            });
            retry.dataset.categoryRetry = '';
            grid.append(retry);
        });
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

    function moveItem(source, target, after, preview = false) {
        const items = [...itemsFor(selectedBlock)];
        if (source === target || target < 0 || target >= items.length) return;
        const position = target - Number(source < target) + Number(after);
        if (source === position) return;
        const [item] = items.splice(source, 1);
        items.splice(position, 0, item);
        updateItems(selectedBlock, items, position);
        if (blockType(selectedBlock) === 'catalog') {
            const container = blocks.get(selectedBlock).surface.querySelector('[data-item-list]');
            const node = container.querySelectorAll('[data-preview-catalog-item]')[position];
            if (preview) {
                const action = after ? 'down' : 'up';
                (node.querySelector(`[data-catalog-edit="${action}"]:enabled`)
                    ?? node.querySelector('[data-catalog-edit="edit"]')).focus({ preventScroll: true });
            }
            scrollToMovedBlock(node);
        }
        if (!preview) focusItem(position);
        refreshActions(`Đã chuyển “${item.title ?? item.name}” đến vị trí ${position + 1}.`);
    }

    function openRecord(type, id = '') {
        const [label, path] = settings.resources[type];
        const url = new URL(path, window.location.origin);
        if (id) {
            url.searchParams.set('tableAction', 'edit');
            url.searchParams.set('tableActionRecord', id);
        }
        openRecordDialog(label, url);
    }

    const sidebarEditSelector = '[data-sidebar-edit], [data-sidebar-category]';

    function openSidebarItem(item) {
        if (item.dataset.sidebarEdit) {
            const url = new URL(settings.menuUrl, window.location.origin);
            url.searchParams.set('action', 'editSidebarItem');
            url.searchParams.set('actionArguments[item]', item.dataset.sidebarEdit);
            url.hash = 'category-sidebar';
            openRecordDialog('Sửa mục trong Danh mục phụ tùng', url);
        } else {
            const [, path] = settings.resources.categories;
            openRecordDialog('Sửa danh mục', new URL(`${path}/${item.dataset.sidebarCategory}/edit`, window.location.origin));
        }
    }

    function openRecordDialog(label, url) {
        if (recordDialog.open) return;
        recordNotice = '';
        get('record-title').textContent = label;
        get('record-frame').src = url.href;
        recordDialog.showModal();
    }

    get('record-frame').addEventListener('load', event => {
        recordObserver?.disconnect();
        if (!recordDialog.open) return;
        const doc = event.target.contentDocument;
        if (!doc?.body) return;
        const readNotice = () => {
            const notices = doc.querySelectorAll('.fi-no-notification:has(.fi-no-notification-icon.fi-color-success) .fi-no-notification-title');
            if (notices.length) recordNotice = notices[notices.length - 1].textContent.trim();
        };
        recordObserver = new MutationObserver(readNotice);
        recordObserver.observe(doc.body, { childList: true, subtree: true });
        readNotice();
    });

    for (const button of document.querySelectorAll('button[data-record-type]')) {
        button.addEventListener('click', () => openRecord(button.dataset.recordType));
    }
    recordDialog.addEventListener('close', () => {
        recordObserver?.disconnect();
        categoryFragments.clear();
        previewReloadNotice = recordNotice;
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
            (draft.sections[name] ??= {}).items = structuredClone(source || name === 'phones'
                ? itemsFor(source ?? name) : settings.itemLists[type].defaults);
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
        if (name === 'phones') draft.sections[name] = { items: structuredClone(itemsFor(name)) };
        else delete draft.sections[name];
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

    function scrollToMovedBlock(element) {
        if (!element?.getClientRects().length) return;
        const view = element.ownerDocument.defaultView;
        view.scrollTo({ top: view.scrollY + element.getBoundingClientRect().top - 12, behavior: 'instant' });
    }

    function adjacentPreviewBlock(name, offset) {
        const visible = draft.order.filter(section => !draft.sections[section]?.hidden);
        const position = visible.indexOf(name);
        return position === -1 ? undefined : visible[position + offset];
    }

    function moveBlock(name, target, after, previewAction = '') {
        if (!target || target === name || !draft.order.includes(target)) return;
        const order = draft.order.filter(section => section !== name);
        order.splice(order.indexOf(target) + Number(after), 0, name);
        if (order.every((section, index) => section === draft.order[index])) return;

        draft.order = order;
        const element = blocks.get(name).element;
        const reference = blocks.get(target).element;
        if (after) reference.after(element);
        else reference.before(element);
        renderList();
        activate(name, selectedBlock === name ? selectedField : '');
        refreshActions(`Đã chuyển “${blockLabel(name)}” đến vị trí ${order.indexOf(name) + 1}.`);
        if (previewAction) {
            const nextFocus = element.querySelector(`[data-preview-section-action="${previewAction}"]:enabled`)
                ?? blocks.get(name).handle;
            nextFocus.focus({ preventScroll: true });
        }
        else focusSection(name);
        scrollToMovedBlock(element);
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
            if (drop) moveBlock(source.dataset.homeBlock, drop.target.dataset.homeBlock, drop.after, 'handle');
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
            const name = event.target.closest('[data-home-block]').dataset.homeBlock;
            moveBlock(name, adjacentPreviewBlock(name, after ? 1 : -1), after, 'handle');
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
        refreshActions(undefined, `color:${selectedBlock}:${selectedField}:${id}`);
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
        const isCatalog = blockType(name) === 'catalog' && settings.itemLists.catalog;
        if (isCatalog || blockType(name) === 'services') toolbar.classList.add('preview-nested-parent-toolbar');
        toolbar.setAttribute('role', 'group');
        toolbar.setAttribute('aria-label', 'Thao tác khối '+settings.sections[blockType(name)][0]);
        const handle = doc.createElement('button');
        handle.type = 'button';
        handle.className = 'preview-section-handle';
        handle.textContent = '⠿';
        handle.title = 'Kéo để đổi thứ tự khối';
        handle.setAttribute('aria-label', 'Đổi vị trí khối '+settings.sections[blockType(name)][0]);
        handle.setAttribute('aria-keyshortcuts', 'ArrowUp ArrowDown');
        for (const [groupLabel, actions] of [
            ['Di chuyển', [['up', 'Di chuyển lên', '↑'], ['down', 'Di chuyển xuống', '↓']]],
            ['Thêm khối', [
                ['before', 'Thêm khối phía trên', '+ Trên'],
                ['after', 'Thêm khối phía dưới', '+ Dưới'],
                ...(blockType(name) === 'catalog' && settings.itemLists.catalog ? [['add-child', 'Thêm khối con', '+ Khối con']] : []),
            ]],
            ['Tùy chọn khối', [['duplicate', 'Nhân bản khối', 'Nhân bản'], ['hide', 'Ẩn khối', 'Ẩn khối'], ['remove', 'Xóa khối', 'Xóa khối']]],
            ...(['hero', 'image'].includes(blockType(name)) ? [['Media', [['image', 'Đổi ảnh từ thư viện', 'Đổi ảnh']]]] : []),
        ]) {
            const group = doc.createElement('div');
            group.className = 'preview-toolbar-group';
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', groupLabel);
            if (groupLabel === 'Di chuyển') group.append(handle);
            for (const [action, label, caption] of actions) {
                const button = doc.createElement('button');
                button.type = 'button';
                button.dataset.previewSectionAction = action;
                button.textContent = caption;
                button.title = label;
                button.setAttribute('aria-label', label);
                group.append(button);
            }
            toolbar.append(group);
        }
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
                refreshActions(undefined, `text:${name}:${key}`);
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
        categoryFragments.clear();
        for (const item of doc.querySelectorAll('[data-category-id]')) {
            categoryFragments.set(item.dataset.categoryId, Promise.resolve(item));
        }
        for (const node of doc.querySelectorAll('[data-home-data]')) registerData(node);
        for (const element of container.children) registerBlock(element);

        const primaryPhone = doc.querySelector('header [data-primary-phone]')?.closest('button');
        if (primaryPhone) {
            primaryPhone.dataset.editPrimaryPhone = '';
            primaryPhone.title = 'Sửa tư vấn viên và số điện thoại';
            primaryPhone.setAttribute('aria-label', primaryPhone.title);
            primaryPhone.removeAttribute('aria-expanded');
            primaryPhone.removeAttribute('aria-controls');
        }

        function editSidebar(event) {
            const item = event.target.closest(sidebarEditSelector);
            if (!item || saving || !root) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            openSidebarItem(item);
        }
        doc.addEventListener('dblclick', editSidebar, true);
        doc.addEventListener('keydown', event => {
            if (event.key === 'Enter') editSidebar(event);
        }, true);
        doc.addEventListener('click', event => {
            if (event.target.closest('button[data-edit-primary-phone]')) {
                event.preventDefault();
                event.stopImmediatePropagation();
                editPrimaryPhone();
                return;
            }
            if (event.target.closest('[data-category-retry]')) return;
            if (event.target.closest('#mobile-navigation, [data-mobile-menu-open], [data-directory] > summary, .directory-sidebar > details > summary') &&
                !event.target.closest('#mobile-navigation a')) return;
            const sidebarItem = event.target.closest(sidebarEditSelector);
            if (sidebarItem) {
                if (!sidebarItem.matches('summary')) event.preventDefault();
                return;
            }
            const catalogControl = event.target.closest('[data-catalog-edit]');
            if (catalogControl) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (catalogControl.disabled || saving || !root) return;
                const section = catalogControl.closest('[data-item-list]').dataset.itemList;
                const index = Number(catalogControl.dataset.itemIndex);
                activate(section);
                switch (catalogControl.dataset.catalogEdit) {
                    case 'link':
                        editItem(section, index);
                        get('item-field-url-choice').click();
                        break;
                    case 'edit':
                        editItem(section, index);
                        break;
                    case 'type':
                        editItem(section, index, true);
                        break;
                    case 'up':
                        moveItem(index, index - 1, false, true);
                        break;
                    case 'down':
                        moveItem(index, index + 1, true, true);
                        break;
                    case 'remove':
                        updateItems(section, itemsFor(section).filter((_, position) => position !== index), Math.max(0, index - 1));
                        focusItem(index);
                        break;
                }
                return;
            }
            const control = event.target.closest('[data-preview-section-action]');
            if (control) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (control.disabled || saving || !root) return;
                const name = control.closest('[data-home-block]').dataset.homeBlock;
                switch (control.dataset.previewSectionAction) {
                    case 'image': {
                        const block = blocks.get(name);
                        const picture = block.surface.querySelector('[data-hero-slide]:not([hidden])');
                        const mobile = get('stage').dataset.viewport === 'mobile';
                        const field = picture?.querySelector(mobile ? 'source' : 'img')?.dataset.homeData ?? 'image';
                        openBlockImage(name, field);
                        break;
                    }
                    case 'add-child':
                        activate(name);
                        editItem(name, itemsFor(name).length, true);
                        break;
                    case 'up':
                        moveBlock(name, adjacentPreviewBlock(name, -1), false, 'up');
                        break;
                    case 'down':
                        moveBlock(name, adjacentPreviewBlock(name, 1), true, 'down');
                        break;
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
                const section = item.closest('[data-item-list]').dataset.itemList;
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
            if (event.target.closest('[data-hero-step]')) return;
            if (block) {
                activate(block.dataset.homeBlock, field?.dataset.homeText ?? '');
                showPanel('inspector');
            }
            if (data && !field && !settings.itemLists[data.dataset.homeDataSection]) {
                activate(data.dataset.homeDataSection);
                dataField.value = data.dataset.homeData;
                refreshDataField();
                if (!get('pick-data-link').hidden) get('pick-data-link').click();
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
            if (control === primaryPhone || control.matches('[data-mobile-menu-open], [data-mobile-menu-close]')) continue;
            if (control.closest('header') && !control.closest('[data-directory]')) control.inert = true;
            if (!control.matches(sidebarEditSelector + ', [data-home-record], [data-catalog-edit], .preview-section-toolbar button')) control.setAttribute('tabindex', '-1');
        }
        doc.querySelectorAll('footer, input, textarea, select').forEach(element => { element.inert = true; });

        root = container;
        applyDraft();
        enablePreviewReordering(container);
        renderList();
        const linkedSection = new URLSearchParams(window.location.search).get('section');
        const section = draft.order.includes(linkedSection) ? linkedSection : draft.order[0];
        const field = selectedField ?? '';
        selectedBlock = null;
        activate(section, field);
        const panel = new URLSearchParams(window.location.search).get('panel');
        if (section && panel === 'inspector') showPanel('inspector');
        else if (panel === 'layers') showPanel('layers');
        if (previewScroll !== null) {
            frame.contentWindow.scrollTo(0, previewScroll);
            previewScroll = null;
        }
        const justPublished = status.textContent === 'Đã xuất bản trang chủ.' && !hasChanges();
        refreshActions(previewReloadNotice || (restored ? 'Đã khôi phục bản nháp trên trình duyệt này.' : (justPublished ? status.textContent : undefined)));
        restored = false;
        previewReloadNotice = '';
    }

    function applyDraft() {
        applyDock();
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

    function applyDock() {
        const dock = frame.contentDocument?.querySelector('.dock[data-dock-side]');
        if (!dock || !get('dock-controls')) return;
        const values = { ...settings.dockDefaults, ...draft.dock };
        for (const key of ['side', 'first', 'offset']) get('dock-'+key).value = values[key];
        dock.dataset.dockSide = values.side;
        dock.dataset.dockFirst = values.first;
        dock.style.setProperty('--dock-offset', values.offset+'px');
        const first = dock.querySelector(`button[data-i="${values.first}"]`);
        if (first && first !== dock.firstElementChild) dock.prepend(first);
    }

    for (const key of ['side', 'first', 'offset']) {
        get('dock-'+key)?.addEventListener('change', event => {
            if (!root) return;
            const input = event.target;
            if (!input.checkValidity()) {
                input.reportValidity();
                return;
            }
            const value = key === 'offset' ? Number(input.value) : input.value;
            const current = { ...draft.dock };
            if (value === settings.dockDefaults[key]) delete current[key];
            else current[key] = value;
            if (Object.keys(current).length) draft.dock = current;
            else delete draft.dock;
            applyDock();
            refreshActions();
        });
    }

    function editPrimaryPhone(scroll = false) {
        if (!root || saving) return;
        if (!draft.order.includes('phones')) {
            if (draft.order.length >= settings.sectionLimit) {
                report('Trang chủ đã đạt giới hạn số khối.', true);
                return;
            }
            insertSection('phones', { anchor: draft.order.find(name => blockType(name) === 'hero') });
        }
        activate('phones', '', scroll);
        editItem('phones', 0);
    }

    get('edit-hotlines')?.addEventListener('click', () => editPrimaryPhone(true));

    function restoreLayout(layout, message) {
        draft = layout;
        lastSnapshot = JSON.stringify(layout);
        lastGroup = undefined;
        applyDraft();
        renderList();
        const available = draft.order.includes(selectedBlock);
        const section = available ? selectedBlock : draft.order[0];
        const field = available ? selectedField : '';
        selectedBlock = null;
        activate(section, field);
        storeDraft();
        refreshActions(message);
    }

    function stepHistory(source, destination, message) {
        if (!root || saving || !source.length) return;
        destination.push(lastSnapshot);
        restoreLayout(JSON.parse(source.pop()), message);
    }

    undoButton.addEventListener('click', () => stepHistory(undoHistory, redoHistory, 'Đã hoàn tác một bước.'));
    redoButton.addEventListener('click', () => stepHistory(redoHistory, undoHistory, 'Đã làm lại một bước.'));
    discardButton.addEventListener('click', () => {
        if (!confirm('Bỏ toàn bộ thay đổi chưa xuất bản?')) return;
        undoHistory.length = redoHistory.length = 0;
        restoreLayout(structuredClone(published), 'Đã bỏ bản nháp và quay về bản đã xuất bản.');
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
            const nextRevision = (await response.json()).revision;
            const currentRevision = revision;
            try {
                if (JSON.parse(localStorage.getItem(draftKey))?.revision === currentRevision) localStorage.removeItem(draftKey);
            } catch {
                // Publishing does not depend on browser storage.
            }
            revision = nextRevision;
            knownRevisions.add(revision);
            published = layout;
            undoHistory.length = redoHistory.length = 0;
            lastGroup = undefined;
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

    const viewportButtons = document.querySelectorAll('button[data-viewport]');
    function setViewport(viewport) {
        get('stage').dataset.viewport = viewport;
        for (const button of viewportButtons) {
            button.setAttribute('aria-pressed', String(button.dataset.viewport === viewport));
        }
        updateLink('viewport', viewport === 'desktop' ? '' : viewport);
    }
    if (new URLSearchParams(window.location.search).get('viewport') === 'mobile') setViewport('mobile');
    viewportButtons.forEach(button => {
        button.addEventListener('click', () => setViewport(button.dataset.viewport));
    });
    function guardUnload(event) {
        if (hasChanges()) {
            storeDraft();
            event.preventDefault();
            event.returnValue = '';
        }
    }
    window.addEventListener('pagehide', storeDraft);
    window.addEventListener('beforeunload', guardUnload);
    frame.addEventListener('load', prepareFrame);
    if (frame.contentDocument?.readyState === 'complete') prepareFrame();
})();
