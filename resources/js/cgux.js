/*
 * V1.40 responsive UX amendment (CG_Studio_Studio_Master_v1_40_Sticky_Preset_Assignment.html):
 *  - header height for the sticky preset launcher (prototype uxMeasureHeader)
 *  - preset drawer open / close / Escape / focus (prototype uxDrawer), state kept per workspace
 *  - automatic input mapping: tells the drawer (Livewire Presets\Drawer) which inputs the page has, and
 *    fills them when a preset is applied — the same "preset-picked" event the per-field loaders use
 *  - desktop "Assign to production" dock (prototype #cgux-sticky-assignment-script)
 * Only attributes, CSS variables and input values are changed — never the Livewire-rendered DOM tree.
 */

const desktop = window.matchMedia('(min-width:1025px)');
const openState = new Map(); // workspace => open (survives wire:navigate)
let undoSnapshot = null;

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

/* ---------- header height ---------- */
let headerObserver = null;
function measureHeader() {
    const header = $('.topbar');
    if (header) document.documentElement.style.setProperty('--cgux-header-height', Math.ceil(header.getBoundingClientRect().height) + 'px');
}
function bindHeader() {
    headerObserver?.disconnect();
    const header = $('.topbar');
    if (!header) return;
    measureHeader();
    if (typeof ResizeObserver === 'function') {
        headerObserver = new ResizeObserver(measureHeader);
        headerObserver.observe(header);
    }
}
window.addEventListener('resize', measureHeader, { passive: true });

/* ---------- drawer ---------- */
const drawer = () => $('#cgux-drawer');
const workspace = () => $('.cgux-page')?.dataset.uxWorkspace || '';

function setOpen(value, moveFocus = false) {
    const d = drawer();
    if (!d) return;
    const toggle = $('.cgux-toggle');
    openState.set(workspace(), !!value);
    d.hidden = !value;
    if (toggle) {
        toggle.setAttribute('aria-expanded', String(!!value));
        const arrow = toggle.querySelector('span');
        if (arrow) arrow.textContent = value ? '‹' : '›';
    }
    if (value) sendTargets();
    if (moveFocus) (value ? $('.cgux-close', d) : toggle)?.focus({ preventScroll: true });
    scheduleDock();
}

document.addEventListener('click', (e) => {
    const t = e.target instanceof Element ? e.target : null;
    if (!t) return;
    if (t.closest('.cgux-toggle')) setOpen(drawer()?.hidden ?? false, true);
    else if (t.closest('.cgux-close')) setOpen(false, true);
    else if (t.closest('[data-cgux-undo]')) undo();
});

document.addEventListener('keydown', (e) => {
    const d = drawer();
    if (e.key !== 'Escape' || !d || d.hidden || document.querySelector('dialog[open]')) return;
    // Escape inside the drawer, or anywhere while it is open as a bottom sheet / overlay.
    if (d.contains(document.activeElement) || !desktop.matches || document.activeElement === document.body) {
        e.preventDefault();
        e.stopPropagation();
        setOpen(false, true);
    }
}, true);

/* ---------- automatic input mapping ---------- */
function controlLabel(el) {
    const label = el.closest('label');
    let text = '';
    if (label) {
        for (const n of label.childNodes) {
            if (n.nodeType === 3) text += n.textContent;
            else if (n instanceof Element && !n.matches('textarea,select,input,.p20-field,small,button')) text += n.textContent;
            if (text.trim()) break;
        }
    }
    return (text.trim() || el.getAttribute('aria-label') || el.getAttribute('placeholder') || el.name || 'Text input').replace(/\s+/g, ' ').slice(0, 80);
}

function wireModel(el) {
    for (const a of el.attributes) if (a.name.startsWith('wire:model')) return a.value;
    return '';
}

function screenRoot() {
    return $('.cgux-page .studio-screen');
}

/** Inputs of the workspace that accept presets: the per-field loaders, then free-text fields. */
function collectTargets() {
    const root = screenRoot();
    if (!root) return [];
    const targets = [];
    for (const f of $$('.p20-field[data-cgux-tid]', root)) {
        if (!f.offsetParent && !f.getClientRects().length) continue;
        let fields = [];
        try { fields = JSON.parse(f.dataset.cguxFields || '[]'); } catch { fields = []; }
        targets.push({ key: 'pf:' + f.dataset.cguxTid, fields, label: f.dataset.cguxLabel || 'Preset field', kind: 'loader', el: f });
    }
    $$('textarea', root).forEach((el, i) => {
        if (el.disabled || el.readOnly || el.closest('[data-cgux-skip]')) return;
        if (!el.offsetParent && !el.getClientRects().length) return;
        if (el.parentElement?.querySelector(':scope > .p20-field, :scope .p20-field')) return; // has its own loader
        const id = wireModel(el) || el.name || el.id || String(i);
        targets.push({ key: 'ta:' + id, fields: [], label: controlLabel(el), kind: 'text', el });
    });
    return targets;
}

