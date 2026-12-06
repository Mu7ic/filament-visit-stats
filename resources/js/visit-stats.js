// Confirms a page view once the visitor does something a person does: scrolls, moves the pointer,
// touches the screen or presses a key. Sends no cookies and stores nothing in the browser.
(() => {
    const script = document.currentScript;

    if (!script || navigator.webdriver) {
        return;
    }

    const { url, path, token, wait } = script.dataset;
    const signs = ['scroll', 'pointermove', 'pointerdown', 'touchstart', 'keydown'];
    let timer = null;
    let sent = false;

    const send = () => {
        if (sent) {
            return;
        }

        sent = true;
        clearTimeout(timer);
        signs.forEach((sign) => removeEventListener(sign, send));

        const body = new URLSearchParams({ path, token, referrer: document.referrer });

        if (!navigator.sendBeacon || !navigator.sendBeacon(url, body)) {
            fetch(url, { method: 'POST', body, keepalive: true }).catch(() => {});
        }
    };

    signs.forEach((sign) => addEventListener(sign, send, { passive: true }));

    // Optional: also count a visitor who keeps the page open and visible without touching it.
    if (wait) {
        const arm = () => {
            clearTimeout(timer);

            if (!sent && document.visibilityState === 'visible') {
                timer = setTimeout(send, Number(wait) * 1000);
            }
        };

        document.addEventListener('visibilitychange', arm);
        arm();
    }
})();
