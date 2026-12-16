(() => {
    const script = document.currentScript;
    const visitorKey = 'comora.storefront.visitor';
    const reportKey = 'comora.storefront.lastReport';
    const interactionEvents = ['pointerdown', 'keydown', 'wheel'];
    const counters = document.querySelectorAll('[data-storefront-visit]');
    let nextReport = 0;
    let lastRendered = 0;

    function visitorId() {
        let visitor = localStorage.getItem(visitorKey);
        if (!visitor) {
            visitor = crypto.randomUUID();
            localStorage.setItem(visitorKey, visitor);
        }

        return visitor;
    }

    async function renderCounts(response, requestedAt) {
        if (response.status !== 200) return;
        const counts = await response.json();
        if (requestedAt < lastRendered) return;
        lastRendered = requestedAt;
        for (const counter of counters) {
            counter.textContent = counts[counter.dataset.storefrontVisit].toLocaleString('vi-VN');
        }
    }

    async function recordVisit(event) {
        const requestedAt = Date.now();
        if (!event.isTrusted || document.hidden || requestedAt < nextReport) return;

        nextReport = requestedAt + 45_000;
        try {
            if (requestedAt - Number(localStorage.getItem(reportKey)) < 45_000) return;

            const visitor = navigator.locks
                ? await navigator.locks.request(visitorKey, visitorId)
                : visitorId();

            const response = await fetch(script.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': script.dataset.csrf,
                },
                body: JSON.stringify({visitor}),
            });
            if (response.status === 200) localStorage.setItem(reportKey, String(requestedAt));
            await renderCounts(response, requestedAt);
        } catch {
            // Storage or network errors must not interfere with the storefront.
        }
    }

    async function refreshCounts() {
        if (document.hidden) return;
        const requestedAt = Date.now();
        try {
            await renderCounts(await fetch(script.dataset.endpoint, {cache: 'no-store'}), requestedAt);
        } catch {
            // Keep displaying the last available figures.
        }
    }

    if (counters.length) {
        setInterval(refreshCounts, 60_000);
        document.addEventListener('visibilitychange', refreshCounts);
    }
    if (!navigator.webdriver && globalThis.crypto?.randomUUID) {
        for (const event of interactionEvents) {
            document.addEventListener(event, recordVisit, {passive: true});
        }
    }
})();
