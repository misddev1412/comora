(() => {
    if (window.comoraMediaPreviewInstalled) return;
    window.comoraMediaPreviewInstalled = true;

    let dialog;
    let opener;

    function getDialog() {
        if (dialog?.isConnected) return dialog;

        dialog = document.createElement('dialog');
        dialog.className = 'media-viewer';
        dialog.setAttribute('aria-labelledby', 'media-viewer-title');
        dialog.innerHTML = `
            <header><h2 id="media-viewer-title"></h2>
                <button type="button" aria-label="Đóng bản xem trước" autofocus>×</button>
            </header>
            <div class="media-viewer-content"></div>
        `;
        dialog.querySelector('button').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
        dialog.addEventListener('close', () => {
            dialog.querySelector('.media-viewer-content').replaceChildren();
            opener?.focus();
        });
        document.body.append(dialog);

        return dialog;
    }

    document.addEventListener('click', (event) => {
        const target = event.target.closest('[data-media-preview]');
        if (!target) return;

        const source = target.dataset.mediaPreview || target.querySelector('img')?.currentSrc;
        if (!source) return;
        let url;
        try {
            url = new URL(source, location.href);
        } catch {
            return;
        }
        if (!['https:', 'http:'].includes(url.protocol)) return;

        event.preventDefault();
        event.stopPropagation();
        const viewer = getDialog();
        const isVideo = target.dataset.mediaType === 'video';
        const title = target.dataset.mediaTitle || (isVideo ? 'Xem video' : 'Xem ảnh');
        const media = document.createElement(isVideo ? 'video' : 'img');
        const content = viewer.querySelector('.media-viewer-content');
        media.referrerPolicy = 'no-referrer';
        if (isVideo) {
            media.controls = true;
            media.playsInline = true;
            media.setAttribute('aria-label', title);
        } else {
            media.alt = title;
        }

        media.addEventListener('error', () => {
            if (!content.contains(media)) return;
            const message = document.createElement('p');
            message.textContent = 'Không tải được tệp xem trước.';
            content.replaceChildren(message);
        });
        media.src = url.href;
        content.replaceChildren(media);
        viewer.querySelector('h2').textContent = title;
        opener = target;
        if (!viewer.open) viewer.showModal();
    }, true);
})();
