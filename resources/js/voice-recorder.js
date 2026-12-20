// I12 Character Voice Studio — local, free audio utilities (H00). Nothing here calls a paid service.
// Recording (MediaRecorder), input meter, quality analysis, and processing (trim, silence trim, noise gate,
// normalisation, conversion to 24 kHz mono 16-bit WAV). Originals are never modified: processing returns a new file.

const TARGET_RATE = 24000;
let ctx;
const ac = () => (ctx ??= new (window.AudioContext || window.webkitAudioContext)());

export async function decode(blob) {
    return await ac().decodeAudioData(await blob.arrayBuffer());
}

function mono(buf) {
    const out = new Float32Array(buf.length);
    for (let c = 0; c < buf.numberOfChannels; c++) {
        const d = buf.getChannelData(c);
        for (let i = 0; i < d.length; i++) out[i] += d[i] / buf.numberOfChannels;
    }
    return out;
}

const db = (v) => (v > 0 ? 20 * Math.log10(v) : -120);

/** Quality metrics used by the server-side classification (Step 06). */
export function analyse(buf) {
    const x = mono(buf), n = x.length, frame = Math.max(1, Math.round(buf.sampleRate * 0.02));
    let peak = 0, clip = 0;
    const frames = [];
    for (let i = 0; i < n; i += frame) {
        let s = 0;
        const end = Math.min(n, i + frame);
        for (let j = i; j < end; j++) {
            const a = Math.abs(x[j]);
            if (a > peak) peak = a;
            if (a >= 0.99) clip++;
            s += x[j] * x[j];
        }
        frames.push(db(Math.sqrt(s / (end - i))));
    }
    const sorted = [...frames].sort((a, b) => a - b);
    const noise = sorted[Math.floor(sorted.length * 0.1)] ?? -120;
    const silent = frames.filter((f) => f < -45).length;
    const voiced = frames.filter((f) => f >= -45);
    const rms = voiced.length ? db(Math.sqrt(voiced.reduce((a, f) => a + Math.pow(10, f / 10), 0) / voiced.length)) : -120;
    return {
        duration: +buf.duration.toFixed(2), peak: +peak.toFixed(4), clip_pct: +((clip / n) * 100).toFixed(3), rms_db: +rms.toFixed(1),
        noise_db: +noise.toFixed(1), silence_pct: +((silent / frames.length) * 100).toFixed(1), sample_rate: buf.sampleRate, channels: buf.numberOfChannels,
    };
}

/** Free local processing → new Float32Array (mono) at the source rate. */
export function process(buf, o = {}) {
    let x = mono(buf);
    const rate = buf.sampleRate, frame = Math.round(rate * 0.02);
    if (o.trimStart || o.trimEnd) {
        const a = Math.max(0, Math.round((o.trimStart || 0) * rate)), b = o.trimEnd ? Math.min(x.length, Math.round(o.trimEnd * rate)) : x.length;
        x = x.slice(a, Math.max(a, b));
    }
    const level = (i) => { let s = 0; for (let j = i; j < Math.min(x.length, i + frame); j++) s += x[j] * x[j]; return db(Math.sqrt(s / frame)); };
    if (o.gate) {
        const lv = []; for (let i = 0; i < x.length; i += frame) lv.push(level(i));
        const noise = [...lv].sort((a, b) => a - b)[Math.floor(lv.length * 0.1)] ?? -120;
        lv.forEach((l, k) => { if (l < noise + 8) for (let j = k * frame; j < Math.min(x.length, (k + 1) * frame); j++) x[j] *= 0.15; });
    }
    if (o.trimSilence) {
        const keep = [], maxGap = Math.round(0.4 * rate);
        let gap = 0;
        for (let i = 0; i < x.length; i += frame) {
            const quiet = level(i) < -45;
            gap = quiet ? gap + frame : 0;
            if (!quiet || gap <= maxGap) keep.push(x.subarray(i, Math.min(x.length, i + frame)));
        }
        // drop leading/trailing silence
        while (keep.length && db(Math.sqrt(keep[0].reduce((a, v) => a + v * v, 0) / keep[0].length)) < -45) keep.shift();
        while (keep.length && db(Math.sqrt(keep[keep.length - 1].reduce((a, v) => a + v * v, 0) / keep[keep.length - 1].length)) < -45) keep.pop();
        const out = new Float32Array(keep.reduce((a, k) => a + k.length, 0));
        let p = 0; keep.forEach((k) => { out.set(k, p); p += k.length; });
        x = out;
    }
    if (o.normalize) {
        let peak = 0; for (const v of x) peak = Math.max(peak, Math.abs(v));
        if (peak > 0) { const g = 0.89 / peak; for (let i = 0; i < x.length; i++) x[i] *= g; }
    }
    return { data: x, rate };
}

