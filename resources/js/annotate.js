// I10 annotation surface: vector marks in a 1000x600 viewBox over the source image (never baked into pixels).
// Ported from the V1.40 prototype (vdMarks / pointer handlers). The server re-validates every mark.
const W = 1000, H = 600;
const colour = k => k === 'light' ? '#f6ca73' : ['highlight', 'erase'].includes(k) ? '#ff8e91' : '#79dfc2';

export function markSvg(ms) {
    return ms.map((m, i) => {
        const c = colour(m.kind), x = m.x, y = m.y, X = m.x2, Y = m.y2, a = Math.atan2(Y - y, X - x),
            ax = X - 22 * Math.cos(a - .48), ay = Y - 22 * Math.sin(a - .48), bx = X - 22 * Math.cos(a + .48), by = Y - 22 * Math.sin(a + .48);
        let body;
        if (m.kind === 'erase') body = `<rect x="${Math.min(x, X)}" y="${Math.min(y, Y)}" width="${Math.abs(X - x)}" height="${Math.abs(Y - y)}" rx="2" fill="${c}" fill-opacity=".10"/><path d="M${x} ${y}L${X} ${Y}M${X} ${y}L${x} ${Y}"/>`;
        else if (['highlight', 'region'].includes(m.kind)) body = `<rect x="${Math.min(x, X)}" y="${Math.min(y, Y)}" width="${Math.abs(X - x)}" height="${Math.abs(Y - y)}" rx="5" fill="${c}" fill-opacity=".13" stroke-dasharray="12 8"/>`;
        else if (m.kind === 'freehand') body = `<polyline points="${(m.points || [{ x, y }, { x: X, y: Y }]).map(p => p.x + ',' + p.y).join(' ')}" stroke-linecap="round" stroke-linejoin="round"/>`;
        else if (m.kind === 'note') body = `<circle cx="${x}" cy="${y}" r="12"/><path d="M${x} ${y - 8}v16m-8 -8h16"/>`;
        else if (m.kind === 'alignment') body = `<path d="M${x} ${y}L${X} ${Y}" stroke-dasharray="8 5"/>`;
        else body = `<path d="M${x} ${y}L${X} ${Y}M${ax} ${ay}L${X} ${Y}L${bx} ${by}"/>` + (m.kind === 'camera' ? `<circle cx="${x}" cy="${y}" r="17" fill="#172c38"/><path d="M${x - 9} ${y - 9}l18 18m-18 0l18 -18"/>` : '');
        return `<g stroke="${c}" stroke-width="4" fill="none" vector-effect="non-scaling-stroke">${body}<text x="${Math.min(960, x + 22)}" y="${Math.max(20, y - 15)}" stroke="none" fill="${c}" font-size="23" font-weight="bold">${i + 1}</text></g>`;
    }).join('');
}

window.cgAnnotator = (initial, locked) => ({
    marks: initial || [], tool: 'camera', note: '', drag: null, locked,
    get svg() { return markSvg(this.drag ? [...this.marks, this.drag.preview] : this.marks); },
    point(e) { const b = this.$refs.board.getBoundingClientRect(); return { x: Math.round(Math.max(0, Math.min(W, (e.clientX - b.left) / b.width * W))), y: Math.round(Math.max(0, Math.min(H, (e.clientY - b.top) / b.height * H))) }; },
    down(e) {
        if (this.locked || e.button !== 0) return;
        e.preventDefault();
        const s = this.point(e);
        if (this.tool === 'eraser') { // removes the nearest MARK (markup only, never image pixels)
            let best = -1, dist = Infinity;
            this.marks.forEach((m, i) => {
                const pts = m.points || [{ x: m.x, y: m.y }, { x: m.x2, y: m.y2 }];
                const dx = Math.max(Math.min(m.x, m.x2) - s.x, 0, s.x - Math.max(m.x, m.x2)), dy = Math.max(Math.min(m.y, m.y2) - s.y, 0, s.y - Math.max(m.y, m.y2));
                const d = Math.min(Math.hypot(dx, dy), ...pts.map(p => Math.hypot(p.x - s.x, p.y - s.y)));
                if (d < dist) { dist = d; best = i; }
            });
            if (best >= 0 && dist < 45) { this.marks.splice(best, 1); this.sync(); }
            return;
        }
        this.$refs.board.setPointerCapture(e.pointerId);
        this.drag = { start: s, points: [s], pointer: e.pointerId, preview: { kind: this.tool, ...s, x2: s.x, y2: s.y } };
    },
    move(e) {
        if (!this.drag || e.pointerId !== this.drag.pointer) return;
        const end = this.point(e);
        if (this.tool === 'freehand' && this.drag.points.length < 500) this.drag.points.push(end);
        this.drag.preview = { kind: this.tool, ...this.drag.start, x2: end.x, y2: end.y, points: this.drag.points };
    },
    up(e) {
        if (!this.drag || e.pointerId !== this.drag.pointer) return;
        const { start, points } = this.drag, end = this.point(e);
        this.drag = null;
        if ((!['note', 'freehand'].includes(this.tool) && Math.hypot(end.x - start.x, end.y - start.y) < 12)
            || (['erase', 'highlight', 'region'].includes(this.tool) && (Math.abs(end.x - start.x) < 6 || Math.abs(end.y - start.y) < 6))) return;
        if (this.marks.length >= 50) { alert('Maximum 50 marks per review.'); return; }
        const m = { kind: this.tool, ...start, x2: end.x, y2: end.y, note: this.note };
        if (this.tool === 'freehand') m.points = [...points, end];
        this.marks.push(m); this.note = ''; this.sync();
    },
    undo() { this.marks.pop(); this.sync(); },
    clear() { if (confirm('Clear all marks?')) { this.marks = []; this.sync(); } },
    remove(i) { this.marks.splice(i, 1); this.sync(); },
    sync() { this.$wire.saveMarks(JSON.parse(JSON.stringify(this.marks))); },
});
