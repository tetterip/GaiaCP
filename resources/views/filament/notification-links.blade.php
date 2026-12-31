{{-- Closes the bell's notifications panel when one of its links (Open) is followed. With SPA navigation the page
     changes underneath while the panel stays open, so on a phone it looked as if nothing happened. A link opened in
     a new tab (Ctrl / Cmd / middle click) leaves the panel open. --}}
<script @nonce>
    (() => {
        if (window["gaiacp-notification-links"]) {
            return;
        }
        window["gaiacp-notification-links"] = true;

        document.addEventListener('click', (event) => {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }

            const link = event.target.closest?.('#database-notifications a[href]');
            if (! link || link.target === '_blank' || link.getAttribute('href').startsWith('#')) {
                return;
            }

            window.dispatchEvent(new CustomEvent('close-modal', { detail: { id: 'database-notifications' } }));
        }, true); // capture: SPA navigation cancels the click on the link itself, before it would bubble up here
    })();
</script>
