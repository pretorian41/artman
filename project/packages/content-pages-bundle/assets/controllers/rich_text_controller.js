import { Controller } from '@hotwired/stimulus';
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import '../styles/rich_text.css';

/*
 * TipTap editor on top of the RichTextType textarea (content pages bundle).
 *
 * The textarea stays the source of truth for the form: it is hidden once the editor is up and receives
 * the HTML on every change. Offered markup matches RichTextSanitizer: paragraphs, H2/H3, bold, italic,
 * strike, lists, quotes, links, rules. The server sanitizes again, so a pasted document cannot sneak
 * anything else in.
 *
 * Toolbar buttons: data-action="rich-text#command" data-command="bold|italic|...".
 */
const COMMANDS = {
    bold: (c) => c.toggleBold(),
    italic: (c) => c.toggleItalic(),
    strike: (c) => c.toggleStrike(),
    h2: (c) => c.toggleHeading({ level: 2 }),
    h3: (c) => c.toggleHeading({ level: 3 }),
    paragraph: (c) => c.setParagraph(),
    bulletList: (c) => c.toggleBulletList(),
    orderedList: (c) => c.toggleOrderedList(),
    blockquote: (c) => c.toggleBlockquote(),
    hr: (c) => c.setHorizontalRule(),
    unlink: (c) => c.extendMarkRange('link').unsetLink(),
    undo: (c) => c.undo(),
    redo: (c) => c.redo(),
};

// Which toolbar buttons show the state under the cursor.
const ACTIVE = {
    bold: ['bold'],
    italic: ['italic'],
    strike: ['strike'],
    h2: ['heading', { level: 2 }],
    h3: ['heading', { level: 3 }],
    bulletList: ['bulletList'],
    orderedList: ['orderedList'],
    blockquote: ['blockquote'],
    link: ['link'],
};

export default class extends Controller {
    static targets = ['input', 'editor', 'toolbar'];
    static values = { linkPrompt: String };

    connect() {
        this.editor = new Editor({
            element: this.editorTarget,
            content: this.inputTarget.value,
            extensions: [
                StarterKit.configure({
                    heading: { levels: [2, 3] },
                    code: false,
                    codeBlock: false,
                    underline: false,
                    link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
                }),
            ],
            editorProps: {
                attributes: {
                    class: 'cp-rich-text-content',
                    'aria-label': this.inputTarget.labels?.[0]?.textContent.trim() ?? '',
                    'aria-multiline': 'true',
                    role: 'textbox',
                },
            },
            onUpdate: () => this.sync(),
            onTransaction: () => this.refreshToolbar(),
        });

        this.inputTarget.hidden = true;
        this.toolbarTarget.hidden = false;
        // A label click focuses the editor instead of the hidden textarea.
        this.inputTarget.labels?.forEach((label) => label.addEventListener('click', this.focus));
        this.refreshToolbar();
    }

    disconnect() {
        this.inputTarget.labels?.forEach((label) => label.removeEventListener('click', this.focus));
        this.editor?.destroy();
        this.inputTarget.hidden = false;
    }

    focus = (event) => {
        event.preventDefault();
        this.editor.commands.focus();
    };

    command(event) {
        const name = event.currentTarget.dataset.command;
        if ('link' === name) {
            this.link();
            return;
        }
        COMMANDS[name]?.(this.editor.chain().focus()).run();
    }

    link() {
        const current = this.editor.getAttributes('link').href ?? 'https://';
        const url = window.prompt(this.linkPromptValue, current);
        if (null === url) return; // cancelled
        const chain = this.editor.chain().focus().extendMarkRange('link');
        ('' === url.trim() ? chain.unsetLink() : chain.setLink({ href: url.trim() })).run();
    }

    sync() {
        // An empty document is "<p></p>": store nothing instead.
        this.inputTarget.value = this.editor.isEmpty ? '' : this.editor.getHTML();
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }

    refreshToolbar() {
        this.toolbarTarget.querySelectorAll('[data-command]').forEach((button) => {
            const active = ACTIVE[button.dataset.command];
            const isActive = active ? this.editor.isActive(...active) : false;
            button.classList.toggle('is-active', isActive);
            if (active) button.setAttribute('aria-pressed', String(isActive));
        });
    }
}
