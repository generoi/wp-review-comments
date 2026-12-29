// Loaded by the inline gate (Frontend::GATE) only for reviewers. The overlay's
// URL comes from the uncached /boot endpoint rather than the page, so a page
// cached before a plugin update still loads the new overlay.
(function (c) {
    var headers = { 'X-WPRC': '1' };
    if (c.nonce) headers['X-WP-Nonce'] = c.nonce;
    fetch(c.rest + '/boot?url=' + encodeURIComponent(location.pathname + location.search) + '&_=' + Date.now(), { credentials: 'same-origin', cache: 'no-store', headers: headers })
        .then(function (r) { return r.json(); })
        .then(function (boot) {
            if (!boot.script) return;
            window.wprcBoot = boot;
            c.screenshotLibrary = boot.screenshotLibrary;
            var s = document.createElement('script');
            s.src = boot.script;
            s.defer = true;
            document.body.appendChild(s);
        })
        .catch(function (e) { console.warn('[wprc]', e); });
})(window.wprcConfig);
