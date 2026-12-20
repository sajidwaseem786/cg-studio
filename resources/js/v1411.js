// V1.41.1 (AM-018 … AM-021) media monitor & audio timeline — port of the prototype #cg1411-media script.
// Local preview only: files are opened as object URLs in this tab. Nothing is uploaded, saved, charged, separated or mixed.
// "Auto-clear on navigation" (device setting cg1411.auto, shared with Quick Load) decides whether loaded media is cleared
// when the filmmaker leaves the page. When it is off, media stays for this page (per URL, so another shot or scene starts
// empty) until the browser tab is reloaded.

const LIMIT = 128 * 1024 * 1024;
const TRACKS = ['Dialogue', 'Voice-over', 'SFX', 'Ambience', 'Music'];
const kept = (window.cg1411Kept ??= new Map()); // page URL → saved monitor state (auto-clear off)
const live = new Set();

export const autoClear = () => {
    try { return localStorage.getItem('cg1411.auto') !== 'off'; } catch { return true; }
};
export function setAutoClear(on) {
    try { localStorage.setItem('cg1411.auto', on ? 'on' : 'off'); } catch { /* private mode */ }
    window.dispatchEvent(new CustomEvent('cg1411-auto', { detail: on }));
}

// Pause everything before a wire:navigate page swap (destroy() then clears or keeps per the setting).
document.addEventListener('livewire:navigating', () => live.forEach((m) => m.pause()));

