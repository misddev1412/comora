(() => {
    const settings = window.homeEditor.media;
    const get = id => document.getElementById(id);
    const dialog = get('media-picker');
    const search = get('media-search');
    const fileInput = get('media-upload-file');
    const upload = get('upload-media');
    const close = get('close-media');
    const previous = get('media-previous');
    const next = get('media-next');
    const preview = get('media-video-preview');
    const grid = get('media-grid');
    const formatter = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 });
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let type;
    let onChoose;
    let page = 1;
    let hasMore = false;
    let busy = false;
    let loading = false;
    let listRequest;
    let searchTimer;

    function report(message, error = false) {
        const status = get('media-status');
        status.textContent = message;
        status.toggleAttribute('data-error', error);
    }

    function refreshControls() {
        close.disabled = search.disabled = busy;
        upload.disabled = busy || !settings.uploadEnabled;
        previous.disabled = busy || loading || page <= 1;
        next.disabled = busy || loading || !hasMore;
        get('media-page').textContent = `Trang ${page}`;
    }

    function stopPreview() {
        preview.pause();
        preview.removeAttribute('src');
        preview.load();
        preview.hidden = true;
    }

    function choose(file) {
        if (busy) return;
        onChoose(file.url);
        dialog.close();
    }

    function previewVideo(file) {
        preview.src = file.url;
        preview.hidden = false;
        preview.setAttribute('aria-label', file.name);
        preview.focus();
    }

    function render(files) {
        const items = files.map(file => {
            const row = document.createElement('li');
            const option = document.createElement('button');
            option.className = 'media-option';
            option.type = 'button';
            option.title = file.name;
            option.setAttribute('aria-label', 'Dùng ' + file.name);
            option.addEventListener('click', () => choose(file));

            const thumbnail = document.createElement(type === 'image' ? 'img' : 'span');
            if (type === 'image') {
                thumbnail.src = file.url;
                thumbnail.alt = '';
                thumbnail.loading = 'lazy';
            } else {
                thumbnail.className = 'media-video-label';
                thumbnail.textContent = 'Video';
            }
            const name = document.createElement('span');
            name.className = 'media-file-name';
            name.textContent = file.name;
            const size = document.createElement('span');
            size.className = 'media-file-size';
            size.textContent = file.size >= 1024 * 1024
                ? formatter.format(file.size / (1024 * 1024)) + ' MB'
                : formatter.format(file.size / 1024) + ' KB';
            option.append(thumbnail, name, size);
            row.append(option);
            if (type === 'video') {
                const play = document.createElement('button');
                play.type = 'button';
                play.textContent = 'Xem trước';
                play.setAttribute('aria-label', 'Xem trước ' + file.name);
                play.addEventListener('click', () => previewVideo(file));
                row.append(play);
            }
            return row;
        });
        grid.replaceChildren(...items);
    }

    async function loadPage() {
        listRequest?.abort();
        const request = listRequest = new AbortController();
        const url = new URL(settings[type].url, location.origin);
        url.searchParams.set('q', search.value.trim());
        url.searchParams.set('page', page);
        loading = true;
        stopPreview();
        refreshControls();
        grid.replaceChildren();
        report('Đang tải thư viện…');
        try {
            const response = await fetch(url, { signal: request.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Không tải được thư viện media.');
            const data = await response.json();
            if (request.signal.aborted) return;
            hasMore = data.hasMore;
            render(data.files);
            const availability = settings.uploadEnabled ? '' : ' Kho lưu trữ chưa được cấu hình để tải lên.';
            const description = data.files.length ? 'Chọn tệp để dùng.' : 'Không tìm thấy tệp phù hợp.';
            report(description + availability);
        } catch (error) {
            if (!request.signal.aborted) {
                hasMore = false;
                report('Không tải được thư viện. Thử mở lại hoặc tìm theo tên tệp.', true);
            }
        } finally {
            if (request === listRequest) {
                loading = false;
                refreshControls();
            }
        }
    }

    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        page = 1;
        loadPageAfterTyping();
    });

    function loadPageAfterTyping() {
        listRequest?.abort();
        loading = true;
        refreshControls();
        searchTimer = setTimeout(loadPage, 250);
    }

    previous.addEventListener('click', () => { page--; loadPage(); });
    next.addEventListener('click', () => { page++; loadPage(); });
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        clearTimeout(searchTimer);
        listRequest?.abort();
        stopPreview();
        onChoose = null;
    });

    upload.addEventListener('click', () => fileInput.click());
    fileInput.addEventListener('change', async () => {
        const file = fileInput.files[0];
        fileInput.value = '';
        if (!file || busy) return;

        const limit = settings[type].maxSize;
        if (file.size > limit) {
            report(`Tệp vượt quá giới hạn ${limit / (1024 * 1024)} MB.`, true);
            return;
        }

        clearTimeout(searchTimer);
        listRequest?.abort();
        busy = true;
        stopPreview();
        refreshControls();
        grid.inert = true;
        report(`Đang tải lên ${file.name}…`);

        const body = new FormData();
        body.append('file', file);
        try {
            const response = await fetch(settings[type].url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body,
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || !data.url) {
                throw new Error(data.errors?.file?.[0] ?? data.message ?? 'Không tải được tệp. Vui lòng thử lại.');
            }
            busy = false;
            choose(data);
        } catch (error) {
            report(error instanceof TypeError ? 'Mất kết nối khi tải tệp. Vui lòng thử lại.' : error.message, true);
        } finally {
            busy = false;
            grid.inert = false;
            refreshControls();
        }
    });

    window.storefrontMediaPicker = {
        open(mediaType, callback, size) {
            type = mediaType;
            onChoose = callback;
            page = 1;
            hasMore = false;
            search.value = '';
            fileInput.accept = settings[type].accept.join(',');
            get('media-title').textContent = type === 'image' ? 'Thư viện ảnh' : 'Thư viện video';
            upload.textContent = type === 'image' ? 'Tải ảnh lên' : 'Tải video lên';
            const note = get('media-upload-note');
            note.hidden = !settings.uploadEnabled;
            const formats = type === 'image' ? 'JPG, PNG, WebP, AVIF hoặc GIF' : 'MP4 hoặc WebM';
            const dimensions = size ? `Ảnh gợi ý ${size.join(' × ')} px · ` : '';
            note.textContent = `${dimensions}${formats} · Tối đa ${settings[type].maxSize / (1024 * 1024)} MB. Tệp tải lên có URL công khai.`;
            dialog.showModal();
            search.focus();
            loadPage();
        },
    };
})();