let sendFrame = 0;
function sendTargets() {
    if (!drawer() || !window.Livewire) return;
    cancelAnimationFrame(sendFrame);
    sendFrame = requestAnimationFrame(() => {
        const list = collectTargets().map(({ key, fields, label, kind }) => ({ key, fields, label, kind }));
        window.Livewire.dispatch('cgux-targets', { targets: list });
    });
}

function snapshot() {
    const root = screenRoot();
    return root ? $$('textarea,select,input', root).map((el) => ({ el, value: el.value, checked: el.checked })) : [];
}

function fire(el) {
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
}

window.addEventListener('cgux-apply', (e) => {
    const d = e.detail || {};
    const wanted = new Set(d.targets || []);
    const before = snapshot();
    for (const t of collectTargets()) {
        if (!wanted.has(t.key)) continue;
        if (t.kind === 'loader') {
            // Same event the visual preset picker sends to an <x-preset-field>; "mode" picks merge / replace.
            window.dispatchEvent(new CustomEvent('preset-picked', { detail: { target: t.el.dataset.cguxTid, value: d.value, name: d.name, keys: d.keys || {}, mode: d.mode } }));
        } else {
            const cur = t.el.value.trim();
            t.el.value = d.mode === 'replace' || !cur ? d.value : (cur.includes(d.value) ? t.el.value : cur + '\n' + d.value);
            fire(t.el);
        }
    }
    undoSnapshot = before.filter((s) => s.el.value !== s.value || s.el.checked !== s.checked);
    const btn = $('[data-cgux-undo]');
    if (btn) btn.disabled = !undoSnapshot.length;
});

function undo() {
    if (!undoSnapshot) return;
    for (const s of undoSnapshot) {
        if (!s.el.isConnected) continue;
        s.el.value = s.value;
        s.el.checked = s.checked;
        fire(s.el);
    }
    undoSnapshot = null;
    const btn = $('[data-cgux-undo]');
    if (btn) btn.disabled = true;
}

/* ---------- desktop "Assign to production" dock ---------- */
let page = null, dock = null, details = null, frame = 0;
const resize = typeof ResizeObserver === 'function' ? new ResizeObserver(scheduleDock) : null;
// Measure at once (reading the rectangle forces layout): waiting for the next frame let WebKit show the
// expanded assignment over the drawer for a moment (regression test: interaction.spec.js "C4 …").
const mutations = new MutationObserver(() => { syncDock(); scheduleDock(); if (drawer() && !drawer().hidden) sendTargets(); });

function scheduleDock() {
    if (!frame) frame = requestAnimationFrame(() => { frame = 0; syncDock(); });
}

function clearDock() {
    resize?.disconnect();
    if (page) { page.classList.remove('cgux-has-assigndock'); page.style.removeProperty('--cgux-assignment-height'); }
    dock?.removeAttribute('data-docked');
    dock = null; details = null;
}

function bindDock(next) {
    if (next !== page) {
        clearDock();
        mutations.disconnect();
        page = next;
        if (page) mutations.observe(page, { childList: true, subtree: true, attributes: true, attributeFilter: ['open', 'hidden'] });
    }
    scheduleDock();
}

function syncDock() {
    if (!page || !page.isConnected) return;
    const current = page.querySelector('.cgux-assigndock > details.cgux-assign');
    if (!desktop.matches || !current) { clearDock(); return; }
    if (current !== details) {
        resize?.disconnect();
        details = current;
        dock = current.parentElement;
        resize?.observe(dock); resize?.observe(current); resize?.observe(page);
    }
    const r = dock.getBoundingClientRect();
    if (r.width <= 0) return;
    const left = Math.max(8, r.left);
    const width = Math.max(0, Math.min(r.right, document.documentElement.clientWidth - 8) - left);
    if (width <= 0) return;
    const set = (el, key, val) => { if (el.style.getPropertyValue(key) !== val) el.style.setProperty(key, val); };
    set(dock, '--cgux-dock-left', left + 'px');
    set(dock, '--cgux-dock-width', width + 'px');
    dock.setAttribute('data-docked', '');
    page.classList.add('cgux-has-assigndock');
    set(page, '--cgux-assignment-height', Math.ceil(current.getBoundingClientRect().height) + 'px');
}

window.addEventListener('resize', scheduleDock, { passive: true });
document.addEventListener('toggle', (e) => { if (e.target instanceof Element && e.target.matches('details.cgux-assign')) { syncDock(); scheduleDock(); } }, true);
desktop.addEventListener('change', scheduleDock);

/* ---------- page lifecycle (first load and every wire:navigate) ---------- */
function init() {
    bindHeader();
    bindDock($('.cgux-page'));
    undoSnapshot = null;
    if (drawer()) setOpen(openState.get(workspace()) || false);
}

document.addEventListener('livewire:navigated', init);
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