function monitor(p) {
    const q = (s) => p.querySelector(s);
    const v = q('video');
    const seek = q('[data-seek]');
    const tracks = [];
    const key = location.pathname + '#' + (p.dataset.route || '');
    let url = '', name = '', playing = false, t = 0, last = 0, raf = 0;

    const status = (m) => { q('[data-status]').textContent = m; };
    const speed = () => Number(q('[data-speed]').value);
    const fin = (n) => (Number.isFinite(n) ? n : 0);
    const duration = () => Math.max(fin(v.duration), ...tracks.map((x) => x.offset + fin(x.audio.duration)), 0);
    const clamp = (n) => Math.max(0, Math.min(duration(), n));

    function sync(force = false) {
        const solo = tracks.some((x) => x.solo.checked);
        v.muted = solo;
        for (const x of tracks) {
            const at = t - x.offset, a = x.audio, ok = !!x.url && at >= 0 && at < a.duration;
            a.muted = x.mute.checked || (solo && !x.solo.checked);
            a.volume = Number(x.vol.value);
            a.playbackRate = speed();
            if (ok) {
                if (force || Math.abs(a.currentTime - at) > 0.18) a.currentTime = at;
                if (playing && a.paused) a.play().catch(() => status('Audio playback unavailable'));
                if (!playing) a.pause();
            } else a.pause();
        }
    }

    function draw() {
        const d = duration(), fps = Number(q('[data-fps]').value);
        seek.max = d;
        seek.value = t;
        const n = Math.floor(t * fps);
        q('[data-time]').textContent = [Math.floor(t / 3600), Math.floor(t / 60) % 60, Math.floor(t) % 60, n % fps]
            .map((x) => String(x).padStart(2, '0')).join(':') + ' · frame ≈ ' + n;
        for (const x of tracks) {
            x.clip.style.left = (d ? (100 * x.offset) / d : 0) + '%';
            x.clip.style.width = (d ? (100 * fin(x.audio.duration)) / d : 0) + '%';
            x.head.style.left = (d ? (100 * t) / d : 0) + '%';
        }
    }

    function pause() {
        playing = false;
        v.pause();
        tracks.forEach((x) => x.audio.pause());
        cancelAnimationFrame(raf);
    }
    function jump(n) {
        t = clamp(n);
        if (url && Number.isFinite(v.duration)) v.currentTime = Math.min(t, v.duration);
        sync(true);
        draw();
    }
    function tick(now) {
        if (!playing) return;
        t = clamp(t + ((now - last) / 1000) * speed());
        last = now;
        if (url && t < v.duration && Math.abs(v.currentTime - t) > 0.25) v.currentTime = t;
        sync();
        draw();
        if (t >= duration()) {
            if (q('[data-loop]').checked) {
                jump(0);
                if (url) v.play().catch(() => {});
            } else {
                pause();
                return;
            }
        }
        raf = requestAnimationFrame(tick);
    }
    function play() {
        if (playing) { pause(); return; }
        if (!duration()) return;
        if (t >= duration()) jump(0);
        playing = true;
        last = performance.now();
        if (url && t < v.duration) v.play().catch(() => status('Video playback unavailable'));
        sync(true);
        raf = requestAnimationFrame(tick);
    }

    function setVideo(u, n) {
        url = u;
        name = n;
        v.src = u;
        q('[data-name]').textContent = n;
    }
    // Clears only the video input (audio tracks stay).
    function clearVideo(revoke = true) {
        pause();
        v.removeAttribute('src');
        v.load();
        if (url && revoke && url.startsWith('blob:')) URL.revokeObjectURL(url);
        url = '';
        name = '';
        q('[data-video]').value = '';
        q('[data-name]').textContent = 'No video loaded';
        jump(0);
    }
    function setTrack(x, u, n) {
        x.url = u;
        x.name = n;
        x.audio.src = u;
        x.clip.textContent = n;
    }
    // Clears only this audio track (the video and the other tracks stay).
    function clearTrack(x, revoke = true) {
        x.audio.pause();
        x.audio.removeAttribute('src');
        x.audio.load();
        if (x.url && revoke) URL.revokeObjectURL(x.url);
        x.url = '';
        x.name = '';
        x.file.value = '';
        x.clip.textContent = '';
        draw();
    }

    function add(label) {
        const row = document.createElement('div');
        row.className = 'track';
        row.innerHTML = '<div><strong></strong><input type="file" accept="audio/*"><button type="button" data-remove>Clear</button>'
            + '<label>Mute <input type="checkbox" data-mute></label><label>Solo <input type="checkbox" data-solo></label></div>'
            + '<div><div class="lane"><div class="clip"></div><div class="head"></div></div>'
            + '<label>Offset (s) <input type="number" min="0" step="0.1" value="0" style="width:75px"></label>'
            + '<label>Volume <input type="range" min="0" max="1" step="0.01" value="1"></label></div>';
        row.querySelector('strong').textContent = label;
        const x = {
            label, audio: new Audio(), url: '', name: '', offset: 0,
            file: row.querySelector('[type=file]'), mute: row.querySelector('[data-mute]'), solo: row.querySelector('[data-solo]'),
            vol: row.querySelector('[type=range]'), off: row.querySelector('[type=number]'), clip: row.querySelector('.clip'), head: row.querySelector('.head'),
        };
        x.file.setAttribute('aria-label', label + ' audio file');
        tracks.push(x);
        q('[data-tracks]').append(row);
        x.file.onchange = () => {
            const f = x.file.files[0];
            if (!f) return;
            if (f.size > LIMIT) { status('Maximum file size is 128 MB'); x.file.value = ''; return; }
            pause();
            if (x.url) URL.revokeObjectURL(x.url);
            setTrack(x, URL.createObjectURL(f), f.name);
        };
        x.audio.onloadedmetadata = draw;
        x.audio.onerror = () => { if (x.url) status('Audio format could not be decoded'); };
        row.querySelector('[data-remove]').onclick = () => clearTrack(x);
        x.off.onchange = (e) => { x.offset = Math.max(0, Number(e.target.value) || 0); sync(true); draw(); };
        row.oninput = () => sync();
        draw();
        return x;
    }

    // Saved state for this page when auto-clear is off (object URLs stay valid while the tab is open).
    function snapshot() {
        return {
            url, name, t,
            fps: q('[data-fps]').value, unit: q('[data-unit]').value, speed: q('[data-speed]').value,
            loop: q('[data-loop]').checked, guide: q('[data-guide]').checked,
            tracks: tracks.map((x) => ({ label: x.label, url: x.url, name: x.name, offset: x.offset, mute: x.mute.checked, solo: x.solo.checked, vol: x.vol.value })),
        };
    }
    function restore(s) {
        Object.entries({ fps: s.fps, unit: s.unit, speed: s.speed }).forEach(([k, val]) => { q('[data-' + k + ']').value = val; });
        q('[data-loop]').checked = s.loop;
        q('[data-guide]').checked = s.guide;
        q('.guide').hidden = !s.guide;
        v.playbackRate = Number(s.speed);
        if (s.url) setVideo(s.url, s.name);
        s.tracks.forEach((st, i) => {
            const x = tracks[i] || add(st.label);
            x.offset = st.offset;
            x.off.value = st.offset;
            x.mute.checked = st.mute;
            x.solo.checked = st.solo;
            x.vol.value = st.vol;
            if (st.url) setTrack(x, st.url, st.name);
        });
        t = s.t || 0;
        const ready = () => jump(t);
        if (s.url) v.addEventListener('loadedmetadata', ready, { once: true });
        else ready();
    }

    TRACKS.forEach(add);
    const autoBox = q('[data-auto]');
    autoBox.checked = autoClear();
    autoBox.onchange = (e) => setAutoClear(e.target.checked);
    const onAuto = (e) => { autoBox.checked = e.detail; };
    window.addEventListener('cg1411-auto', onAuto);

    q('[data-add]').onclick = () => add('Audio ' + (tracks.length + 1));
    q('[data-video]').onchange = (e) => {
        const f = e.target.files[0];
        if (!f) return;
        if (f.size > LIMIT) { status('Maximum file size is 128 MB'); e.target.value = ''; return; }
        pause();
        if (url.startsWith('blob:')) URL.revokeObjectURL(url);
        setVideo(URL.createObjectURL(f), f.name);
        t = 0;
    };
    v.onloadedmetadata = draw;
    v.onerror = () => { if (url) status('Video format could not be decoded'); };
    q('[data-clear]').onclick = () => clearVideo();
    q('[data-clearall]').onclick = () => { clearVideo(); tracks.forEach((x) => clearTrack(x)); };
    q('[data-play]').onclick = play;
    seek.oninput = () => jump(Number(seek.value));
    p.querySelectorAll('[data-step]').forEach((b) => {
        b.onclick = () => {
            pause();
            jump(t + Number(b.dataset.step) * (q('[data-unit]').value === 'frame' ? 1 / Number(q('[data-fps]').value) : 1));
        };
    });
    q('[data-fps]').onchange = draw;
    q('[data-start]').onclick = () => jump(0);
    q('[data-end]').onclick = () => jump(duration());
    q('[data-speed]').onchange = (e) => { v.playbackRate = Number(e.target.value); sync(); };
    q('[data-guide]').onchange = (e) => { q('.guide').hidden = !e.target.checked; };
    q('[data-full]').onclick = () => {
        const r = q('.screen').requestFullscreen?.();
        if (r) r.catch(() => status('Fullscreen unavailable')); else status('Fullscreen unavailable');
    };
    // Downloads the current frame to this device only; it is not added to the project or My creations.
    q('[data-capture]').onclick = () => {
        if (!v.videoWidth) return;
        const c = document.createElement('canvas');
        c.width = v.videoWidth;
        c.height = v.videoHeight;
        c.getContext('2d').drawImage(v, 0, 0);
        c.toBlob((b) => {
            if (!b) return;
            const u = URL.createObjectURL(b), a = document.createElement('a');
            a.href = u;
            a.download = 'frame.png';
            a.click();
            setTimeout(() => URL.revokeObjectURL(u), 1000);
        });
    };

    // V1.41.2 AM-039 / AM-042: "Watch in monitor" on a version plays it here. Watching never changes which version is
    // current, linked or approved. Only the first monitor on the page answers.
    const onWatch = (e) => {
        if (document.querySelector('.cg1411') !== p || !e.detail?.url) return;
        pause();
        if (url.startsWith('blob:')) URL.revokeObjectURL(url);
        q('[data-video]').value = '';
        setVideo(e.detail.url, 'Watching ' + (e.detail.name || 'version'));
        t = 0;
        document.querySelectorAll('.cg142-watching').forEach((x) => x.classList.remove('cg142-watching'));
        if (e.detail.version) document.querySelector('[data-version="' + Number(e.detail.version) + '"]')?.classList.add('cg142-watching');
        status('Watching only — the current, linked and approved versions are unchanged.');
        p.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    window.addEventListener('cg-monitor-watch', onWatch);

    if (kept.has(key)) {
        restore(kept.get(key));
        kept.delete(key);
    }

    return {
        pause,
        // Leaving the page: clear (revoke) when auto-clear is on, otherwise keep this page's media for the return visit.
        leave() {
            pause();
            window.removeEventListener('cg1411-auto', onAuto);
            window.removeEventListener('cg-monitor-watch', onWatch);
            if (autoClear()) {
                clearVideo();
                tracks.forEach((x) => clearTrack(x));
                kept.delete(key);
            } else {
                kept.set(key, snapshot());
            }
        },
    };
}

function register(Alpine) {
    Alpine.data('cgMonitor', () => ({
        m: null,
        init() {
            this.m = monitor(this.$el);
            live.add(this.m);
        },
        destroy() {
            if (!this.m) return;
            live.delete(this.m);
            this.m.leave();
            this.m = null;
        },
    }));
}

if (window.Alpine) register(window.Alpine);
else document.addEventListener('alpine:init', () => register(window.Alpine));

// Shared with Quick Load (resources/views/livewire/media/quick-load.blade.php).
window.cg1411 = { autoClear, setAutoClear };
