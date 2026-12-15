@props(['fields', 'title' => '', 'attr' => null, 'scope' => null, 'mode' => null])
{{--
    Visual preset loader of the V1.23 prototype ("p20-field"), placed after a creative field (inside its <label>).
    fields: library control(s) to choose from, e.g. "asset|voice|emotion" or ["camera|size","camera|configuration"].
    attr:   for selects / radio groups whose options are keys (shot angle, movement…) — which mapped key to use.
    scope:  CSS selector of the control when it is not inside the same label (e.g. ".framing-picker").
    mode:   "append" adds the preset on a new line (default for textareas), "replace" sets it.
--}}
@php $fieldList = (array) $fields; $customUrl = route('presets.index', ['control' => $fieldList[0], 'category' => \App\Models\LibraryPreset::where('field', $fieldList[0])->value('category') ?? 'camera', 'create' => 1]); @endphp
<div class="p20-field" wire:ignore data-cgux-fields="{{ json_encode($fieldList) }}" data-cgux-label="{{ $title ?: (\App\Models\LibraryPreset::whereIn('field', $fieldList)->value('field_label') ?? 'Preset field') }}" :data-cgux-tid="tid"
     x-data="{
        tid: 'pf' + Math.random().toString(36).slice(2),
        label: '', ctl: null,
        init() {
            this.ctl = @js($scope) ? document.querySelector(@js($scope)) : this.$el.parentElement.querySelector('textarea, select, input:not([type=file]):not([type=checkbox])');
            this.sync();
            if (this.ctl && this.ctl.tagName !== 'DIV') this.ctl.addEventListener('input', () => this.sync());
            if (this.ctl) this.ctl.addEventListener('change', () => this.sync());
        },
        sync() {
            if (!this.ctl) return;
            if (this.ctl.tagName === 'SELECT') { this.label = this.ctl.selectedOptions[0]?.textContent?.trim() || ''; return; }
            if (this.ctl.tagName === 'DIV' || this.ctl.matches('.framing-picker')) { const r = this.ctl.querySelector('input:checked'); this.label = r ? (r.closest('label')?.innerText?.trim() || r.value) : ''; return; }
            this.label = (this.ctl.value || '').split('\n').pop();
        },
        open() { Livewire.dispatch('open-preset-picker', { fields: @js($fieldList), target: this.tid, title: @js($title) }); },
        apply(d) {
            if (d.target !== this.tid || !this.ctl) return;
            const attr = @js($attr);
            if (attr && this.ctl.tagName === 'INPUT') {
                const k = d.clear ? '' : d.keys?.[attr];
                if (k == null) { alert('“' + d.name + '” has no value for this field.'); return; }
                this.ctl.value = k; this.ctl.dispatchEvent(new Event('input', { bubbles: true })); this.sync(); return;
            }
            if (this.ctl.tagName === 'SELECT' || this.ctl.querySelector?.('input[type=radio]')) {
                let v = d.clear ? null : (attr ? d.keys?.[attr] : null);
                if (this.ctl.tagName === 'SELECT') {
                    if (v == null && !d.clear) { const o = [...this.ctl.options].find(o => o.textContent.trim().toLowerCase() === d.name.toLowerCase() || o.value.toLowerCase() === d.value.toLowerCase()); v = o?.value; }
                    if (v == null) { if (!d.clear) alert('“' + d.name + '” has no matching option here — choose the closest option, or add it to the notes.'); return; }
                    this.ctl.value = v; this.ctl.dispatchEvent(new Event('change', { bubbles: true }));
                } else {
                    const r = v != null && this.ctl.querySelector('input[type=radio][value=\'' + v + '\']');
                    if (!r) { if (!d.clear) alert('“' + d.name + '” has no matching shot size here.'); return; }
                    r.click();
                }
            } else {
                const append = d.mode ? d.mode !== 'replace' : (@js($mode) ? @js($mode) === 'append' : this.ctl.tagName === 'TEXTAREA');
                const cur = this.ctl.value.trim();
                this.ctl.value = d.clear ? '' : (append && cur && !cur.includes(d.value) ? cur + '\n' + d.value : d.value);
                this.ctl.dispatchEvent(new Event('input', { bubbles: true }));
            }
            this.sync();
        }
     }"
     @preset-picked.window="apply($event.detail)">
    <button type="button" class="p20-load" @click.prevent="open()">
        <span class="p20-thumb">{!! \App\Support\PresetArt::svg(\App\Models\LibraryPreset::where('field', $fieldList[0])->value('category') ?? 'story', 'Choose') !!}</span>
        <span class="p20-value"><b x-text="label || 'Select preset'"></b><small class="p20-muted" style="display:block" x-text="label ? 'Linked selection · click to change' : 'Choose visual preset'"></small></span>
        <span>⌄</span>
    </button>
    <a href="{{ $customUrl }}" wire:navigate class="btn p20-link">＋ Custom</a>
</div>
