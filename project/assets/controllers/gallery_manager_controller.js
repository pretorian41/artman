import { Controller } from '@hotwired/stimulus';
import Sortable from 'sortablejs';

/*
 * Photo manager in the "Photos" tab of the project edit page (templates/admin/project/gallery/_manager.html.twig).
 *
 * It sits inside the edit <form>, so it owns no form and no named inputs: every action is a fetch()
 * that takes effect immediately, independently of the "Save" button.
 *  - upload: file picker or drag-and-drop onto the drop zone; one request per file with a progress bar,
 *    the server answers with the rendered gallery item;
 *  - order: drag cards (SortableJS), POST {ids} with the CSRF token in a header, reverted on error;
 *  - alt texts: saved on change (and on Enter, which would otherwise submit the edit form);
 *  - delete: after confirmation;
 *  - fresh uploads have no thumbnail until messenger-worker processes them: such items are polled and
 *    their preview is swapped in when ready.
 * The first item is the cover: its badge is shown by CSS (:first-child), so nothing to update here.
 */
const POLL_INTERVAL_MS = 2000;
const POLL_MAX_ATTEMPTS = 90; // ~3 minutes

export default class extends Controller {
    static targets = ['list', 'item', 'input', 'dropzone', 'uploads', 'status', 'empty'];
    static values = {
        uploadUrl: String,
        uploadToken: String,
        reorderUrl: String,
        reorderToken: String,
        maxBytes: Number,
        texts: Object,
    };

    connect() {
        this.queue = Promise.resolve();
        this.sortable = Sortable.create(this.listTarget, {
            animation: 150,
            handle: '[data-gallery-handle]',
            onEnd: (event) => {
                if (event.oldIndex !== event.newIndex) {
                    this.saveOrder(event);
                }
            },
        });
    }

    disconnect() {
        this.sortable?.destroy();
    }

    // Stimulus calls this for server-rendered items and for every item inserted after an upload.
    itemTargetConnected(item) {
        if (item.dataset.refreshUrl) {
            this.poll(item, 0);
        }
        this.updateEmpty();
    }

    itemTargetDisconnected() {
        this.updateEmpty();
    }

    // ---- Upload -------------------------------------------------------------

    pick() {
        this.enqueue([...this.inputTarget.files]);
        this.inputTarget.value = '';
    }

    dragOver(event) {
        if (!event.dataTransfer?.types.includes('Files')) return;
        event.preventDefault();
        this.dropzoneTarget.classList.add('is-dragover');
    }

    dragLeave(event) {
        if (!this.dropzoneTarget.contains(event.relatedTarget)) {
            this.dropzoneTarget.classList.remove('is-dragover');
        }
    }

    drop(event) {
        if (!event.dataTransfer?.files.length) return;
        event.preventDefault();
        this.dropzoneTarget.classList.remove('is-dragover');
        this.enqueue([...event.dataTransfer.files]);
    }

    enqueue(files) {
        // File types are checked by the server (it reads the content, not the extension).
        for (const file of files) {
            const row = this.uploadRow(file.name);
            if (this.maxBytesValue && file.size > this.maxBytesValue) {
                this.failRow(row, file.name, this.textsValue.tooLarge);
            } else {
                // One file at a time: keeps the order of the picked files and the server load predictable.
                this.queue = this.queue.then(() => this.upload(file, row));
            }
        }
    }

    upload(file, row) {
        return new Promise((resolve) => {
            const data = new FormData();
            data.append('_token', this.uploadTokenValue);
            data.append('files[]', file);

            // XMLHttpRequest rather than fetch(): it reports upload progress.
            const xhr = new XMLHttpRequest();
            xhr.open('POST', this.uploadUrlValue);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.responseType = 'json';
            xhr.upload.addEventListener('progress', (e) => {
                if (e.lengthComputable) row.querySelector('progress').value = e.loaded / e.total;
            });
            xhr.addEventListener('load', () => {
                const payload = xhr.response ?? {};
                (payload.items ?? []).forEach((html) => this.listTarget.insertAdjacentHTML('beforeend', html));
                if (payload.errors?.length) {
                    this.failRow(row, file.name, null, payload.errors.join(' '));
                } else if (xhr.status >= 400) {
                    this.failRow(row, file.name, payload.error || `HTTP ${xhr.status}`);
                } else {
                    row.remove();
                }
                resolve();
            });
            xhr.addEventListener('error', () => {
                this.failRow(row, file.name, this.textsValue.error.replace('%error%', 'network'));
                resolve();
            });
            xhr.send(data);
        });
    }