async function resample(data, rate, target = TARGET_RATE) {
    if (rate === target || !data.length) return data;
    const off = new OfflineAudioContext(1, Math.ceil((data.length * target) / rate), target);
    const b = off.createBuffer(1, data.length, rate);
    b.copyToChannel(data, 0);
    const s = off.createBufferSource(); s.buffer = b; s.connect(off.destination); s.start();
    return (await off.startRendering()).getChannelData(0);
}

export function wav(data, rate, channels = 1) {
    const bytes = new ArrayBuffer(44 + data.length * 2), v = new DataView(bytes);
    const w = (o, s) => [...s].forEach((c, i) => v.setUint8(o + i, c.charCodeAt(0)));
    w(0, 'RIFF'); v.setUint32(4, 36 + data.length * 2, true); w(8, 'WAVE'); w(12, 'fmt ');
    v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, channels, true); v.setUint32(24, rate, true);
    v.setUint32(28, rate * channels * 2, true); v.setUint16(32, channels * 2, true); v.setUint16(34, 16, true); w(36, 'data'); v.setUint32(40, data.length * 2, true);
    for (let i = 0; i < data.length; i++) v.setInt16(44 + i * 2, Math.max(-1, Math.min(1, data[i])) * 0x7fff, true);
    return new Blob([bytes], { type: 'audio/wav' });
}

/** Original capture as a lossless WAV at its native rate (recordings only). */
export function bufferToWav(buf) {
    return wav(mono(buf), buf.sampleRate);
}

export async function prepared(buf, o) {
    const p = process(buf, o);
    return wav(await resample(p.data, p.rate), TARGET_RATE);
}

export function drawWave(canvas, buf) {
    if (!canvas || !buf) return;
    const g = canvas.getContext('2d'), w = (canvas.width = canvas.clientWidth * devicePixelRatio), h = (canvas.height = canvas.clientHeight * devicePixelRatio);
    const x = mono(buf), step = Math.max(1, Math.floor(x.length / w));
    g.clearRect(0, 0, w, h); g.fillStyle = '#79dfc2';
    for (let i = 0; i < w; i++) {
        let mx = 0; for (let j = i * step; j < Math.min(x.length, (i + 1) * step); j++) mx = Math.max(mx, Math.abs(x[j]));
        const bh = Math.max(1, mx * h); g.fillRect(i, (h - bh) / 2, 1, bh);
    }
}

const MAX_RECORDING_SECONDS = 120;

