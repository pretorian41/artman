import { Controller } from '@hotwired/stimulus';

/*
 * Light/dark theme switcher on an <md-icon-button toggle> (selected = dark).
 *
 * By default the site follows the browser (prefers-color-scheme). A click forces the opposite theme
 * and remembers it in localStorage; choosing the theme the browser already prefers forgets the choice,
 * so the site goes back to following the browser. The saved theme is applied before first paint by
 * the inline script in base.html.twig (same STORAGE_KEY), this controller only keeps it in sync.
 */
const STORAGE_KEY = 'theme';
// Must match --md-sys-color-surface in app.css.
const THEME_COLORS = { light: '#fff8f6', dark: '#1a110f' };

export default class extends Controller {
    connect() {
        this.media = window.matchMedia('(prefers-color-scheme: dark)');
        this.onSystemChange = () => this.render();
        this.media.addEventListener('change', this.onSystemChange);
        this.render();
    }

    disconnect() {
        this.media.removeEventListener('change', this.onSystemChange);
    }

    toggle() {
        // md-icon-button has already flipped `selected` by the time `change` fires.
        const theme = this.element.selected ? 'dark' : 'light';
        if (theme === this.systemTheme()) {
            this.store(null);
            delete document.documentElement.dataset.theme;
        } else {
            this.store(theme);
            document.documentElement.dataset.theme = theme;
        }
        this.render();
    }

    render() {
        const theme = document.documentElement.dataset.theme || this.systemTheme();
        this.element.selected = theme === 'dark';
        // One theme-color for both media queries, so the browser UI follows the forced theme too.
        document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
            meta.content = THEME_COLORS[theme];
        });
    }

    systemTheme() {
        return this.media.matches ? 'dark' : 'light';
    }

    store(theme) {
        try {
            theme ? localStorage.setItem(STORAGE_KEY, theme) : localStorage.removeItem(STORAGE_KEY);
        } catch {
            // Storage unavailable (privacy mode): the choice lasts until the page is left.
        }
    }
}
