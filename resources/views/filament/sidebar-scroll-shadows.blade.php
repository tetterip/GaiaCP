{{--
    A soft shadow at the top and the foot of the admin's menu while it has more to scroll that way, so a short window
    does not hide that the list goes on (the folded icon rail above all, which shows no scroll bar). One ::after on
    .fi-sidebar (the Glass theme uses ::before) lies over the menu: the script puts the menu's place in --gcp-nav-top /
    --gcp-nav-height and its scroll state in classes on <html>, which Livewire never redraws. Admin panel,
    PanelsRenderHook::BODY_END.
--}}
<style>
    @property --gcp-nav-shadow-up {
        syntax: "<color>";
        inherits: true;
        initial-value: transparent;
    }

    @property --gcp-nav-shadow-down {
        syntax: "<color>";
        inherits: true;
        initial-value: transparent;
    }

    html.fi {
        --gcp-nav-shadow: rgb(0 0 0 / .16);
    }

    html.fi.dark {
        --gcp-nav-shadow: rgb(0 0 0 / .6);
    }

    html.gcp-nav-more-up .fi-sidebar {
        --gcp-nav-shadow-up: var(--gcp-nav-shadow);
    }

    html.gcp-nav-more-down .fi-sidebar {
        --gcp-nav-shadow-down: var(--gcp-nav-shadow);
    }

    .fi-sidebar::after {
        content: "";
        position: absolute;
        z-index: 1;
        inset-inline: .5rem;
        top: var(--gcp-nav-top, 0px);
        height: var(--gcp-nav-height, 0px);
        pointer-events: none;
        background:
            radial-gradient(farthest-side at 50% 0, var(--gcp-nav-shadow-up), transparent) top / 100% 1.25rem no-repeat,
            radial-gradient(farthest-side at 50% 100%, var(--gcp-nav-shadow-down), transparent) bottom / 100% 1.25rem no-repeat;
        transition: --gcp-nav-shadow-up .2s ease, --gcp-nav-shadow-down .2s ease;
    }

    @media (prefers-reduced-motion: reduce) {
        .fi-sidebar::after {
            transition: none;
        }
    }
</style>
<script @nonce data-gcp-sidebar-shadows>
    (() => {
        if (window.gcpSidebarShadows) return;
        window.gcpSidebarShadows = true;

        const root = document.documentElement;
        let watched = null;
        let frame = 0;

        const update = () => {
            frame = 0;
            const nav = document.querySelector('.fi-sidebar .fi-sidebar-nav');
            if (! nav) {
                root.classList.remove('gcp-nav-more-up', 'gcp-nav-more-down');
                return;
            }
            if (watched !== nav) watch(nav);
            root.style.setProperty('--gcp-nav-top', nav.offsetTop + 'px');
            root.style.setProperty('--gcp-nav-height', nav.clientHeight + 'px');
            root.classList.toggle('gcp-nav-more-up', nav.scrollTop > 1);
            root.classList.toggle('gcp-nav-more-down', nav.scrollTop + nav.clientHeight < nav.scrollHeight - 1);
        };

        const schedule = () => {
            if (! frame) frame = requestAnimationFrame(update);
        };

        // The menu's height changes with the window, a group folded or unfolded, the rail folded or unfolded
        const resized = new ResizeObserver(schedule);
        const watch = (nav) => {
            resized.disconnect();
            watched = nav;
            resized.observe(nav);
            [...nav.children].forEach((child) => resized.observe(child));
        };

        document.addEventListener('scroll', (event) => {
            if (event.target instanceof Element && event.target.matches('.fi-sidebar-nav')) schedule();
        }, { capture: true, passive: true });
        window.addEventListener('resize', schedule);
        document.addEventListener('livewire:navigated', schedule);
        document.addEventListener('DOMContentLoaded', schedule);
        document.addEventListener('alpine:initialized', schedule);
        schedule();
    })();
</script>
