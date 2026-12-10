import { Controller } from '@hotwired/stimulus';

/*
 * Photo slider of the work page (templates/web/project/show.html.twig).
 *
 * The track is a CSS scroll-snap strip: swiping, trackpads and the no-JS case (thumbnails are #photo-N anchors)
 * work natively. This controller adds previous/next buttons, the counter, the active thumbnail, ← → keys on the
 * focused track, and follows the lightbox: the slide viewed last in full screen stays shown after closing it.
 */
export default class extends Controller {
    static targets = ['track', 'slide', 'thumbs', 'thumb', 'prev', 'next', 'counter'];

    connect() {
        this.index = 0;
        this.reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        [...this.prevTargets, ...this.nextTargets, ...this.counterTargets].forEach((el) => { el.hidden = false; });

        // The slide that fills most of the track is the current one (covers swipes and manual scrolling).
        this.observer = new IntersectionObserver((entries) => {
            const visible = entries.filter((entry) => entry.isIntersecting && entry.intersectionRatio >= 0.6);
            if (visible.length > 0) {
                this.setIndex(this.slideTargets.indexOf(visible[0].target));
            }
        }, { root: this.trackTarget, threshold: [0.6] });
        this.slideTargets.forEach((slide) => this.observer.observe(slide));

        this.update();
    }

    disconnect() {
        this.observer?.disconnect();
    }

    previous() {
        this.goTo(this.index - 1);
    }

    next() {
        this.goTo(this.index + 1);
    }

    select(event) {
        event.preventDefault(); // no jump to the #photo-N anchor: scroll only the track
        this.goTo(Number(event.currentTarget.dataset.index));
    }

    keydown(event) {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            event.key === 'ArrowLeft' ? this.previous() : this.next();
        }
    }

    // lightbox:show → the slider follows the photo opened in full screen, without animation (it is hidden).
    sync(event) {
        this.goTo(event.detail.index, 'instant');
    }

    goTo(index, behavior = null) {
        const slide = this.slideTargets[index];
        if (!slide) return;
        this.trackTarget.scrollTo({
            left: slide.offsetLeft,
            behavior: behavior ?? (this.reducedMotion.matches ? 'instant' : 'smooth'),
        });
        this.setIndex(index);
    }

    setIndex(index) {
        if (index < 0 || index === this.index) return;
        this.index = index;
        this.update();
    }

    update() {
        const count = this.slideTargets.length;
        this.counterTargets.forEach((el) => { el.textContent = `${this.index + 1} / ${count}`; });
        this.prevTargets.forEach((el) => { el.disabled = this.index === 0; });
        this.nextTargets.forEach((el) => { el.disabled = this.index === count - 1; });

        this.thumbTargets.forEach((thumb, i) => {
            if (i === this.index) {
                thumb.setAttribute('aria-current', 'true');
                this.revealThumb(thumb);
            } else {
                thumb.removeAttribute('aria-current');
            }
        });
    }

    // Keep the active thumbnail in view by scrolling the strip only (scrollIntoView could scroll the page).
    revealThumb(thumb) {
        const strip = this.thumbsTarget;
        const item = thumb.closest('li');
        const left = item.offsetLeft; // the strip is position: relative, so it is the offset parent
        if (left < strip.scrollLeft || left + item.offsetWidth > strip.scrollLeft + strip.clientWidth) {
            strip.scrollTo({ left: left - (strip.clientWidth - item.offsetWidth) / 2, behavior: 'instant' });
        }
    }
}
