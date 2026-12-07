// Module 5 — Cinematic Production Studio: camera path editor, false colour view, lighting preview.
// All of this is a planning aid that runs in the browser; nothing here calls an AI model.

const SENSOR_W = 24.89; // Super 35 (mm), used for the field-of-view wedge
const SENSOR_H = 14.0;
const SUBJECT_H = 1.7;

const ease = {
    linear: (u) => u,
    ease_in: (u) => u * u,
    ease_out: (u) => 1 - (1 - u) * (1 - u),
    ease_in_out: (u) => (u < 0.5 ? 2 * u * u : 1 - Math.pow(-2 * u + 2, 2) / 2),
};
const rad = (d) => (d * Math.PI) / 180;
const deg = (r) => (r * 180) / Math.PI;
const round = (v, n = 2) => Math.round(v * 10 ** n) / 10 ** n;
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));

// Catmull-Rom between p1 and p2 (p0/p3 are neighbours).
function catmull(p0, p1, p2, p3, u) {
    const u2 = u * u;
    const u3 = u2 * u;
    const f = (a, b, c, d) => 0.5 * (2 * b + (-a + c) * u + (2 * a - 5 * b + 4 * c - d) * u2 + (-a + 3 * b - 3 * c + d) * u3);
    return { x: f(p0.x, p1.x, p2.x, p3.x), y: f(p0.y, p1.y, p2.y, p3.y) };
}

/** Heading in degrees: 0 = looking toward −y (the subject side), positive = turning right. */
function headingTo(from, to) {
    return deg(Math.atan2(to.x - from.x, -(to.y - from.y)));
}