    uploadRow(name) {
        const row = document.createElement('li');
        row.className = 'ya-upload-item';
        const label = document.createElement('span');
        label.textContent = this.textsValue.uploading.replace('%file%', name);
        const progress = document.createElement('progress');
        progress.max = 1;
        progress.value = 0;
        row.append(label, progress);
        this.uploadsTarget.append(row);

        return row;
    }

    failRow(row, file, error, message = null) {
        row.classList.add('is-error');
        row.replaceChildren();
        const text = document.createElement('span');
        text.textContent = message ?? this.textsValue.uploadError.replace('%file%', file).replace('%error%', error);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close btn-sm';
        close.setAttribute('aria-label', '×');
        close.addEventListener('click', () => row.remove());
        row.append(text, close);
    }

    // ---- Order --------------------------------------------------------------

    async saveOrder(event) {
        const ids = this.itemTargets.map((item) => item.dataset.id);
        this.setStatus(this.textsValue.saving);

        try {
            await this.request(this.reorderUrlValue, {
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.reorderTokenValue },
                body: JSON.stringify({ ids }),
            });
            this.setStatus(this.textsValue.saved);
        } catch (error) {
            const item = event.item;
            item.remove();
            this.listTarget.insertBefore(item, this.listTarget.children[event.oldIndex] ?? null);
            this.setStatus(this.textsValue.reorderError.replace('%error%', error.message), true);
        }
    }

    // ---- Alt texts and deletion ---------------------------------------------

    saveAltOnEnter(event) {
        event.preventDefault(); // Enter must not submit the whole edit form
        this.saveAlt(event);
    }

    async saveAlt(event) {
        const item = event.target.closest('.ya-gallery-item');
        const data = new FormData();
        data.append('_token', item.dataset.token);
        item.querySelectorAll('[data-alt]').forEach((input) => data.append(input.dataset.alt, input.value));

        try {
            await this.request(item.dataset.altUrl, { body: data });
            this.setItemStatus(item, this.textsValue.altSaved);
        } catch (error) {
            this.setItemStatus(item, this.textsValue.error.replace('%error%', error.message), true);
        }
    }

    async delete(event) {
        const item = event.target.closest('.ya-gallery-item');
        if (!confirm(this.textsValue.deleteConfirm)) return;

        const data = new FormData();
        data.append('_token', item.dataset.token);
        try {
            await this.request(item.dataset.deleteUrl, { body: data });
            item.remove();
        } catch (error) {
            this.setItemStatus(item, this.textsValue.error.replace('%error%', error.message), true);
        }
    }

    // ---- Thumbnails of fresh uploads ----------------------------------------

    poll(item, attempt) {
        if (attempt >= POLL_MAX_ATTEMPTS) return;
        setTimeout(async () => {
            if (!item.isConnected) return;
            try {
                const response = await fetch(item.dataset.refreshUrl, { headers: { Accept: 'text/html' } });
                const fresh = response.ok ? this.parseItem(await response.text()) : null;
                if (fresh && !fresh.dataset.refreshUrl) {
                    // Swap only the preview and the meta line: alt texts may already be typed in.
                    item.querySelector('.ya-gallery-media').replaceWith(fresh.querySelector('.ya-gallery-media'));
                    item.querySelector('.ya-gallery-meta').replaceWith(fresh.querySelector('.ya-gallery-meta'));
                    delete item.dataset.refreshUrl;
                    return;
                }
            } catch {
                // Network hiccup: try again on the next tick.
            }
            this.poll(item, attempt + 1);
        }, POLL_INTERVAL_MS);
    }

    parseItem(html) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();

        return template.content.querySelector('.ya-gallery-item');
    }

    // ---- Helpers ------------------------------------------------------------

    async request(url, { headers = {}, body }) {
        const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', ...headers }, body });
        if (!response.ok) {
            const payload = await response.json().catch(() => ({}));
            throw new Error(payload.error || `HTTP ${response.status}`);
        }

        return response.json().catch(() => ({}));
    }

    updateEmpty() {
        if (this.hasEmptyTarget) {
            this.emptyTarget.hidden = this.itemTargets.length > 0;
        }
    }

    setStatus(message, isError = false) {
        this.statusTarget.textContent = message;
        this.statusTarget.classList.toggle('is-error', isError);
    }

    setItemStatus(item, message, isError = false) {
        const status = item.querySelector('[data-status]');
        status.textContent = message;
        status.classList.toggle('is-error', isError);
        clearTimeout(status.timer);
        if (!isError) {
            status.timer = setTimeout(() => { status.textContent = ''; }, 2500);
        }
    }
}
