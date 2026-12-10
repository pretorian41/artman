import { Controller } from '@hotwired/stimulus';
import Masonry from 'masonry-layout';

/*
 * Masonry mosaic of works on the home page.
 *
 * Without JS the mosaic is a CSS multi-column layout (same look, column-wise order). With JS, Masonry
 * places tiles row by row, so the first (featured) works stay at the top. Images carry width/height,
 * so tile heights are known before the images load: no imagesLoaded pass is needed.
 */
export default class extends Controller {
    connect() {
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.element.classList.add('is-masonry');
        this.masonry = new Masonry(this.element, {
            itemSelector: '.mosaic-item',
            columnWidth: '.mosaic-sizer',
            gutter: '.mosaic-gutter',
            percentPosition: true,
            transitionDuration: reduceMotion ? 0 : '0.3s',
            // Relayout is driven by the ResizeObserver below (covers window resizes, late fonts, zoom).
            resize: false,
        });
        // Only width matters: Masonry sets the container height itself, which must not retrigger a layout.
        this.width = this.element.clientWidth;
        this.resizeObserver = new ResizeObserver(() => {
            if (this.element.clientWidth !== this.width) {
                this.width = this.element.clientWidth;
                this.masonry.layout();
            }
        });
        this.resizeObserver.observe(this.element);
    }

    disconnect() {
        this.resizeObserver?.disconnect();
        this.masonry?.destroy();
        this.element.classList.remove('is-masonry');
    }
}
