/*
 * Material Web (Material Design 3) components used on the public site.
 *
 * Pages are server-rendered Twig, so every link stays a native <a> (crawlable, works without JS);
 * Material Web primitives are attached to them: <md-ripple> (press feedback), <md-focus-ring>
 * (keyboard focus) and <md-elevation> (shadow). Without JS these elements are inert and the page
 * still looks and works fine. Full components (md-icon-button) are used only in JS-only UI
 * (lightbox, theme switcher).
 *
 * The package is vendored unbundled in assets/lib/material-web (see its README for why).
 */
import './lib/material-web/ripple/ripple.js';
import './lib/material-web/focus/md-focus-ring.js';
import './lib/material-web/elevation/elevation.js';
import './lib/material-web/icon/icon.js';
import './lib/material-web/iconbutton/icon-button.js';
import './lib/material-web/divider/divider.js';
