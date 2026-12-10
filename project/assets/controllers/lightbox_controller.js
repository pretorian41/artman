import { Controller } from '@hotwired/stimulus';

/*
 * Full-screen viewer for project photos built on the native <dialog>.
 * Without JS, links simply open the optimized photo.
 * Keyboard: ← → to navigate, Esc closes (<dialog> behavior). Swipes on mobile.
 * Dispatches "lightbox:show" {index} for every shown photo (the slider follows it).
 */
export default class extends Controller {
    static targets = ['link', 'dialog', 'image'];

    connect() {
        this.index = 0;
        this.touchStartX = null;
        this.dialogTarget.addEventListener('touchstart', (e) => { this.touchStartX = e.touches[0].clientX; }, { passive: true });
        this.dialogTarget.addEventListener('touchend', (e) => this.swipe(e), { passive: true });
    }

    open(event) {
        if (event.metaKey || event.ctrlKey || event.shiftKey) {
            return; // opening in a new tab
        }
        event.preventDefault();
        this.show(Number(event.currentTarget.dataset.index));
        this.dialogTarget.showModal();
    }

    close() {
        this.dialogTarget.close();
    }

    next() {
        this.show(this.index + 1);
    }

    previous() {
        this.show(this.index - 1);
    }

    backdrop(event) {
        if (event.target === this.dialogTarget) {
            this.close();
        }
    }

    keydown(event) {
        if (event.key === 'ArrowRight') this.next();
        if (event.key === 'ArrowLeft') this.previous();
    }

    swipe(event) {
        if (this.touchStartX === null) return;
        const delta = event.changedTouches[0].clientX - this.touchStartX;
        this.touchStartX = null;
        if (Math.abs(delta) > 50) {
            delta < 0 ? this.next() : this.previous();
        }
    }

    show(index) {
        const count = this.linkTargets.length;
        this.index = (index + count) % count;
        const link = this.linkTargets[this.index];
        this.imageTarget.src = link.href;
        this.imageTarget.alt = link.querySelector('img')?.alt ?? '';
        this.dispatch('show', { detail: { index: this.index } });
    }
}