function registerCinematography(Alpine) {
    /* ------------------------------------------------------------ camera path */
    Alpine.data('cgCameraPath', (initial, presets, cfg) => ({
        path: JSON.parse(JSON.stringify(initial)),
        presets,
        lens: cfg.lens || 35,
        duration: cfg.duration || 4,
        aspect: cfg.aspect || '16:9',
        selected: 0,
        playing: false,
        time: 0,
        dirty: false,
        saving: false,
        message: '',
        drag: null,
        zoom: 1,
        _raf: null,

        init() {
            if (!this.path.points?.length) this.path = JSON.parse(JSON.stringify(this.presets[0].path));
            this.sortPoints();
        },

        // ---- geometry
        get points() { return this.path.points; },
        get subject() { return this.path.subject; },
        get total() { return Math.max(this.duration, ...this.points.map((p) => +p.t)); },
        get hfov() { return 2 * deg(Math.atan(SENSOR_W / (2 * this.lens))); },
        get extent() {
            const xs = [this.subject.x, ...this.points.map((p) => +p.x)];
            const ys = [this.subject.y, ...this.points.map((p) => +p.y)];
            const r = Math.max(4, ...xs.map((v) => Math.abs(v - this.subject.x)), ...ys.map((v) => Math.abs(v - this.subject.y))) + 1.5;
            return r / this.zoom;
        },
        get viewBox() {
            const r = this.extent;
            return `${this.subject.x - r * 1.6} ${this.subject.y - r} ${r * 3.2} ${r * 2}`;
        },
        get unit() { return this.extent / 10; }, // drawing scale for markers and text
        gridLines() {
            const r = this.extent;
            const step = r > 15 ? 5 : 1;
            const out = [];
            for (let x = Math.floor((this.subject.x - r * 1.6) / step) * step; x <= this.subject.x + r * 1.6; x += step) out.push({ x1: x, y1: this.subject.y - r, x2: x, y2: this.subject.y + r, major: Math.round(x) % 5 === 0 });
            for (let y = Math.floor((this.subject.y - r) / step) * step; y <= this.subject.y + r; y += step) out.push({ x1: this.subject.x - r * 1.6, y1: y, x2: this.subject.x + r * 1.6, y2: y, major: Math.round(y) % 5 === 0 });
            return out;
        },
        curve() {
            const p = this.points;
            if (p.length < 2) return '';
            const pts = [];
            for (let i = 0; i < p.length - 1; i++) {
                for (let s = 0; s <= 12; s++) pts.push(catmull(p[Math.max(0, i - 1)], p[i], p[i + 1], p[Math.min(p.length - 1, i + 2)], s / 12));
            }
            return 'M' + pts.map((q) => `${round(q.x, 3)} ${round(q.y, 3)}`).join(' L');
        },
        headingOf(p) {
            return p.aim === 'fixed' ? +p.heading : headingTo(p, this.subject);
        },
        wedge(p, len = null) {
            const L = len ?? this.unit * 2.2;
            const h = this.headingOf(p);
            const a = rad(h - this.hfov / 2);
            const b = rad(h + this.hfov / 2);
            return `M${p.x} ${p.y} L${p.x + Math.sin(a) * L} ${p.y - Math.cos(a) * L} L${p.x + Math.sin(b) * L} ${p.y - Math.cos(b) * L} Z`;
        },

        // ---- sampling over time
        sample(t) {
            const p = this.points;
            if (p.length === 1 || t <= p[0].t) return { ...p[0], heading: this.headingOf(p[0]) };
            if (t >= p[p.length - 1].t) { const l = p[p.length - 1]; return { ...l, heading: this.headingOf(l) }; }
            let i = 0;
            while (i < p.length - 2 && t > p[i + 1].t) i++;
            const a = p[i];
            const b = p[i + 1];
            const u = (ease[b.ease] || ease.linear)((t - a.t) / Math.max(0.0001, b.t - a.t));
            const xy = catmull(p[Math.max(0, i - 1)], a, b, p[Math.min(p.length - 1, i + 2)], u);
            const pos = { x: xy.x, y: xy.y, h: a.h + (b.h - a.h) * u, tilt: (+a.tilt || 0) + ((+b.tilt || 0) - (+a.tilt || 0)) * u };
            pos.heading = a.aim === 'fixed' && b.aim === 'fixed' ? +a.heading + (+b.heading - +a.heading) * u : headingTo(pos, this.subject);
            return pos;
        },
        get cam() { return this.sample(this.time); },
        get distance() { const c = this.cam; return Math.hypot(c.x - this.subject.x, c.y - this.subject.y); },
        get speed() {
            const a = this.sample(Math.max(0, this.time - 0.1));
            const b = this.sample(Math.min(this.total, this.time + 0.1));
            return Math.hypot(b.x - a.x, b.y - a.y) / 0.2;
        },
        // Camera view preview: how big the subject is and where it sits in frame.
        get view() {
            const c = this.cam;
            const d = Math.max(0.05, this.distance);
            const frameH = (d * SENSOR_H) / this.lens;
            const size = SUBJECT_H / frameH; // fraction of frame height
            const off = headingTo(c, this.subject) - c.heading;
            const half = this.hfov / 2;
            const x = 50 + (Math.tan(rad(off)) / Math.tan(rad(half))) * 50;
            const vert = Math.atan(SENSOR_H / (2 * this.lens));
            const eye = (this.subject.h || SUBJECT_H) * 0.94;
            const camTilt = rad(c.tilt || 0);
            const toEye = Math.atan2(eye - c.h, d) - camTilt;
            const y = 50 - (Math.tan(toEye) / Math.tan(vert)) * 50; // eye line position in %
            return { size, x, y, visible: Math.abs(off) < half + 10 };
        },

        // ---- editing
        sortPoints() { this.path.points.sort((a, b) => a.t - b.t); },
        changed() { this.dirty = true; this.path.preset = 'custom'; this.message = ''; },
        select(i) { this.selected = i; },
        svgPoint(evt) {
            const svg = this.$refs.plan;
            const pt = svg.createSVGPoint();
            pt.x = evt.clientX;
            pt.y = evt.clientY;
            const m = pt.matrixTransform(svg.getScreenCTM().inverse());
            return { x: round(m.x), y: round(m.y) };
        },
        // Pointer handling is delegated from the <svg> because its content is re-drawn as markup.
        down(evt) {
            const hit = evt.target.closest('[data-kind]');
            const kind = hit?.dataset.kind;
            if (kind !== 'subject' && kind !== 'point') return;
            evt.preventDefault();
            this.stop();
            const i = kind === 'point' ? +hit.dataset.i : null;
            this.drag = { kind, i, moved: false };
            if (kind === 'point') this.selected = i;
            this.$refs.plan.setPointerCapture?.(evt.pointerId);
        },
        onMove(evt) {
            if (!this.drag) return;
            const q = this.svgPoint(evt);
            if (this.drag.kind === 'subject') Object.assign(this.path.subject, q);
            else Object.assign(this.points[this.drag.i], q);
            this.drag.moved = true;
            this.changed();
        },
        endDrag() { this.drag = null; },
        clicked(evt) {
            if (evt.target.closest('[data-kind]')?.dataset.kind === 'bg') this.addAt(evt);
        },
        svgMarkup() {
            const u = this.unit;
            const r = this.extent;
            const s = this.subject;
            const nss = 'vector-effect="non-scaling-stroke"';
            let m = `<rect data-kind="bg" x="${s.x - r * 1.6}" y="${s.y - r}" width="${r * 3.2}" height="${r * 2}" fill="#0e151c"/>`;
            for (const g of this.gridLines()) m += `<line x1="${g.x1}" y1="${g.y1}" x2="${g.x2}" y2="${g.y2}" stroke="${g.major ? '#2e3d4b' : '#1d2832'}" ${nss} pointer-events="none"/>`;
            this.points.forEach((p, i) => {
                m += `<path d="${this.wedge(p)}" fill="${i === this.selected ? 'rgba(121,223,194,.16)' : 'rgba(121,223,194,.06)'}" stroke="rgba(121,223,194,.35)" ${nss} pointer-events="none"/>`;
            });
            m += `<path d="${this.curve()}" fill="none" stroke="#79dfc2" stroke-width="2.5" stroke-dasharray="6 4" ${nss} pointer-events="none"/>`;
            m += `<g data-kind="subject" class="drag"><circle cx="${s.x}" cy="${s.y}" r="${u * 0.45}" fill="#f0be78"/>`
                + `<text x="${s.x}" y="${s.y + u * 1.1}" font-size="${u * 0.55}" text-anchor="middle" fill="#f0be78">SUBJECT</text></g>`;
            const c = this.cam;
            m += `<path d="${this.wedge(c, u * 3.4)}" fill="rgba(255,255,255,.12)" stroke="#fff" ${nss} pointer-events="none"/>`;
            m += `<rect x="${c.x - u * 0.3}" y="${c.y - u * 0.3}" width="${u * 0.6}" height="${u * 0.6}" fill="#fff" pointer-events="none"/>`;
            this.points.forEach((p, i) => {
                const on = i === this.selected;
                const label = i === 0 ? 'S' : i === this.points.length - 1 ? 'E' : i + 1;
                m += `<g data-kind="point" data-i="${i}" class="drag"><circle cx="${p.x}" cy="${p.y}" r="${u * 0.42}" fill="${on ? '#79dfc2' : '#1c2a33'}" stroke="#79dfc2" stroke-width="2" ${nss}/>`
                    + `<text x="${p.x}" y="${p.y + u * 0.2}" font-size="${u * 0.5}" text-anchor="middle" fill="${on ? '#0b1116' : '#dbe5ed'}" pointer-events="none">${label}</text></g>`;
            });
            return m;
        },
        addAt(evt) {
            if (this.points.length >= 20) return;
            const q = this.svgPoint(evt);
            const last = this.points[this.points.length - 1];
            const t = last ? round(+last.t + 1, 2) : 0;
            this.points.push({ x: q.x, y: q.y, h: last ? +last.h : 1.6, t, ease: 'ease_in_out', aim: 'subject', heading: 0, tilt: 0 });
            this.selected = this.points.length - 1;
            this.changed();
        },
        remove(i) {
            if (this.points.length <= 1) return;
            this.points.splice(i, 1);
            this.selected = Math.min(this.selected, this.points.length - 1);
            this.changed();
        },
        // Reordering swaps the times so the order of travel changes.
        swap(i, dir) {
            const j = i + dir;
            if (j < 0 || j >= this.points.length) return;
            const ti = this.points[i].t;
            this.points[i].t = this.points[j].t;
            this.points[j].t = ti;
            this.sortPoints();
            this.selected = j;
            this.changed();
        },
        fieldChanged() { this.sortPoints(); this.changed(); },
        usePreset(p) {
            this.stop();
            this.path = JSON.parse(JSON.stringify(p.path));
            this.selected = 0;
            this.time = 0;
            this.dirty = true;
            this.message = '';
        },

        // ---- playback
        play() {
            if (this.time >= this.total) this.time = 0;
            this.playing = true;
            let last = performance.now();
            const step = (now) => {
                if (!this.playing) return;
                this.time = Math.min(this.total, this.time + (now - last) / 1000);
                last = now;
                if (this.time >= this.total) { this.playing = false; return; }
                this._raf = requestAnimationFrame(step);
            };
            this._raf = requestAnimationFrame(step);
        },
        stop() { this.playing = false; cancelAnimationFrame(this._raf); },

        async save() {
            this.saving = true;
            this.message = '';
            try {
                const clean = await this.$wire.saveCameraPath(JSON.parse(JSON.stringify(this.path)));
                if (clean && clean.points) {
                    this.path = clean;
                    this.dirty = false;
                    this.message = 'Saved';
                }
            } finally {
                this.saving = false;
            }
        },
        fmt: (v, n = 1) => (Math.round(v * 10 ** n) / 10 ** n).toFixed(n),
    }));

    /* ------------------------------------------------------------ false colour */
    Alpine.data('cgFalseColor', (bands, targets) => ({
        bands,
        mode: 'false',
        ready: false,
        error: '',
        hover: null,
        stats: null,
        _orig: null,
        _w: 0,
        _h: 0,

        init() {
            // The image may already be loaded (cache) before Alpine starts.
            const img = this.$el.querySelector('.fc-src');
            if (img && img.complete && img.naturalWidth) this.$nextTick(() => this.load(img));
        },
        load(img) {
            if (this.ready) return;
            const canvas = this.$refs.canvas;
            const max = 960;
            const s = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
            this._w = canvas.width = Math.round(img.naturalWidth * s);
            this._h = canvas.height = Math.round(img.naturalHeight * s);
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(img, 0, 0, this._w, this._h);
            try {
                this._orig = ctx.getImageData(0, 0, this._w, this._h);
            } catch (e) {
                this.error = 'This image cannot be analysed in the browser.';
                return;
            }
            this.analyse();
            this.ready = true;
            this.render();
        },
        ire(r, g, b) { return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 2.55; }, // Rec.709 luma → 0–100
        band(v) { return this.bands.find((b) => v >= b[0] && v < b[1]) || null; },
        analyse() {
            const d = this._orig.data;
            const hist = new Array(101).fill(0);
            const share = Object.fromEntries(this.bands.map((b) => [b[3], 0]));
            let n = 0;
            for (let i = 0; i < d.length; i += 4) {
                const v = this.ire(d[i], d[i + 1], d[i + 2]);
                hist[Math.min(100, Math.round(v))]++;
                const b = this.band(v);
                if (b) share[b[3]]++;
                n++;
            }
            const peak = Math.max(...hist);
            let acc = 0;
            let median = 0;
            for (let i = 0; i <= 100; i++) { acc += hist[i]; if (acc >= n / 2) { median = i; break; } }
            this.stats = {
                hist: hist.map((h) => h / peak),
                share: Object.fromEntries(Object.entries(share).map(([k, v]) => [k, (v / n) * 100])),
                median,
            };
        },
        render() {
            if (!this._orig) return;
            const ctx = this.$refs.canvas.getContext('2d');
            if (this.mode === 'normal') { ctx.putImageData(this._orig, 0, 0); return; }
            const out = new ImageData(this._w, this._h);
            const s = this._orig.data;
            const o = out.data;
            const cache = {};
            for (let i = 0; i < s.length; i += 4) {
                const v = this.ire(s[i], s[i + 1], s[i + 2]);
                const b = this.band(v);
                if (b) {
                    const c = cache[b[2]] || (cache[b[2]] = [1, 3, 5].map((k) => parseInt(b[2].substr(k, 2), 16)));
                    o[i] = c[0]; o[i + 1] = c[1]; o[i + 2] = c[2];
                } else {
                    const gv = v * 2.55 * 0.85 + 10; // greyscale for everything else
                    o[i] = o[i + 1] = o[i + 2] = gv;
                }
                o[i + 3] = 255;
            }
            ctx.putImageData(out, 0, 0);
        },
        setMode(m) { this.mode = m; this.render(); },
        probe(evt) {
            if (!this._orig) return;
            const r = this.$refs.canvas.getBoundingClientRect();
            const x = Math.floor(((evt.clientX - r.left) / r.width) * this._w);
            const y = Math.floor(((evt.clientY - r.top) / r.height) * this._h);
            if (x < 0 || y < 0 || x >= this._w || y >= this._h) { this.hover = null; return; }
            const i = (y * this._w + x) * 4;
            const d = this._orig.data;
            const v = this.ire(d[i], d[i + 1], d[i + 2]);
            const b = this.band(v);
            this.hover = { ire: Math.round(v), band: b ? b[3] : null, tip: b ? b[4] : null, x: (evt.clientX - r.left), y: (evt.clientY - r.top) };
        },
    }));
}

if (window.Alpine) registerCinematography(window.Alpine);
else document.addEventListener('alpine:init', () => registerCinematography(window.Alpine));
