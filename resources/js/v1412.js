// V1.41.2 client helpers. Display-only: nothing here links, approves, changes or charges anything.

// AM-042 universal thumbnail carousel / list: one preference per device (survives reload), prototype key cg142-layout.
const LAYOUT_KEY = 'cg142-layout';
const readLayout = () => {
    try { return localStorage.getItem(LAYOUT_KEY) === 'list' ? 'list' : 'carousel'; } catch { return 'carousel'; }
};

function register(Alpine) {
    Alpine.data('cgLayout', () => ({
        layout: readLayout(),
        get list() { return this.layout === 'list'; },
        toggle() {
            this.layout = this.list ? 'carousel' : 'list';
            try { localStorage.setItem(LAYOUT_KEY, this.layout); } catch { /* private mode */ }
            window.dispatchEvent(new CustomEvent('cg142-layout', { detail: this.layout }));
        },
        init() {
            const sync = (e) => { this.layout = e.detail; };
            window.addEventListener('cg142-layout', sync);
            this._off = () => window.removeEventListener('cg142-layout', sync);
        },
        destroy() { this._off?.(); },
    }));
}

if (window.Alpine) register(window.Alpine);
else document.addEventListener('alpine:init', () => register(window.Alpine));

// V1.41.2 AM-043: "Return to …" from the Production Toolbox restores the workflow page with its query
// (project, scene, shot, tab, selected version) from the server, and its scroll position from this tab's memory.
(() => {
    const KEY = 'cg142-scroll';
    const read = () => { try { return JSON.parse(sessionStorage.getItem(KEY) || '{}'); } catch { return {}; } };
    const save = () => {
        const all = read();
        all[location.pathname + location.search] = window.scrollY || document.getElementById('content')?.scrollTop || 0;
        sessionStorage.setItem(KEY, JSON.stringify(all));
    };
    document.addEventListener('livewire:navigating', save);
    window.addEventListener('pagehide', save);
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[data-cg-return]');
        if (a) sessionStorage.setItem('cg142-restore', new URL(a.href, location.href).pathname + new URL(a.href, location.href).search);
    }, true);
    document.addEventListener('livewire:navigated', () => {
        const want = sessionStorage.getItem('cg142-restore');
        if (!want || want !== location.pathname + location.search) return;
        sessionStorage.removeItem('cg142-restore');
        const y = read()[want];
        if (y) requestAnimationFrame(() => window.scrollTo(0, y));
    });
})();
