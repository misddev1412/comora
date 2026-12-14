(() => {
    const picker = document.getElementById('product-variant');
    if (!picker) return;

    const price = document.getElementById('variant-price');
    const stock = document.getElementById('variant-stock');
    const sku = document.getElementById('variant-sku');

    function showVariant() {
        const option = picker.selectedOptions[0];
        if (!option) return;

        price.textContent = option.dataset.price;
        stock.textContent = option.dataset.stock;
        sku.textContent = option.dataset.sku;
    }

    picker.addEventListener('change', showVariant);
    window.addEventListener('pageshow', showVariant);
    showVariant();
})();
