// V1.41 client helpers (Alpine, bundled with Livewire). Display-only: nothing here changes media or spends coins.

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // AM-011 composition guides: CSS overlays, remembered on this device, never burned into media.
    const saved = (() => { try { return JSON.parse(localStorage.getItem('cg141.guides') || '{}'); } catch { return {}; } })();
    Alpine.store('cgGuides', {
        thirds: !!saved.thirds, headroom: !!saved.headroom, leadroom: !!saved.leadroom, axis180: !!saved.axis180,
        toggle(k) {
            this[k] = !this[k];
            try { localStorage.setItem('cg141.guides', JSON.stringify({ thirds: this.thirds, headroom: this.headroom, leadroom: this.leadroom, axis180: this.axis180 })); } catch { /* private mode */ }
        },
        classes() {
            return ['thirds', 'headroom', 'leadroom', 'axis180'].filter((k) => this[k]).join(' ');
        },
    });

    // AM-010 before / after comparison: slider, side-by-side, toggle, fullscreen, synchronized zoom.
    Alpine.data('cgCompare', () => ({
        mode: 'slider', cut: 50, zoom: 1, zx: 50, zy: 50, showAfter: true, full: false, dragging: false,
        move(e) {
            if (!this.dragging) return;
            const r = this.$refs.stage.getBoundingClientRect();
            const x = (e.touches ? e.touches[0].clientX : e.clientX) - r.left;
            this.cut = Math.max(0, Math.min(100, (x / r.width) * 100));
        },
        wheel(e) {
            const r = e.currentTarget.getBoundingClientRect();
            this.zx = ((e.clientX - r.left) / r.width) * 100;
            this.zy = ((e.clientY - r.top) / r.height) * 100;
            this.zoom = Math.max(1, Math.min(6, this.zoom * (e.deltaY < 0 ? 1.15 : 1 / 1.15)));
        },
        vars() {
            return `--cut:${this.cut}%;--zoom:${this.zoom};--zx:${this.zx}%;--zy:${this.zy}%`;
        },
    }));
});
