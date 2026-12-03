{{--
    The client area's own views (Home, payment notice, credit, help, banners, sign-in buttons) in the theme's look.
    Loaded on every client panel page (ClientPanelProvider), with or without a theme: each colour is the theme's
    --theme-* variable with Filament's own as the fallback, the way filament.dashboard.styles does it, so Gaia, Flat,
    no theme, light and dark all work. Home's cards are the admin dashboard's .gx-* (filament.dashboard.styles).
--}}
<style>
    html.fi {
        --gcp-card: var(--theme-card, var(--color-white));
        --gcp-line: var(--theme-line, var(--gray-200));
        --gcp-soft: var(--theme-soft, var(--gray-100));
        --gcp-ink: var(--theme-ink, var(--gray-950));
        --gcp-text: var(--theme-ink, var(--gray-700));
        --gcp-muted: var(--theme-muted, var(--gray-500));
        --gcp-accent: var(--theme-accent, var(--primary-600));
        --gcp-radius: var(--theme-radius, .75rem);
        --gcp-radius-control: var(--theme-radius-control, .5rem);
        --gcp-shadow: var(--theme-shadow, 0 1px 2px rgb(0 0 0 / .05));
        --gcp-bad: var(--danger-600);
    }

    html.fi.dark {
        --gcp-card: var(--theme-card, var(--gray-900));
        --gcp-line: var(--theme-line, rgb(255 255 255 / .1));
        --gcp-soft: var(--theme-soft, rgb(255 255 255 / .05));
        --gcp-ink: var(--theme-ink, var(--color-white));
        --gcp-text: var(--theme-ink, var(--gray-300));
        --gcp-muted: var(--theme-muted, var(--gray-400));
        --gcp-accent: var(--theme-accent, var(--primary-400));
        --gcp-bad: var(--danger-400);
    }

    /* The grey count of a menu line ("Hosting 3", App\Support\NavigationCount) at its right end, before the red / amber badge */
    .fi-sidebar-item-label:has(> .gcp-nav-count) {
        display: flex;
        flex: 1;
        align-items: center;
        gap: .5rem;
    }

    .gcp-nav-count {
        margin-inline-start: auto;
        min-width: 1.5rem;
        height: 1.5rem;
        padding: 0 .45rem;
        border-radius: 999px;
        position: relative;
        z-index: 1;
        background: linear-gradient(var(--gcp-soft), var(--gcp-soft)), var(--gcp-card);
        box-shadow: inset 0 0 0 1px var(--gcp-line);
        font-size: .75rem;
        font-weight: 500;
        line-height: 1.5rem;
        text-align: center;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        color: var(--gcp-muted);
    }

    /* With a red / amber badge too, the grey pill sits over its start, and a danger / warning badge gets a warning triangle */
    .fi-sidebar-item-btn:has(.gcp-nav-count) .fi-sidebar-item-badge-ctn {
        margin-inline-start: -1.35rem;
    }

    .fi-sidebar-item-btn:has(.gcp-nav-count) .fi-sidebar-item-badge-ctn .fi-badge {
        padding-inline-start: .8rem;
    }

    .fi-sidebar-item-badge-ctn .fi-badge:is(.fi-color-danger, .fi-color-warning) {
        border-radius: 999px;
        outline: 1px solid color-mix(in srgb, currentColor 55%, transparent);
        outline-offset: -1px;
    }

    .fi-sidebar-item-badge-ctn .fi-badge:is(.fi-color-danger, .fi-color-warning) .fi-badge-label-ctn {
        display: inline-flex;
        align-items: center;
        white-space: nowrap;
    }

    .fi-sidebar-item-badge-ctn .fi-badge:is(.fi-color-danger, .fi-color-warning) .fi-badge-label-ctn::before {
        content: '';
        display: inline-block;
        width: .8rem;
        height: .8rem;
        flex-shrink: 0;
        margin-inline-end: .25rem;
        background: currentColor;
        -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 3 2 20h20L12 3z'/%3E%3Cpath d='M12 10v4M12 17h.01'/%3E%3C/svg%3E") center / contain no-repeat;
        mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 3 2 20h20L12 3z'/%3E%3Cpath d='M12 10v4M12 17h.01'/%3E%3C/svg%3E") center / contain no-repeat;
    }

    /* A card with the theme's hairline, radius and shadow */
    .gcp-card {
        border-radius: var(--gcp-radius);
        background: var(--gcp-card);
        box-shadow: var(--gcp-shadow), 0 0 0 1px var(--gcp-line);
        padding: 1.4rem 1.5rem;
        color: var(--gcp-text);
    }

    /* Home: the To pay card beside My services, then the shortcuts (a phone) and the renewals (their styles further down) */
    .gcp-home-grid {
        display: grid;
        gap: 1.25rem;
    }

    @media (min-width: 1024px) {
        .gcp-home-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: stretch;
        }
    }

    .gcp-home-grid .gx-hero {
        min-height: 0;
        height: 100%;
    }

    .gcp-home-owed {
        color: var(--gcp-bad);
    }

    .gcp-home-list {
        width: 100%;
        border-collapse: collapse;
        font-size: .875rem;
    }

    .gcp-home-list td {
        padding: .65rem 0;
        border-bottom: 1px solid var(--gcp-line);
        color: var(--gcp-text);
    }

    .gcp-home-list tr:last-child td {
        border-bottom: 0;
    }

    .gcp-home-list a {
        color: var(--gcp-accent);
        font-weight: 500;
    }

    .gcp-home-list a:hover {
        text-decoration: underline;
    }

    .gcp-end {
        text-align: end;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .gcp-home-list .gcp-overdue {
        color: var(--gcp-bad);
    }

    .gcp-home-note {
        font-size: .875rem;
        color: var(--gcp-muted);
    }

    .gcp-home-arrow {
        flex: none;
        width: 1rem;
        height: 1rem;
        color: var(--gcp-muted);
    }

    /* Shortcuts: one row to swipe on a phone; a wide screen has the menu beside the page */
    .gcp-home-tiles {
        display: none;
        gap: .75rem;
    }

    .gcp-home-tile {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: .5rem;
        padding: .9rem .5rem;
        border-radius: var(--gcp-radius-control);
        background: var(--gcp-card);
        box-shadow: 0 0 0 1px var(--gcp-line);
        font-size: .875rem;
        font-weight: 500;
        text-align: center;
        color: var(--gcp-ink);
        transition: box-shadow .15s ease;
    }

    .gcp-home-tile:hover,
    .gcp-home-tile:focus-visible {
        box-shadow: 0 0 0 1px var(--gcp-accent);
    }

    .gcp-home-tile-icon {
        display: grid;
        place-items: center;
        flex: none;
        width: 2rem;
        height: 2rem;
        border-radius: .6rem;
        background: var(--gcp-soft);
        color: var(--gcp-accent);
    }

    .gcp-home-tile-icon svg {
        width: 1.1rem;
        height: 1.1rem;
    }

    @media (max-width: 1023px) {
        .gcp-home-tiles {
            display: flex;
            overflow-x: auto;
            margin-inline: -1rem;
            padding: 2px 1rem;
            scrollbar-width: none;
        }

        .gcp-home-tiles::-webkit-scrollbar {
            display: none;
        }

        .gcp-home-tile {
            flex: none;
            flex-direction: row;
            padding: .6rem .85rem;
            white-space: nowrap;
        }
    }

    /* The lists: each row a link with its amount at the end */
    .gcp-home-card {
        gap: .6rem;
    }

    .gcp-home-rows {
        display: flex;
        flex-direction: column;
    }

    .gcp-home-row {
        display: flex;
        align-items: center;
        gap: .85rem;
        padding: .65rem .25rem;
        border-top: 1px solid var(--gcp-line);
    }

    .gcp-home-row:first-child {
        border-top: 0;
    }

    .gcp-home-row-text {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        line-height: 1.35;
        font-size: .8rem;
        color: var(--gcp-muted);
    }

    .gcp-home-row-text strong {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: .9rem;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-home-row:hover strong {
        color: var(--gcp-accent);
    }

    .gcp-home-row-amount {
        font-size: .9rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        color: var(--gcp-ink);
    }

    .gcp-home-row-pay {
        padding: .25rem .7rem;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 600;
        background: var(--gaia-button, var(--primary-600));
        color: var(--gaia-button-ink, #fff);
    }

    .gcp-home-row .gcp-overdue {
        color: var(--gcp-bad);
    }

    /* To pay: the amount over the notices, each with its Pay; one low line when everything is paid */
    .gcp-home-pay {
        gap: .9rem;
    }

    .gcp-home-pay-amount {
        display: flex;
        flex-direction: column;
        gap: .3rem;
    }

    .gcp-home-dot-bad {
        background: var(--gcp-bad);
    }

    .gcp-home-pay .gcp-overdue {
        color: var(--gcp-bad);
    }

    .gcp-home-foot {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .5rem 1rem;
        margin-top: auto;
        padding-top: .75rem;
        border-top: 1px solid var(--gcp-line);
        font-size: .85rem;
    }

    .gcp-home-credit {
        color: var(--gcp-muted);
    }

    .gcp-home-credit strong {
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        color: var(--gcp-ink);
    }

    .gcp-home-credit:hover strong {
        color: var(--gcp-accent);
    }

    .gcp-home-paid {
        align-self: start;
    }

    .gcp-home-paid-line {
        display: flex;
        align-items: center;
        gap: .85rem;
    }

    .gcp-home-paid-text {
        display: flex;
        flex-direction: column;
        min-width: 0;
        line-height: 1.4;
    }

    .gcp-home-paid-text strong {
        font-size: 1.05rem;
        font-weight: 600;
    }

    /* My services: a row each with the way into its panel, then the count per kind */
    .gcp-home-services .gx-head {
        flex-wrap: nowrap;
    }

    .gcp-home-order {
        margin-inline-start: auto;
    }

    .gcp-home-row-text .gcp-live {
        display: inline-block;
        margin-inline-end: .35rem;
        vertical-align: middle;
    }

    a.gcp-home-row-text:hover strong {
        color: var(--gcp-accent);
    }

    .gcp-home-row-open {
        flex: none;
        padding: .3rem .7rem;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 600;
        white-space: nowrap;
        background: var(--gcp-soft);
        color: var(--gcp-accent);
        transition: box-shadow .15s ease;
    }

    .gcp-home-row-open:hover,
    .gcp-home-row-open:focus-visible {
        box-shadow: 0 0 0 1px var(--gcp-accent);
    }

    .gcp-home-row-manage {
        background: none;
        color: var(--gcp-muted);
        box-shadow: 0 0 0 1px var(--gcp-line);
    }

    .gcp-home-kinds {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .4rem .9rem;
        margin-top: auto;
        padding-top: .75rem;
        border-top: 1px solid var(--gcp-line);
        font-size: .85rem;
    }

    .gcp-home-kinds .gx-muted {
        margin-inline-end: auto;
    }

    @media (max-width: 639px) {
        .gcp-home-kinds .gx-muted {
            flex-basis: 100%;
        }
    }

    .gcp-home-kind {
        color: var(--gcp-muted);
    }

    .gcp-home-kind strong {
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-home-kind:hover,
    .gcp-home-kind:hover strong {
        color: var(--gcp-accent);
    }

    /* "Does not renew automatically" on a domain whose auto renew is off */
    .gcp-home-flag {
        display: inline-block;
        margin-inline-start: .35rem;
        padding: 0 .45rem;
        border-radius: 999px;
        font-size: .72rem;
        font-weight: 600;
        background: var(--warning-50);
        color: var(--warning-700);
    }

    .dark .gcp-home-flag {
        background: color-mix(in oklab, var(--warning-500) 18%, transparent);
        color: var(--warning-300);
    }

    .gcp-home-flag-info {
        background: var(--primary-50);
        color: var(--primary-700);
    }

    .dark .gcp-home-flag-info {
        background: color-mix(in oklab, var(--primary-500) 18%, transparent);
        color: var(--primary-300);
    }

    .gcp-home-flag-muted,
    .dark .gcp-home-flag-muted {
        background: color-mix(in oklab, currentColor 8%, transparent);
        color: var(--gcp-muted, inherit);
    }

    .gcp-home-row > .gcp-home-flag {
        flex: none;
        margin-inline-start: 0;
        white-space: nowrap;
    }

    /* The list of what waits for the client: one row per thing to do, with the page that settles it */
    .gcp-home-wait-icon {
        flex: none;
        width: 1.25rem;
        height: 1.25rem;
        color: var(--gcp-muted, currentColor);
    }

    .gcp-home-wait .gcp-home-row-text strong {
        white-space: normal;
    }

    .gcp-home-wait-bad .gcp-home-wait-icon {
        color: var(--danger-600);
    }

    .gcp-home-wait-warn .gcp-home-wait-icon {
        color: var(--warning-600);
    }

    .gcp-home-wait-info .gcp-home-wait-icon {
        color: var(--primary-600);
    }

    .dark .gcp-home-wait-bad .gcp-home-wait-icon {
        color: var(--danger-400);
    }

    .dark .gcp-home-wait-warn .gcp-home-wait-icon {
        color: var(--warning-400);
    }

    .dark .gcp-home-wait-info .gcp-home-wait-icon {
        color: var(--primary-400);
    }

    /* A grid row with one card only (no renewals, or no Support card) */
    @media (min-width: 1024px) {
        .gcp-home-grid.gcp-home-grid-one {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .gcp-home-grid > .gcp-home-card {
        height: 100%;
    }

    /* The domain and article searches on Home: a plain form that opens the search page on what was typed */
    .gcp-home-search {
        align-items: center;
    }

    .gcp-home-search-bar {
        max-width: 40rem;
    }

    .gcp-home-support .gcp-home-search {
        margin-top: auto;
    }

    /* The first card of a client with no service yet */
    .gcp-home-start {
        gap: .9rem;
    }

    .gcp-home-start .gcp-home-search {
        max-width: 40rem;
    }

    .gcp-home-starters {
        display: grid;
        gap: .75rem;
        grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr));
    }

    .gcp-home-starter {
        display: flex;
        flex-direction: column;
        gap: .3rem;
        padding: .9rem 1rem;
        border: 1px solid var(--gcp-line);
        border-radius: .75rem;
        transition: border-color .15s;
    }

    .gcp-home-starter:hover,
    .gcp-home-starter:focus-visible {
        border-color: var(--gcp-accent);
    }

    .gcp-home-starter-badge {
        align-self: flex-start;
        padding: 0 .45rem;
        border-radius: 999px;
        font-size: .72rem;
        font-weight: 600;
        background: var(--primary-50);
        color: var(--primary-700);
    }

    .dark .gcp-home-starter-badge {
        background: color-mix(in oklab, var(--primary-500) 18%, transparent);
        color: var(--primary-300);
    }

    .gcp-home-starter-price {
        margin-top: auto;
        padding-top: .35rem;
        font-weight: 600;
    }

    .gcp-home-start-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
    }

    .gcp-home-contact {
        display: flex;
        align-items: center;
        gap: .5rem;
    }

    .gcp-home-contact svg {
        flex: none;
        width: 1.1rem;
        height: 1.1rem;
    }

    /* Credit: the balance over the history */
    .gcp-credit-balance {
        max-width: 24rem;
    }

    .gcp-credit-balance .gx-big {
        font-size: 2rem;
    }

    /* Help: the guide */
    .gcp-help {
        max-width: 48rem;
        font-size: .9375rem;
        line-height: 1.65;
        color: var(--gcp-text);
    }

    .gcp-help h2 {
        margin: 1.75rem 0 .5rem;
        font-size: 1.125rem;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-help h2:first-child {
        margin-top: 0;
    }

    .gcp-help p {
        margin: .5rem 0;
    }

    .gcp-help ul {
        margin: .5rem 0;
        padding-inline-start: 1.25rem;
        list-style: disc;
    }

    .gcp-help li {
        margin: .25rem 0;
    }

    .gcp-help strong {
        color: var(--gcp-ink);
        font-weight: 600;
    }

    /* A page of your own (CustomPageView): in a centred column (its maxContentWidth), its pictures within it */
    .gcp-custom-page-image {
        display: block;
        width: 100%;
        max-height: 24rem;
        object-fit: cover;
        border-radius: .75rem;
        margin-bottom: 1.25rem;
    }

    .gcp-custom-page img {
        max-width: 100%;
        height: auto;
        border-radius: .5rem;
    }

    /* Server uptime on a hosting account's page: the dashboard's squares light up one after the other */
    .gcp-server-uptime {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr));
        gap: 1rem 1.5rem;
        align-items: start;
    }

    .gcp-server-uptime .gx-meter [role="img"] > span[data-on] {
        animation: gcp-uptime-light .18s ease-out backwards;
        animation-delay: calc(var(--gx-i, 0) * 45ms + 150ms);
    }

    /* The uptime's shapes pop in instead of filling a grey square */
    .gcp-server-uptime .gx-meter [role="img"] > span[data-on][data-shape] {
        animation-name: gx-pop;
    }

    @keyframes gx-pop {
        from { opacity: 0; transform: scale(.4); }
    }

    @keyframes gcp-uptime-light {
        from { background: rgb(127 127 127 / .2); }
    }

    @media (prefers-reduced-motion: reduce) {
        .gcp-server-uptime .gx-meter [role="img"] > span[data-on] {
            animation: none;
        }
    }

    /* The server's state before a hosting account's domain (ServiceResource::domainWithState()), pulsing while up or down */
    .gcp-live-wrap {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
    }

    .gcp-live {
        position: relative;
        flex: none;
        width: .55rem;
        height: .55rem;
        border-radius: 999px;
        background: var(--gray-400);
        cursor: help;
    }

    .gcp-live-up { background: var(--success-500); }
    .gcp-live-down { background: var(--danger-500); }
    .gcp-live-maintenance { background: var(--warning-500); }

    .gcp-live-up::after,
    .gcp-live-down::after {
        content: "";
        position: absolute;
        inset: 0;
        border-radius: inherit;
        background: inherit;
        animation: gcp-live-pulse 2s ease-out infinite;
    }

    @keyframes gcp-live-pulse {
        from { transform: scale(1); opacity: .6; }
        to { transform: scale(2.6); opacity: 0; }
    }

    @media (prefers-reduced-motion: reduce) {
        .gcp-live::after { animation: none; }
    }

    /* Top bar: the cart and the bell sit at its right end, after the search */
    .fi-topbar-end > .fi-global-search-ctn {
        margin-inline-end: auto;
    }

    /* The cart's items (Cart, PublicOrder): one row each, its price and Remove on the right */
    .gcp-cart-lines {
        display: flex;
        flex-direction: column;
    }

    .gcp-cart-line {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        padding: .75rem 0;
        border-bottom: 1px solid var(--gray-200);
    }

    .dark .gcp-cart-line {
        border-color: var(--gray-700);
    }

    .gcp-cart-line:first-child {
        padding-top: 0;
    }

    .gcp-cart-line-title {
        font-weight: 600;
    }

    .gcp-cart-line-detail,
    .gcp-cart-empty {
        font-size: .875rem;
        color: var(--gray-500);
    }

    .gcp-cart-line-error {
        font-size: .875rem;
        color: var(--danger-600);
    }

    .gcp-cart-line-end {
        display: flex;
        align-items: center;
        gap: .5rem;
        white-space: nowrap;
    }

    .gcp-cart-line-amount {
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .gcp-cart-line-text {
        min-width: 0;
        flex: 1;
    }

    /* A cart item's billing cycle or domain term, changed in place */
    .gcp-cart-line-choice {
        display: flex;
        flex-direction: column;
        gap: .25rem;
        max-width: 18rem;
        margin-top: .5rem;
        font-size: .8rem;
        color: var(--gray-500);
    }

    /* The cart in the top bar (CartDrawer): its items, then the total and Checkout pinned under them */
    .gcp-cart-drawer-total {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        margin-bottom: .75rem;
        font-weight: 600;
    }

    .gcp-cart-drawer-checkout {
        width: 100%;
    }

    /* Downloads: each file's title, description and size, its button at the end (under them on phones) */
    .gcp-downloads {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .gcp-download {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
    }

    .gcp-download-text {
        display: flex;
        flex-direction: column;
        gap: .15rem;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .gcp-download-title {
        font-weight: 600;
    }

    @media (max-width: 40rem) {
        .gcp-download {
            flex-direction: column;
            align-items: flex-start;
        }
    }

    /* WHOIS lookup (WhoisLookup): label and value side by side, stacked on phones; nameservers and statuses one a line */
    .gcp-whois {
        display: grid;
        grid-template-columns: minmax(8rem, max-content) 1fr;
        gap: .5rem 1.5rem;
        font-size: .875rem;
    }

    .gcp-whois dt {
        opacity: .7;
    }

    .gcp-whois dd span {
        display: block;
        overflow-wrap: anywhere;
    }

    .gcp-whois-text {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        font-size: .8rem;
        max-height: 30rem;
        overflow-y: auto;
    }

    @media (max-width: 40rem) {
        .gcp-whois {
            grid-template-columns: 1fr;
            gap: .1rem;
        }

        .gcp-whois dd {
            margin-bottom: .5rem;
        }
    }

    /* Domain search (SearchDomains): the box and its button on one row, results as cart lines that wrap on phones */
    .gcp-domain-search {
        display: flex;
        gap: .5rem;
    }

    .gcp-domain-search-input {
        flex: 1;
    }

    .gcp-domain-search ~ .fi-section .gcp-cart-line {
        flex-wrap: wrap;
        align-items: center;
    }

    .gcp-domain-search ~ .fi-section .gcp-cart-line-end {
        flex-wrap: wrap;
    }

    .gcp-domain-status {
        margin-top: .25rem;
        width: fit-content;
    }

    .gcp-domain-note,
    .gcp-domain-suggest {
        margin-top: .75rem;
    }

    /* Spotlight TLDs (Settings → Domains): their results as cards above the other endings, two a row on phones */
    .gcp-domain-cards {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr));
        gap: .75rem;
        margin-bottom: 1rem;
    }

    .gcp-domain-card {
        display: flex;
        flex-direction: column;
        gap: .5rem;
        min-width: 0;
        padding: 1rem;
        border-radius: var(--gcp-radius-control);
        background: var(--gcp-soft);
        box-shadow: inset 0 0 0 1px var(--gcp-line);
        color: var(--gcp-text);
    }

    .gcp-domain-card.is-free {
        background: var(--gcp-card);
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--gcp-accent) 45%, var(--gcp-line));
    }

    .gcp-domain-card-name {
        display: flex;
        align-items: baseline;
        min-width: 0;
        line-height: 1.2;
    }

    .gcp-domain-card-label {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-weight: 500;
        color: var(--gcp-muted);
    }

    .gcp-domain-card-tld {
        flex-shrink: 0;
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--gcp-ink);
    }

    .gcp-domain-card.is-free .gcp-domain-card-tld {
        color: var(--gcp-accent);
    }

    .gcp-domain-card .gcp-domain-status {
        margin-top: 0;
    }

    .gcp-domain-card-end {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: .4rem;
        margin-top: auto;
    }

    .gcp-domain-card-end .gcp-cart-line-amount {
        font-weight: 600;
        color: var(--gcp-ink);
    }

    @media (max-width: 40rem) {
        .gcp-domain-cards {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .5rem;
        }

        .gcp-domain-card {
            padding: .75rem;
        }

        .gcp-domain-card-tld {
            font-size: 1.25rem;
        }

        .gcp-domain-card-end .gcp-cart-line-amount {
            font-size: .875rem;
        }
    }

    /* The spotlight TLDs' prices under a domain search box (search page, public home page) */
    .gcp-spotlight-prices {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        margin: .75rem 0 0;
        padding: 0;
        list-style: none;
    }

    .gcp-spotlight-price {
        display: inline-flex;
        align-items: baseline;
        gap: .4rem;
        padding: .3rem .75rem;
        border-radius: 999px;
        background: var(--gcp-soft);
        box-shadow: inset 0 0 0 1px var(--gcp-line);
        font-size: .875rem;
        color: var(--gcp-muted);
    }

    .gcp-spotlight-price strong {
        color: var(--gcp-accent);
        font-weight: 700;
    }

    /* Knowledge base (KnowledgeBase, KnowledgeBaseArticle, the tips on Open a ticket) */
    .gcp-kb-groups {
        display: grid;
        gap: 1rem;
    }

    @media (min-width: 768px) {
        .gcp-kb-groups {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: start;
        }
    }

    .gcp-kb-link {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: .15rem 1rem;
        padding: .55rem 0;
        color: var(--gcp-ink);
        font-weight: 500;
    }

    .gcp-kb-link + .gcp-kb-link {
        border-top: 1px solid var(--gcp-line);
    }

    .gcp-kb-link:hover {
        color: var(--gcp-accent);
    }

    .gcp-kb-meta {
        font-size: .875rem;
        font-weight: 400;
        color: var(--gcp-muted);
    }

    .gcp-kb-tips {
        padding: .75rem 1rem;
        border-radius: var(--gcp-radius-control);
        background: var(--gcp-soft);
    }

    .gcp-kb-inline {
        color: var(--gcp-accent);
        font-weight: 500;
    }

    .gcp-kb-vote {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .5rem .75rem;
    }

    .gcp-kb-vote .gcp-kb-meta {
        margin-inline-start: auto;
    }

    .gcp-kb-article h1, .gcp-kb-article h3 {
        margin: 1.25rem 0 .5rem;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-kb-article ol {
        margin: .5rem 0;
        padding-inline-start: 1.25rem;
        list-style: decimal;
    }

    .gcp-kb-article a {
        color: var(--gcp-accent);
        text-decoration: underline;
    }

    .gcp-kb-article pre, .gcp-kb-article code {
        font-family: ui-monospace, monospace;
        font-size: .875rem;
    }

    .gcp-kb-article pre {
        margin: .75rem 0;
        padding: .75rem 1rem;
        overflow-x: auto;
        border-radius: var(--gcp-radius-control);
        background: var(--gcp-soft);
    }

    /* Banners: a soft tint like the two-factor reminder */
    .gcp-maintenance {
        padding: .5rem 1rem;
        text-align: center;
        font-size: .875rem;
        color: var(--gcp-ink);
        background: color-mix(in oklab, var(--warning-500) 14%, var(--gcp-card));
        border-bottom: 1px solid color-mix(in oklab, var(--warning-500) 30%, transparent);
    }
    .gcp-viewing-as a {
        margin-inline-start: .5rem;
        font-weight: 600;
        text-decoration: underline;
    }

    .gcp-incident {
        display: flex;
        gap: .75rem;
        margin: 1.5rem 0 0;
        padding: .875rem 1rem;
        border-radius: var(--gcp-radius-control);
        border: 1px solid color-mix(in oklab, var(--warning-500) 35%, transparent);
        background: color-mix(in oklab, var(--warning-500) 10%, var(--gcp-card));
        font-size: .875rem;
        color: var(--gcp-text);
    }

    .gcp-incident.is-down {
        border-color: color-mix(in oklab, var(--danger-500) 35%, transparent);
        background: color-mix(in oklab, var(--danger-500) 10%, var(--gcp-card));
    }

    .gcp-incident strong {
        display: block;
        color: var(--gcp-ink);
        font-weight: 600;
    }

    .gcp-incident p {
        margin: .25rem 0 0;
        white-space: pre-line;
    }

    .gcp-incident ul {
        margin: .375rem 0 0;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
        gap: .25rem .75rem;
    }

    .gcp-incident li {
        font-weight: 500;
        color: var(--gcp-ink);
        overflow-wrap: break-word;
    }

    /* Messages to clients shown on Home (ClientMessage) */
    .gcp-incident.is-news {
        margin: 0 0 1rem;
        border-color: color-mix(in oklab, var(--primary-500) 35%, transparent);
        background: color-mix(in oklab, var(--primary-500) 8%, var(--gcp-card));
    }

    .gcp-incident.is-news .gcp-incident-icon {
        color: var(--primary-600);
    }

    .gcp-incident .gcp-news-body > * {
        margin: .25rem 0 0;
    }

    .gcp-incident .gcp-news-body ul {
        display: block;
        padding-left: 1.25rem;
        list-style: disc;
    }

    .gcp-incident-icon {
        flex: none;
        width: 1.5rem;
        height: 1.5rem;
        color: var(--warning-600);
    }

    .gcp-incident.is-down .gcp-incident-icon {
        color: var(--danger-600);
    }

    /* The status page (ServerStatus): every server works, or the ones that don't */
    .gcp-incident.is-ok, .gcp-incident.is-status {
        margin: 0;
    }

    .gcp-incident.is-ok {
        align-items: center;
        border-color: color-mix(in oklab, var(--success-500) 35%, transparent);
        background: color-mix(in oklab, var(--success-500) 10%, var(--gcp-card));
    }

    .gcp-incident.is-ok .gcp-incident-icon {
        color: var(--success-600);
    }

    .gcp-status-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .5rem .75rem;
        margin-bottom: 1rem;
    }

    .gcp-status-head strong {
        color: var(--gcp-ink);
        font-weight: 600;
        overflow-wrap: break-word;
    }

    /* Announcements */
    .gcp-news-list {
        display: grid;
        gap: 1rem;
    }

    .gcp-news-title {
        display: block;
        color: var(--gcp-ink);
        font-weight: 600;
        font-size: 1.0625rem;
    }

    .gcp-news-title:hover {
        color: var(--primary-600);
    }

    .gcp-news-excerpt {
        margin: .5rem 0 0;
        color: var(--gcp-text);
        font-size: .875rem;
    }

    .gcp-news-foot {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
    }

    .gcp-news-feed {
        display: inline-flex;
        align-items: center;
        gap: .375rem;
        font-size: .875rem;
    }

    .gcp-news-feed-icon {
        width: 1rem;
        height: 1rem;
    }

    /* Under the login and sign up forms: the other ways in (QuickSignIn) and the sign-in plugins' buttons */
    .gcp-signin {
        display: grid;
        gap: 1rem;
    }

    .gcp-signin-or {
        display: flex;
        align-items: center;
        gap: .75rem;
        font-size: .875rem;
        color: var(--gcp-muted);
    }

    .gcp-signin-or::before,
    .gcp-signin-or::after {
        content: "";
        flex: 1;
        height: 1px;
        background: var(--gcp-line);
    }

    .gcp-signin-button {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: .75rem;
        width: 100%;
        padding: .5rem .75rem;
        border-radius: var(--gcp-radius-control);
        border: 1px solid var(--gcp-line);
        background: var(--gcp-card);
        color: var(--gcp-ink);
        font-size: .875rem;
        font-weight: 600;
        transition: background-color .15s;
    }

    .gcp-signin-button:hover {
        background: var(--gcp-soft);
    }

    .gcp-signin-button {
        position: relative;
        cursor: pointer;
    }

    /* "Last used" on the way this browser last logged in (App\SignIn\SignIn::lastUsed()) */
    .gcp-signin-last {
        position: absolute;
        top: -.625rem;
        inset-inline-end: .5rem;
        padding: 0 .5rem;
        border: 1px solid var(--gcp-line);
        border-radius: 999px;
        background: var(--gcp-card);
        color: var(--gcp-muted);
        font-size: .75rem;
        font-weight: 500;
        line-height: 1.25rem;
    }

    .gcp-signin-pending {
        display: grid;
        gap: 1rem;
        text-align: center;
    }

    .gcp-signin-button svg {
        width: 1.25rem;
        height: 1.25rem;
        flex-shrink: 0;
    }

    .gcp-cart-link {
        text-align: center;
    }

    /* /cart and Order: the products as cards, the summary beside them */
    .gcp-product-cards.fi-fo-radio {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr));
        gap: .75rem;
        margin-top: 0;
    }

    .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label {
        align-self: stretch;
        padding: 1rem 1.1rem;
        border-radius: calc(var(--gcp-radius-control) + 4px);
        background: var(--gcp-card);
        box-shadow: 0 0 0 1px var(--gcp-line);
        cursor: pointer;
        transition: box-shadow .15s ease, background-color .15s ease;
    }

    .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label:hover {
        background: var(--gcp-soft);
    }

    .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label:has(.fi-radio-input:checked) {
        box-shadow: 0 0 0 2px var(--gcp-accent);
    }

    .gcp-product-cards .fi-fo-radio-label-text > p:first-child {
        font-size: .95rem;
        font-weight: 600;
    }

    /* A card's name with its icon (OrderForm::cardLabel(), the public home page) */
    .gcp-card-name {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .25rem .5rem;
    }

    .gcp-product-icon {
        color: var(--gcp-accent);
    }

    /* A product's own image (Product::imageUrl()): above the name on the order cards, in place of the icon */
    .gcp-card-image {
        flex-basis: 100%;
        width: 100%;
        max-height: 8rem;
        object-fit: contain;
        border-radius: .5rem;
        margin-bottom: .25rem;
    }

    .gcp-group-cards .fi-fo-radio-label-text > p:first-child {
        font-size: 1rem;
    }

    /* The group's compare table (filament.client.compare-products) */
    .gcp-compare summary {
        cursor: pointer;
        font-weight: 600;
        font-size: .9rem;
        color: var(--gcp-ink);
    }

    .gcp-compare-wrap {
        overflow-x: auto;
        margin-top: .75rem;
    }

    .gcp-compare-table {
        width: 100%;
        border-collapse: collapse;
        font-size: .875rem;
    }

    .gcp-compare-table th,
    .gcp-compare-table td {
        padding: .55rem .75rem;
        border-bottom: 1px solid var(--gcp-line);
        text-align: center;
        white-space: nowrap;
    }

    .gcp-compare-table tbody th {
        text-align: start;
        font-weight: 500;
        color: var(--gcp-muted);
    }

    .gcp-compare-table thead th {
        vertical-align: bottom;
    }

    /* The feature names wrap in a narrow first column, which scrolls away with the packages (not sticky), so a phone
       has room for the packages; long names (Greek, German) take two or three lines instead of widening it */
    .gcp-compare-table tbody th,
    .gcp-compare-table tr > :first-child {
        white-space: normal;
        overflow-wrap: break-word;
        min-width: 6rem;
        max-width: 9rem;
    }

    @media (max-width: 640px) {
        .gcp-compare-table {
            font-size: .8125rem;
        }

        .gcp-compare-table th,
        .gcp-compare-table td {
            padding: .5rem .5rem;
        }

        .gcp-compare-table tbody th,
        .gcp-compare-table tr > :first-child {
            min-width: 5rem;
            max-width: 7.5rem;
            padding-inline-start: 0;
            font-size: .75rem;
            line-height: 1.25;
        }
    }

    .gcp-compare-name {
        display: block;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-compare-price {
        display: block;
        font-weight: 400;
        font-size: .8rem;
        color: var(--gcp-muted);
    }

    .gcp-compare-table .gcp-compare-chosen {
        background: var(--gcp-soft);
    }

    .gcp-compare-yes {
        width: 1.1rem;
        height: 1.1rem;
        margin: 0 auto;
        color: var(--gcp-accent);
    }

    .gcp-compare-no {
        color: var(--gcp-muted);
    }

    .gcp-compare-amount {
        display: block;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-compare-table .gcp-compare-first-cycle > * {
        border-top: 2px solid var(--gcp-line);
    }

    .gcp-compare-table tfoot td,
    .gcp-compare-table tfoot th {
        border-bottom: 0;
        padding-top: .75rem;
    }

    /* A product marked Popular: the badge on its card, the public home page and the compare table */
    .gcp-popular {
        display: inline-block;
        padding: .1rem .5rem;
        border-radius: 999px;
        background: color-mix(in srgb, var(--gcp-accent) 15%, transparent);
        color: var(--gcp-accent);
        font-size: .7rem;
        font-weight: 600;
        line-height: 1.4;
        white-space: nowrap;
    }

    .gcp-compare-table thead .gcp-popular {
        margin-bottom: .3rem;
    }

    /* A product's tags (Settings → Product tags): the Popular badge in the tag's own colour */
    .gcp-tag {
        background: color-mix(in srgb, var(--gcp-tag) 14%, transparent);
        color: var(--gcp-tag);
    }

    .dark .gcp-tag {
        background: color-mix(in srgb, var(--gcp-tag) 25%, transparent);
        color: color-mix(in srgb, var(--gcp-tag) 55%, white);
    }

    /* A product out of stock (Product::inStock()): a grey badge, and its card on the Order page can't be chosen */
    .gcp-sold-out {
        background: color-mix(in srgb, currentColor 10%, transparent);
        color: rgb(107 114 128);
    }

    .dark .gcp-sold-out {
        color: rgb(156 163 175);
    }

    .gcp-product-cards label:has(input:disabled) {
        opacity: .6;
        cursor: not-allowed;
    }

    /* A product on sale (Product::onSale()): the Sale badge, and the normal price struck through beside the sale one */
    .gcp-sale {
        --gcp-tag: #dc2626;
        background: color-mix(in srgb, var(--gcp-tag) 14%, transparent);
        color: var(--gcp-tag);
    }

    .dark .gcp-sale {
        background: color-mix(in srgb, var(--gcp-tag) 25%, transparent);
        color: color-mix(in srgb, var(--gcp-tag) 55%, white);
    }

    /*
     * A product's own colour (Product::orderColor(), data-gcp-color on its card, compare column and public home card):
     * the accent there follows it (name, icon, price, check marks, Popular badge, buttons), lighter in dark mode, and
     * the card gets a top border in it. Tags and Sale keep their own colours.
     */
@foreach (\App\Models\ProductTag::COLORS as $key => $hex)
    [data-gcp-color="{{ $key }}"],
    .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label:has([data-gcp-color="{{ $key }}"]) {
        --gcp-product: {{ $hex }};
    }
@endforeach

    [data-gcp-color],
    .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label:has([data-gcp-color]) {
        --gcp-accent: var(--gcp-product);
    }

    .dark [data-gcp-color],
    .dark .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label:has([data-gcp-color]) {
        --gcp-accent: color-mix(in srgb, var(--gcp-product) 60%, white);
    }

    .gcp-card-name[data-gcp-color] > span:not(.gcp-popular),
    [data-gcp-color] .gcp-public-product-name,
    [data-gcp-color] .gcp-compare-name {
        color: var(--gcp-accent);
    }

    .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label:has([data-gcp-color]) {
        box-shadow: inset 0 3px 0 var(--gcp-accent), 0 0 0 1px var(--gcp-line);
    }

    .gcp-product-cards.fi-fo-radio > .fi-fo-radio-label:has([data-gcp-color]):has(.fi-radio-input:checked) {
        box-shadow: inset 0 3px 0 var(--gcp-accent), 0 0 0 2px var(--gcp-accent);
    }

    .gcp-public-product[data-gcp-color] {
        box-shadow: var(--gcp-shadow), inset 0 3px 0 var(--gcp-accent), 0 0 0 1px var(--gcp-line);
    }

    [data-gcp-color] .fi-btn.fi-color:not([disabled]) {
        --bg: var(--gcp-product);
        --hover-bg: color-mix(in srgb, var(--gcp-product) 85%, black);
        --dark-bg: var(--gcp-product);
        --dark-hover-bg: color-mix(in srgb, var(--gcp-product) 85%, white);
        --text: #fff;
        --hover-text: #fff;
        --dark-text: #fff;
        --dark-hover-text: #fff;
        /* themes that paint buttons themselves (Gaia) */
        --gaia-button: var(--gcp-product);
        --gaia-button-ink: #fff;
    }

    .gcp-was {
        opacity: .65;
        font-weight: 400;
    }

    .gcp-compare-badges {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem;
    }

    .gcp-compare-badges .gcp-popular {
        margin-bottom: .3rem;
    }

    .gcp-public-product-name {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .25rem .5rem;
    }

    .gcp-public-group-title {
        display: flex;
        align-items: center;
        gap: .5rem;
    }

    .gcp-public-group-title a {
        color: inherit;
    }

    .gcp-public-group-title a:hover {
        text-decoration: underline;
    }

    @media (min-width: 1024px) {
        .gcp-order-summary {
            position: sticky;
            top: 1.5rem;
        }
    }

    /* A hosting account's Quick shortcuts: icon tiles, 3 a row (2 on phones) */
    .gcp-shortcuts {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .75rem;
    }

    @media (min-width: 640px) {
        .gcp-shortcuts {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    .gcp-shortcut {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: .6rem;
        padding: 1.1rem .75rem;
        border-radius: calc(var(--gcp-radius-control) + 4px);
        background: var(--gcp-soft);
        color: var(--gcp-ink);
        font-size: .875rem;
        font-weight: 500;
        text-align: center;
        overflow-wrap: break-word;
        transition: background-color .15s ease, box-shadow .15s ease;
    }

    .gcp-shortcut:hover {
        background: var(--gcp-card);
        box-shadow: 0 0 0 1px var(--gcp-line), var(--gcp-shadow);
    }

    .gcp-shortcut:focus-visible {
        outline: 2px solid var(--gcp-accent);
        outline-offset: 2px;
    }

    .gcp-shortcut-icon {
        width: 2rem;
        height: 2rem;
        color: var(--gcp-accent);
    }

    /* A payment notice as the client sees and prints it */
    .gcp-notice {
        padding: 2rem;
        font-size: .875rem;
        line-height: 1.5;
    }

    .gcp-notice h2 {
        font-size: 1.125rem;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-notice h3 {
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: var(--gcp-muted);
        margin-bottom: .25rem;
    }

    .gcp-notice-logo {
        display: block;
        max-height: 4rem;
        max-width: 16rem;
        margin-bottom: .75rem;
    }

    .gcp-notice-logo-dark {
        display: none;
    }

    .dark .gcp-notice-logo:has(+ .gcp-notice-logo-dark) {
        display: none;
    }

    .dark .gcp-notice-logo-dark {
        display: block;
    }

    .gcp-notice-head {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 1.5rem;
        margin-bottom: 2rem;
    }

    .gcp-notice-meta {
        display: grid;
        grid-template-columns: auto auto;
        gap: .2rem 1rem;
        align-content: start;
        padding: .9rem 1.1rem;
        border-radius: 1rem;
        background: var(--gcp-soft);
    }

    .gcp-notice-meta dt {
        color: var(--gcp-muted);
    }

    .gcp-notice-meta dd {
        text-align: end;
        font-variant-numeric: tabular-nums;
    }

    .gcp-notice-overdue {
        color: var(--gcp-bad);
        font-weight: 600;
    }

    .gcp-notice-lines {
        width: 100%;
        border-collapse: collapse;
        margin: 1.5rem 0 1rem;
    }

    .gcp-notice-lines th {
        padding: .55rem .5rem;
        text-align: start;
        font-weight: 600;
        color: var(--gcp-ink);
        border-bottom: 1px solid var(--gcp-line);
    }

    .gcp-notice-lines th.gcp-end {
        text-align: end;
    }

    .gcp-notice-lines td {
        padding: .55rem .5rem;
        border-bottom: 1px solid var(--gcp-line);
        vertical-align: top;
    }

    .gcp-notice-period {
        display: block;
        color: var(--gcp-muted);
        font-size: .8125rem;
    }

    .gcp-notice-totals {
        margin-inline-start: auto;
        width: min(100%, 20rem);
        display: grid;
        grid-template-columns: 1fr auto;
        row-gap: .3rem;
    }

    .gcp-notice-totals .gcp-end {
        padding-inline-start: 1rem;
    }

    .gcp-notice-totals .gcp-total {
        font-weight: 600;
        font-size: 1rem;
        color: var(--gcp-ink);
        border-top: 1px solid var(--gcp-line);
        padding-top: .4rem;
    }

    .gcp-notice-pay {
        margin-top: 2rem;
        padding-top: 1rem;
        border-top: 1px solid var(--gcp-line);
    }

    .gcp-notice-pay p + p {
        margin-top: .5rem;
    }

    .gcp-notice-tax-note {
        margin-top: 1rem;
        text-align: end;
        font-size: .875rem;
    }

    .gcp-notice-note {
        margin-top: 1.5rem;
        font-size: .8125rem;
        color: var(--gcp-muted);
    }

    @page {
        margin: 18mm;
    }

    @media print {
        /* Dark text on white paper, whatever the screen's scheme */
        html.fi,
        html.fi.dark {
            --gcp-ink: #000;
            --gcp-text: #000;
            --gcp-muted: #555;
            --gcp-line: #ddd;
            --gcp-soft: transparent;
        }

        .gcp-notice .gcp-notice-logo {
            display: block !important;
        }

        .gcp-notice .gcp-notice-logo-dark {
            display: none !important;
        }

        .fi-sidebar,
        .fi-topbar,
        .fi-header,
        .fi-sidebar-close-overlay,
        .fi-footer,
        footer {
            display: none !important;
        }

        .fi-main,
        .fi-page,
        .fi-main-ctn {
            padding: 0 !important;
            margin: 0 !important;
            max-width: none !important;
            box-shadow: none !important;
        }

        body,
        .fi-body {
            background: #fff !important;
        }

        .gcp-notice {
            border: 0;
            box-shadow: none;
            padding: 0;
            color: #000;
        }

        .gcp-notice-meta {
            background: none;
            padding: 0;
        }
    }

    /* The public area (PublicHome, DomainPrices, the visitor's top bar): the welcome card, then cards by type */
    .gcp-public-hero {
        display: grid;
        gap: 1rem;
        padding: 2rem 1.5rem;
    }

    .gcp-public-title {
        font-size: 1.75rem;
        line-height: 1.2;
        font-weight: 700;
        color: var(--gcp-ink);
    }

    .gcp-public-text {
        color: var(--gcp-muted);
        max-width: 48rem;
    }

    .gcp-public-text p + p,
    .gcp-public-text ul,
    .gcp-public-text ol {
        margin-top: .5rem;
    }

    .gcp-public-text ul {
        list-style: disc;
        padding-inline-start: 1.25rem;
    }

    .gcp-public-text a {
        color: var(--gcp-accent);
        text-decoration: underline;
    }

    /* A product's public page (ProductPage): the way back to its group's page */
    .gcp-crumbs a {
        color: var(--gcp-accent);
    }

    /* A product group's public page (ProductGroupPage): its questions, each opening its answer */
    .gcp-faq {
        display: grid;
        padding: .25rem 1.25rem;
    }

    .gcp-faq details + details {
        border-top: 1px solid var(--gcp-line);
    }

    .gcp-faq summary {
        cursor: pointer;
        padding: .85rem 0;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-faq details .gcp-public-text {
        padding-bottom: .85rem;
    }

    .gcp-public-title svg {
        display: inline-block;
        width: 1.5rem;
        height: 1.5rem;
        vertical-align: -.15rem;
    }

    /* Contact us: the company's details beside the form (above it on a phone) */
    .gcp-contact {
        display: flex;
        flex-direction: column;
        gap: .85rem;
    }

    .gcp-contact-name {
        font-size: 1.05rem;
        font-weight: 600;
    }

    .gcp-contact-line {
        display: flex;
        gap: .65rem;
        align-items: flex-start;
        overflow-wrap: break-word;
    }

    .gcp-contact-line > div {
        display: flex;
        flex-direction: column;
    }

    .gcp-contact-line a {
        color: var(--gcp-accent);
    }

    .gcp-contact-icon {
        width: 1.25rem;
        height: 1.25rem;
        flex-shrink: 0;
        margin-top: .1rem;
        color: var(--gcp-muted);
    }

    .gcp-contact-value {
        white-space: pre-line;
    }

    .gcp-contact-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        margin-top: .25rem;
    }

    .gcp-public-hero .gcp-domain-search {
        max-width: 40rem;
    }

    .gcp-public-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
    }

    .gcp-public-group {
        display: grid;
        gap: .75rem;
    }

    .gcp-public-group-title {
        font-size: 1.125rem;
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-public-cards {
        display: grid;
        gap: 1rem;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr));
    }

    .gcp-public-product {
        display: flex;
        flex-direction: column;
        gap: .75rem;
    }

    .gcp-public-product-name {
        font-weight: 600;
        color: var(--gcp-ink);
    }

    .gcp-public-product-image {
        display: block;
        width: 100%;
        max-height: 9rem;
        object-fit: contain;
        border-radius: .5rem;
    }

    .gcp-public-hero-image {
        max-height: 16rem;
        margin-bottom: 1rem;
    }

    .gcp-public-product-price {
        flex: 1;
    }

    .gcp-public-price-main {
        font-size: 1.125rem;
        font-weight: 600;
        color: var(--gcp-accent);
        font-variant-numeric: tabular-nums;
    }

    .gcp-public-domains {
        display: grid;
        gap: .75rem;
    }

    .gcp-public-topbar {
        margin-inline-start: auto; /* at the right end: a visitor has no search before it */
        display: flex;
        align-items: center;
        gap: .5rem;
    }

    /* Light / dark mode for visitors: one icon, the three choices in its dropdown; an outlined button like the
       language next to it, square, with the same height and icon size */
    .gcp-public-theme-btn {
        min-width: 2rem;
        min-height: 2rem;
        padding: 0;
    }

    .gcp-public-back {
        margin-bottom: 1rem;
    }

    .gcp-domain-prices {
        display: grid;
        gap: 1rem;
    }

    .gcp-domain-prices .gcp-domain-search {
        flex-wrap: wrap;
    }

    .gcp-price-table-wrap {
        overflow-x: auto;
    }

    .gcp-price-table td,
    .gcp-price-table th {
        white-space: nowrap;
    }

    .gcp-price-table th {
        padding: 0 0 .5rem;
        text-align: start;
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .03em;
        color: var(--gcp-muted);
        border-bottom: 1px solid var(--gcp-line);
    }

    .gcp-price-table th.gcp-end {
        text-align: end;
    }

    .gcp-price-table td + td,
    .gcp-price-table th + th {
        padding-inline-start: 1rem;
    }

    /* On a phone a price cell wraps between the price and its term ("€22.00" / "for 1 year"), not across the page */
    @media (max-width: 640px) {
        .gcp-price-table td.gcp-end {
            white-space: normal;
        }

        .gcp-price-table td + td,
        .gcp-price-table th + th {
            padding-inline-start: .5rem;
        }
    }

    .gcp-price-tld {
        font-weight: 600;
        color: var(--gcp-ink);
    }

    /* Contact form: a field only bots fill in (ContactSupport) */
    .gcp-hp,
    .fi-grid-col:has(> .fi-sc-component > .fi-fo-field .gcp-hp) {
        position: absolute !important;
        left: -10000px !important;
        width: 1px;
        height: 1px;
        overflow: hidden;
    }

    .gcp-visitor-ticket {
        display: grid;
        gap: 1.5rem;
        align-items: start;
    }

    @media (min-width: 64rem) {
        .gcp-visitor-ticket {
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
        }
    }

    .gcp-visitor-ticket-details {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: .4rem 1rem;
        margin-bottom: 1rem;
        font-size: .875rem;
    }

    .gcp-visitor-ticket-details dt {
        color: var(--gcp-muted);
    }

    .gcp-visitor-ticket-details dd {
        color: var(--gcp-ink);
        overflow-wrap: break-word;
    }

    @if (\App\Themes\Themes::brandColor())
        /* Settings → Client area → Brand colour: the theme's accent follows the primary colour made from it */
        html.fi {
            --theme-accent: var(--primary-600);
            --gaia-accent: var(--primary-700);
        }

        html.fi.dark {
            --theme-accent: var(--primary-400);
            --gaia-accent: var(--primary-300);
        }
    @endif
</style>
