import './bootstrap';
import './cinematography';
import './cgux';
import './v141';
import './v1411';
import './v1412';

function setNavigationOpen(isOpen) {
    const navigation = document.getElementById('primary-navigation');
    const toggle = document.querySelector('[data-nav-toggle]');
    const backdrop = document.querySelector('[data-nav-close]');

    navigation?.classList.toggle('open', isOpen);
    toggle?.setAttribute('aria-expanded', String(isOpen));
    document.body.classList.toggle('nav-open', isOpen);

    if (backdrop instanceof HTMLButtonElement) {
        backdrop.hidden = !isOpen;
    }
}

document.addEventListener('click', (event) => {
    const target = event.target;

    if (!(target instanceof Element)) {
        return;
    }

    if (target.closest('[data-nav-toggle]')) {
        const isOpen = document.getElementById('primary-navigation')?.classList.contains('open') ?? false;
        setNavigationOpen(!isOpen);
    } else if (target.closest('[data-nav-close], #primary-navigation a')) {
        setNavigationOpen(false);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setNavigationOpen(false);
    }
});

// Upload queue for the Asset Library / Folder Explorer (Livewire\Assets\Uploader).
function registerUploader(Alpine) {
    Alpine.data('cgUploader', (cfg) => ({
        queue: [],
        drag: false,
        busy: false,
        seq: 0,

        add(files) {
            for (const file of Array.from(files)) {
                const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
                let error = null;
                if (!cfg.exts.includes(ext)) error = 'Unsupported file type.';
                else if (file.size > cfg.maxMb * 1024 * 1024) error = `Exceeds the ${cfg.maxMb} MB upload limit.`;
                else if (file.size === 0) error = 'File is empty.';
                this.queue.push({
                    id: ++this.seq, file, name: file.name, progress: 0, url: null,
                    state: error ? 'failed' : 'queued', message: error || 'Waiting…', fatal: !!error,
                });
            }
            this.run();
        },

        async run() {
            if (this.busy) return;
            this.busy = true;
            let item;
            while ((item = this.queue.find((i) => i.state === 'queued'))) {
                await this.send(item);
            }
            this.busy = false;
        },

        send(item) {
            item.state = 'uploading';
            item.message = 'Uploading…';
            return new Promise((resolve) => {
                this.$wire.upload('file', item.file, async () => {
                    item.progress = 100;
                    item.state = 'processing';
                    item.message = 'Saving and renaming…';
                    try {
                        const r = await this.$wire.store();
                        if (r && r.ok) {
                            item.state = 'done';
                            item.url = r.url;
                            item.message = `Saved as ${r.name} in ${r.folder}`;
                        } else {
                            item.state = 'failed';
                            item.fatal = !!(r && r.fatal);
                            item.message = (r && r.error) || 'Could not save this file.';
                        }
                    } catch (e) {
                        item.state = 'failed';
                        item.message = 'Server error. Please retry.';
                    }
                    resolve();
                }, () => {
                    item.state = 'failed';
                    item.message = 'Upload failed (network, timeout or server size limit). Please retry.';
                    resolve();
                }, (e) => {
                    item.progress = e.detail.progress;
                });
            });
        },

        retry(item) {
            Object.assign(item, { state: 'queued', progress: 0, message: 'Waiting…' });
            this.run();
        },

        remove(item) {
            this.queue = this.queue.filter((i) => i !== item);
        },

        clearDone() {
            this.queue = this.queue.filter((i) => i.state !== 'done');
        },

        summary() {
            const count = (s) => this.queue.filter((i) => i.state === s).length;
            return `${count('done')} saved · ${count('failed')} failed · ${count('queued') + count('uploading') + count('processing')} in progress`;
        },
    }));
}

if (window.Alpine) registerUploader(window.Alpine);
else document.addEventListener('alpine:init', () => registerUploader(window.Alpine));

// "Find a tool…" in the sidebar (prototype behaviour): hide items that do not match.
document.addEventListener('input', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-nav-search]')) {
        return;
    }
    const q = input.value.trim().toLowerCase();
    const nav = input.closest('nav');
    let shown = 0;
    nav.querySelectorAll('[data-nav-item]').forEach((a) => {
        const match = !q || a.textContent.toLowerCase().includes(q);
        a.hidden = !match;
        shown += match ? 1 : 0;
    });
    nav.querySelectorAll('.navgroup').forEach((g) => {
        g.hidden = !!q && !g.querySelector('[data-nav-item]:not([hidden])');
    });
    const empty = nav.querySelector('[data-nav-empty]');
    if (empty) empty.hidden = shown > 0;
});
import './world';
import './annotate';
import './voice-recorder';
