# Material Web 2.5.0 (vendored subset)

Unbundled ESM files from the npm package `@material/web@2.5.0` (Apache-2.0, see LICENSE), limited to the
modules imported by `assets/material.js` and their relative dependencies; source-map comments removed.

Why not `importmap:require`: jsDelivr bundles every entry point on its own and inlines the package's
internal modules, so e.g. `iconbutton/icon-button.js` carries its own `md-ripple` / `md-focus-ring` and
registering them a second time throws. Served as plain files, AssetMapper resolves the relative imports
and every element is defined once. Bare imports (`lit`, `lit/*`, `tslib`) come from importmap.php.

To update or add a component: `npm pack @material/web@<version>`, unpack it, then copy the entry files
and everything they import relatively (keep the directory layout).
