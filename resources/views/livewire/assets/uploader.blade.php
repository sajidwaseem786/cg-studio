<div class="panel uploader" x-data="cgUploader({ exts: @js($extensions), maxMb: {{ $maxMb }} })">
    <div class="row between wrap">
        <h4 style="margin:0">Upload assets</h4>
        <label class="inline-field">Destination
            <select wire:model="target" :disabled="busy">
                <option value="auto">Auto by file type</option>
                @foreach ($folderOptions as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="dropzone" :class="{ drag }" @dragover.prevent="drag = true" @dragleave.prevent="drag = false"
        @drop.prevent="drag = false; add($event.dataTransfer.files)">
        <input type="file" multiple x-ref="input" hidden @change="add($event.target.files); $event.target.value = ''">
        <p><b>⇧ Drop files here</b> or <button type="button" @click="$refs.input.click()">Choose files</button></p>
        <small class="muted">Images, video, audio and documents · up to {{ $maxMb }} MB each. Files are renamed automatically; the original name stays searchable.</small>
    </div>

    <template x-if="queue.length">
        <div class="queue" aria-live="polite">
            <div class="row between">
                <small class="muted" x-text="summary()"></small>
                <button type="button" class="small" @click="clearDone()" x-show="queue.some(i => i.state === 'done')">Clear finished</button>
            </div>
            <template x-for="item in queue" :key="item.id">
                <div class="queue-item" :class="item.state">
                    <div class="row between">
                        <span class="queue-name" x-text="item.name"></span>
                        <span class="row">
                            <a x-show="item.url" :href="item.url" class="small-link">Open →</a>
                            <button type="button" class="small" x-show="item.state === 'failed' && !item.fatal" @click="retry(item)">↻ Retry</button>
                            <button type="button" class="small" x-show="['failed','done','queued'].includes(item.state)" @click="remove(item)" aria-label="Remove from queue">×</button>
                        </span>
                    </div>
                    <div class="meter"><i :style="`width:${item.progress}%`"></i></div>
                    <small x-text="item.message"></small>
                </div>
            </template>
        </div>
    </template>
</div>
