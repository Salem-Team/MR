/**
 * Cross-browser baseline: load before any app code (main.js).
 * Pairs with vite build.target es2018 for older Chromium/Firefox/Safari engines.
 */
import 'core-js/stable'
import 'regenerator-runtime/runtime'
