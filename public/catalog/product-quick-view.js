(() => {
    const dialog = document.querySelector('[data-product-quick-dialog]');
    if (!dialog?.showModal) return;

    const title = dialog.querySelector('#product-quick-title');
    const photo = dialog.querySelector('[data-quick-photo]');
    const fields = {
        category: dialog.querySelector('[data-quick-category]'),
        sku: dialog.querySelector('[data-quick-sku]'),
        availability: dialog.querySelector('[data-quick-availability]'),
        price: dialog.querySelector('[data-quick-price]'),
    };
    const detail = dialog.querySelector('[data-quick-detail]');
    let opener;

    document.documentElement.classList.add('has-product-quick-view');
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-product-quick-view]');
        if (!button || dialog.open) return;

        const card = button.closest('[data-product-actions]');
        const link = card.querySelector('[data-product-link]');
        title.textContent = link.querySelector('h3').textContent.trim();
        detail.href = link.href;

        const image = link.querySelector('img').cloneNode();
        image.loading = 'eager';
        const caption = link.querySelector('.product-image-caption');
        photo.replaceChildren(image);
        if (caption) photo.append(caption.cloneNode(true));

        for (const [field, element] of Object.entries(fields)) {
            const value = field === 'sku'
                ? (card.dataset.productSku ? `Mã phụ tùng: ${card.dataset.productSku}` : '')
                : link.querySelector(`[data-product-${field}]`)?.textContent.trim();
            element.textContent = value ?? '';
            element.hidden = !value;
        }

        opener = button;
        dialog.showModal();
    });

    dialog.querySelector('[data-quick-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const bounds = dialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right
            || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => opener?.focus({preventScroll: true}));
})();
