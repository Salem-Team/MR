module.exports = {
  root: true,
  extends: ['@antfu/eslint-config-vue'],
  ignorePatterns: [
    'node_modules/**',
    'vendor/**',
    'public/build/**',
    'storage/**',
    'bootstrap/cache/**',
    'deployment/**',
    'tests/**',
    'playwright-report/**',
    'scripts/**',
    '**/*.min.js',
  ],
  rules: {
    // Vuetify data tables / lists use dynamic slot names (e.g. #item.column); the rule flags them incorrectly.
    'vue/valid-v-slot': 'off',
    // Vuetify and many components emit colon-separated event names (e.g. click:row).
    'vue/custom-event-name-casing': 'off',
    // Common in async Vue code (fire-and-forget); `void expr` is also used to satisfy no-unused-expressions.
    'no-void': 'off',
    // Template-heavy code often has concise one-liners; Pint covers PHP style.
    'max-statements-per-line': 'off',
    // Log noise: keep as warning so `npm run lint` can pass without blocking on debug leftovers.
    'no-console': 'warn',
    // `<script setup>` often references `const` below `watch` callbacks; static ordering is misleading.
    '@typescript-eslint/no-use-before-define': 'off',
    // Many Vuetify patterns bind into nested form objects passed as props.
    'vue/no-mutating-props': 'warn',
  },
}
