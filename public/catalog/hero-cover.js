document.querySelectorAll('[data-hero-controls]').forEach(controls => { controls.hidden = false; });

document.addEventListener('click', event => {
    const button = event.target.closest('[data-hero-step]');
    if (!button) return;

    const hero = button.closest('.hero');
    const slides = [...hero.querySelectorAll('[data-hero-slide]')];
    if (slides.length < 2) return;

    const active = slides.findIndex(slide => !slide.hidden);
    const next = (active + Number(button.dataset.heroStep) + slides.length) % slides.length;
    hero.dispatchEvent(new CustomEvent('hero-preview-slide', { detail: next }));
});

document.addEventListener('hero-preview-slide', event => {
    const hero = event.target;
    const slides = [...hero.querySelectorAll('[data-hero-slide]')];
    slides.forEach((slide, index) => { slide.hidden = index !== event.detail; });
    const count = hero.querySelector('[data-hero-count]');
    if (count) count.textContent = `${event.detail + 1} / ${slides.length}`;
}, true);