/** Alpine component for microphone test (Step 03) and recording / upload (Step 05). */
window.cgVoiceRecorder = ($wire, opts = {}) => ({
    devices: [], device: '', level: 0, state: 'idle', seconds: 0, blob: null, buf: null, metrics: null, error: '', url: '',
    name: '', category: opts.category || 'neutral', transcript: opts.transcript || '', source: 'record',
    proc: { trimSilence: true, normalize: true, gate: false, trimStart: 0, trimEnd: 0 }, saving: false,
    async init() {
        try { this.devices = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'audioinput'); } catch (e) { this.devices = []; }
    },
    async start() {
        this.error = '';
        try {
            this.stream = await navigator.mediaDevices.getUserMedia({ audio: { deviceId: this.device ? { exact: this.device } : undefined, echoCancellation: false, noiseSuppression: false, autoGainControl: false } });
        } catch (e) { this.error = 'Microphone access was refused or is unavailable.'; return; }
        this.devices = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'audioinput');
        const an = ac().createAnalyser(); an.fftSize = 1024; ac().createMediaStreamSource(this.stream).connect(an);
        const arr = new Float32Array(an.fftSize);
        const tick = () => { if (this.state === 'idle') return; an.getFloatTimeDomainData(arr); this.level = Math.min(1, Math.sqrt(arr.reduce((a, v) => a + v * v, 0) / arr.length) * 4); requestAnimationFrame(tick); };
        this.chunks = []; this.rec = new MediaRecorder(this.stream);
        this.rec.ondataavailable = (e) => e.data.size && this.chunks.push(e.data);
        this.rec.onstop = async () => {
            this.stream.getTracks().forEach((t) => t.stop());
            const raw = new Blob(this.chunks, { type: this.rec.mimeType });
            await this.load(raw, 'record');
        };
        this.rec.start(); this.state = 'recording'; this.seconds = 0; this.t0 = Date.now(); tick();
        // V1.41.2 AM-023: one recording is at most 120 seconds; it stops by itself (recording is free).
        this.timer = setInterval(() => {
            if (this.state !== 'recording') return;
            this.seconds = +((Date.now() - this.t0) / 1000).toFixed(1);
            if (this.seconds >= MAX_RECORDING_SECONDS) { this.stop(); this.error = 'Recording stopped automatically at the 120-second limit.'; }
        }, 200);
    },
    pause() { this.rec?.pause(); this.state = 'paused'; this.pausedAt = Date.now(); },
    resume() { this.rec?.resume(); this.t0 += Date.now() - this.pausedAt; this.state = 'recording'; },
    stop() { clearInterval(this.timer); this.state = 'idle'; this.rec?.stop(); },
    async pick(e) { const f = e.target.files[0]; if (!f) return; if (f.size > 128 * 1024 * 1024) { this.error = 'File exceeds the 128 MB upload limit.'; return; } this.name ||= f.name.replace(/\.[^.]+$/, ''); await this.load(f, 'upload'); },
    async quick(url, name) { const r = await fetch(url); await this.load(new File([await r.blob()], name), 'quick_load'); this.name ||= name; },
    async load(blob, source) {
        this.error = ''; this.source = source; this.blob = blob;
        try { this.buf = await decode(blob); this.metrics = analyse(this.buf); } catch (e) { this.buf = null; this.metrics = null; this.error = 'The browser could not decode this audio. Convert it to WAV or MP3.'; }
        if (this.url) URL.revokeObjectURL(this.url);
        this.url = URL.createObjectURL(source === 'record' && this.buf ? bufferToWav(this.buf) : blob);
        this.proc.trimEnd = this.buf ? +this.buf.duration.toFixed(2) : 0;
        this.$nextTick(() => drawWave(this.$refs.wave, this.buf));
    },
    discard() { this.blob = null; this.buf = null; this.metrics = null; this.url = ''; },
    async save() {
        if (!this.blob) return;
        this.saving = true;
        try {
            const original = this.source === 'record' && this.buf
                ? new File([bufferToWav(this.buf)], (this.name || 'recording') + '.wav', { type: 'audio/wav' })
                : (this.blob instanceof File ? this.blob : new File([this.blob], (this.name || 'sample') + '.wav'));
            const up = (prop, file) => new Promise((ok, no) => $wire.upload(prop, file, ok, no));
            await up('recOriginal', original);
            if (this.buf) {
                const procBlob = await prepared(this.buf, this.proc);
                await up('recProcessed', new File([procBlob], (this.name || 'sample') + '-prepared.wav', { type: 'audio/wav' }));
            }
            const procMetrics = this.buf ? analyse(await decode(await prepared(this.buf, this.proc))) : null;
            await $wire.call('saveRecording', { name: this.name || 'Recording', source: this.source, category: this.category, transcript: this.transcript, metrics: this.metrics ? { ...this.metrics, ...(procMetrics ? { duration: procMetrics.duration, silence_pct: procMetrics.silence_pct } : {}) } : {}, original_metrics: this.metrics || {} });
            this.discard(); this.name = '';
        } catch (e) { this.error = 'Saving failed. Check the file size and storage, then try again.'; }
        this.saving = false;
    },
});
