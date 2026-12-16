(() => {
    const gallery = document.querySelector('[data-product-gallery]');
    if (!gallery) return;

    const image = gallery.querySelector('[data-media-image]');
    const video = gallery.querySelector('[data-media-video]');
    const enlarge = gallery.querySelector('[data-media-enlarge]');
    const thumbnails = gallery.querySelector('.product-detail-thumbnails');
    const dialog = gallery.querySelector('.product-image-dialog');

    if (dialog && enlarge) {
        const viewport = dialog.querySelector('[data-media-zoom-viewport]');
        const dialogImage = dialog.querySelector('[data-media-dialog-image]');
        const close = dialog.querySelector('[data-media-close]');
        const zoomOut = dialog.querySelector('[data-media-zoom="out"]');
        const zoomIn = dialog.querySelector('[data-media-zoom="in"]');
        const reset = dialog.querySelector('[data-media-zoom="reset"]');
        let zoom = 100;

        function setZoom(value) {
            zoom = value;
            viewport.style.setProperty('--media-scale', zoom + '%');
            viewport.classList.toggle('is-zoomed', zoom > 100);
            viewport.tabIndex = zoom > 100 ? 0 : -1;
            viewport.scrollLeft = (viewport.scrollWidth - viewport.clientWidth) / 2;
            viewport.scrollTop = (viewport.scrollHeight - viewport.clientHeight) / 2;
            zoomOut.disabled = zoom === 100;
            zoomIn.disabled = zoom === 250;
            reset.textContent = zoom + '%';
            reset.setAttribute('aria-label', 'Mức phóng ' + zoom + '%. Về kích thước ban đầu');
        }

        enlarge.hidden = image.hidden;
        enlarge.addEventListener('click', () => {
            dialogImage.src = image.currentSrc || image.src;
            dialog.showModal();
            setZoom(100);
        });
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => {
            if (event.target === dialog) dialog.close();
        });
        zoomOut.addEventListener('click', () => setZoom(Math.max(100, zoom - 50)));
        zoomIn.addEventListener('click', () => setZoom(Math.min(250, zoom + 50)));
        reset.addEventListener('click', () => setZoom(100));
    }

    if (thumbnails) {
        thumbnails.hidden = false;
        thumbnails.addEventListener('click', event => {
            const selected = event.target.closest('button[data-media-url]');
            if (!selected || selected.getAttribute('aria-pressed') === 'true') return;

            thumbnails.querySelector('[aria-pressed="true"]').setAttribute('aria-pressed', 'false');
            selected.setAttribute('aria-pressed', 'true');
            const isVideo = selected.dataset.mediaType === 'video';
            if (video) {
                video.pause();
                video.hidden = !isVideo;
                if (isVideo) {
                    video.src = selected.dataset.mediaUrl;
                } else if (video.hasAttribute('src')) {
                    video.removeAttribute('src');
                    video.load();
                }
            }
            image.hidden = isVideo;
            if (!isVideo) image.src = selected.dataset.mediaUrl;
            if (enlarge) enlarge.hidden = isVideo;
        });
    }
})();
