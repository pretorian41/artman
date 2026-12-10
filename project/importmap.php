<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 *
 * @return array<string, array{    // Import name as key, description of the imported file as value
 *     path: string,               // Logical, relative or absolute path to the file
 *     type?: 'js'|'css'|'json',   // Type of the file, defaults to 'js'
 *     entrypoint?: bool,          // Whether the file is an entrypoint, for 'js' only
 * }|array{
 *     version: string,            // Version of the remote package
 *     package_specifier?: string, // Remote "package-name/path" specifier, defaults to the import name
 *     type?: 'js'|'css'|'json',
 *     entrypoint?: bool,
 * }>
 */
return [
    'app' => ['path' => './assets/app.js', 'entrypoint' => true],
    'admin' => ['path' => './assets/admin.js', 'entrypoint' => true],
    // TipTap editor of artman/content-pages-bundle (served by AssetMapper from the bundle's assets/).
    '@artman/content-pages/rich_text_controller.js' => ['path' => '@artman/content-pages/controllers/rich_text_controller.js'],
    '@hotwired/stimulus' => ['version' => '3.2.2'],
    '@symfony/stimulus-bundle' => ['path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js'],
    'sortablejs' => ['version' => '1.15.7'],
    'tslib' => ['version' => '2.8.1'],
    'lit/decorators.js' => ['version' => '3.3.3'],
    'lit' => ['version' => '3.3.3'],
    'lit/directives/class-map.js' => ['version' => '3.3.3'],
    'lit/static-html.js' => ['version' => '3.3.3'],
    '@lit/reactive-element/decorators/custom-element.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/property.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/state.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/event-options.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/query.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/query-all.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/query-async.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/query-assigned-elements.js' => ['version' => '2.1.2'],
    '@lit/reactive-element/decorators/query-assigned-nodes.js' => ['version' => '2.1.2'],
    '@lit/reactive-element' => ['version' => '2.1.2'],
    'lit-html' => ['version' => '3.3.2'],
    'lit-element/lit-element.js' => ['version' => '4.2.2'],
    'lit-html/is-server.js' => ['version' => '3.3.2'],
    'lit-html/directives/class-map.js' => ['version' => '3.3.2'],
    'lit-html/static.js' => ['version' => '3.3.2'],
    'masonry-layout' => ['version' => '4.2.2'],
    'outlayer' => ['version' => '2.1.1'],
    'get-size' => ['version' => '2.0.3'],
    'ev-emitter' => ['version' => '1.1.0'],
    'fizzy-ui-utils' => ['version' => '2.0.5'],
    'desandro-matches-selector' => ['version' => '2.0.2'],
    '@tiptap/core' => ['version' => '3.35.1'],
    '@tiptap/starter-kit' => ['version' => '3.35.1'],
    '@tiptap/pm/transform' => ['version' => '3.35.1'],
    '@tiptap/pm/commands' => ['version' => '3.35.1'],
    '@tiptap/pm/state' => ['version' => '3.35.1'],
    '@tiptap/pm/model' => ['version' => '3.35.1'],
    '@tiptap/pm/schema-list' => ['version' => '3.35.1'],
    '@tiptap/pm/view' => ['version' => '3.35.1'],
    '@tiptap/pm/keymap' => ['version' => '3.35.1'],
    '@tiptap/pm/history' => ['version' => '3.35.1'],
    '@tiptap/extension-blockquote' => ['version' => '3.35.1'],
    '@tiptap/extension-bold' => ['version' => '3.35.1'],
    '@tiptap/extension-code' => ['version' => '3.35.1'],
    '@tiptap/extension-code-block' => ['version' => '3.35.1'],
    '@tiptap/extension-document' => ['version' => '3.35.1'],
    '@tiptap/extension-hard-break' => ['version' => '3.35.1'],
    '@tiptap/extension-heading' => ['version' => '3.35.1'],
    '@tiptap/extension-horizontal-rule' => ['version' => '3.35.1'],
    '@tiptap/extension-italic' => ['version' => '3.35.1'],
    '@tiptap/extension-link' => ['version' => '3.35.1'],
    '@tiptap/extension-list' => ['version' => '3.35.1'],
    '@tiptap/extension-paragraph' => ['version' => '3.35.1'],
    '@tiptap/extension-strike' => ['version' => '3.35.1'],
    '@tiptap/extension-text' => ['version' => '3.35.1'],
    '@tiptap/extension-underline' => ['version' => '3.35.1'],
    '@tiptap/extensions' => ['version' => '3.35.1'],
    'prosemirror-transform' => ['version' => '1.12.7'],
    'prosemirror-commands' => ['version' => '1.7.2'],
    'prosemirror-state' => ['version' => '1.4.4'],
    'prosemirror-model' => ['version' => '1.25.13'],
    'prosemirror-schema-list' => ['version' => '1.6.1'],
    'prosemirror-view' => ['version' => '1.44.0'],
    'prosemirror-keymap' => ['version' => '1.2.3'],
    'prosemirror-history' => ['version' => '1.5.2'],
    '@tiptap/core/jsx-runtime' => ['version' => '3.35.1'],
    'linkifyjs' => ['version' => '4.4.0'],
    '@tiptap/pm/dropcursor' => ['version' => '3.35.1'],
    '@tiptap/pm/gapcursor' => ['version' => '3.35.1'],
    'orderedmap' => ['version' => '2.1.1'],
    'w3c-keyname' => ['version' => '2.2.8'],
    'rope-sequence' => ['version' => '1.3.4'],
    'prosemirror-dropcursor' => ['version' => '1.8.4'],
    'prosemirror-gapcursor' => ['version' => '1.4.1'],
    'prosemirror-view/style/prosemirror.min.css' => ['version' => '1.44.0', 'type' => 'css'],
    'prosemirror-gapcursor/style/gapcursor.min.css' => ['version' => '1.4.1', 'type' => 'css'],
];
