import process from 'node:process'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'

// vue-jsx معطّل مؤقتاً (تبعية @babel/types ناقصة على بعض بيئات Windows)
// import vueJsx from '@vitejs/plugin-vue-jsx';
import AutoImport from 'unplugin-auto-import/vite'
import Components from 'unplugin-vue-components/vite'
import { VueRouterAutoImports, getPascalCaseRouteName } from 'unplugin-vue-router'
import VueRouter from 'unplugin-vue-router/vite'
import Layouts from 'vite-plugin-vue-layouts'
import vuetify from 'vite-plugin-vuetify'

// تحميل اختياري لـ vite-svg-loader (يعتمد على svgo/css-select)
let svgLoader = null
try {
  const m = await import('vite-svg-loader')
  svgLoader = m.default
}
catch (_) {}

// تحميل اختياري لـ Vue I18n — إذا فشل (تبعيات ناقصة) البناء يستمر
let VueI18nPlugin = null
try {
  const m = await import('@intlify/unplugin-vue-i18n/vite')
  VueI18nPlugin = m.default
}
catch (_) {}

/** Chrome: `unload` listeners block bfcache and are deprecated — rewrite to `pagehide` (+ `onpagehide`). */
function rewriteUnloadToPagehide(code) {
  let n = code

  const literalPairs = [
    ['window.addEventListener(\'unload\', listener, false)', 'window.addEventListener(\'pagehide\', listener, false)'],
    ['window.addEventListener("unload", listener, false)', 'window.addEventListener("pagehide", listener, false)'],
    ['window.removeEventListener(\'unload\', listener, false)', 'window.removeEventListener(\'pagehide\', listener, false)'],
    ['window.removeEventListener("unload", listener, false)', 'window.removeEventListener("pagehide", listener, false)'],
    ['window.attachEvent(\'onunload\', listener)', 'window.attachEvent(\'onpagehide\', listener)'],
    ['window.attachEvent("onunload", listener)', 'window.attachEvent("onpagehide", listener)'],
    ['window.detachEvent(\'onunload\', listener)', 'window.detachEvent(\'onpagehide\', listener)'],
    ['window.detachEvent("onunload", listener)', 'window.detachEvent("onpagehide", listener)'],
  ]
  for (const [from, to] of literalPairs) {
    if (n.includes(from))
      n = n.split(from).join(to)
  }

  // document.unload غير قياسي؛ pagehide يُطلق على Window — نوحّد على window لتعمل المعالجات بعد الاستبدال
  n = n.replace(
    /document\.(add|remove)EventListener\(\s*(["'])unload\2\s*,/g,
    'window.$1EventListener($2pagehide$2,',
  )

  // أهداف شائعة: window / globalThis / self / top / parent
  for (const obj of ['window', 'globalThis', 'self', 'top', 'parent']) {
    const re = new RegExp(`\\b${obj}\\.(add|remove)EventListener\\(\\s*(["'])unload\\2\\s*,`, 'g')
    n = n.replace(re, `${obj}.$1EventListener($2pagehide$2,`)
  }

  // optional chaining: a?.addEventListener("unload", …)
  n = n.replace(/\?\.(add|remove)EventListener\(\s*(["'])unload\2\s*,/g, '?.$1EventListener($2pagehide$2,')

  // أي مستهدف: .addEventListener('unload', …
  n = n.replace(/\.(add|remove)EventListener\(\s*(["'])unload\2\s*,/g, '.$1EventListener($2pagehide$2,')

  // SockJS: utils.attachEvent('unload', …) أو d.attachEvent("unload", … بعد التصغير
  n = n.replace(/\.attachEvent\(\s*(["'])unload\1\s*,/g, '.attachEvent($1pagehide$1,')

  // مسار IE القديم في pusher
  n = n.replace(/\.(attach|detach)Event\(\s*(["'])onunload\2\s*,/g, '.$1Event($2onpagehide$2,')

  // تصغير esbuild: window.addEventListener("unload",a,!1)
  n = n.replace(
    /window\.(add|remove)EventListener\(\s*(["'])unload\2\s*,\s*([a-zA-Z_$][\w$]*)\s*,\s*(?:false|!1)\s*\)/g,
    'window.$1EventListener($2pagehide$2, $3, false)',
  )

  // بدون نقطة قبل addEventListener (بعض الحزم المُصغّرة)
  n = n.replace(/\b(add|remove)EventListener\s*\(\s*(["'])unload\2\s*,/g, '$1EventListener($2pagehide$2,')

  // خاصية onunload — pagehide على Window فقط
  n = n.replace(/\bdocument\.onunload\s*=/g, 'window.onpagehide=')
  n = n.replace(/\b(window|globalThis|self)\.onunload\s*=/g, '$1.onpagehide=')

  return n
}

export default defineConfig(({ command }) => {
  const isDev = command === 'serve'

  const plugins = [
    laravel({
      input: ['resources/js/main.js'],
      // Full reload عند تغيير PHP/Blade فقط — لا تضف resources/js أو resources/css حتى يعمل HMR للـ Vue/CSS
      refresh: isDev
        ? [
            'resources/views/**',
            'app/**',
            'config/**',
            'routes/**',
            'bootstrap/app.php',
          ]
        : true,
    }),
    // ضمان إنشاء public/hot دائماً عند بدء dev server — بديل موثوق لـ laravel-vite-plugin
    // على Windows أحياناً httpServer?.once("listening") لا يُنفَّذ، فنضيف fallback متعدد المستويات
    ...(isDev ? [{
      name: 'ensure-hot-file',
      configureServer(server) {
        const hotFile = path.join(process.cwd(), 'public', 'hot')
        const writeHot = () => {
          try {
            // استخدم الـ resolvedUrls أولاً، ثم الـ config، ثم القيمة الثابتة كـ fallback
            const url = server.resolvedUrls?.local?.[0]?.replace(/\/$/, '')
              ?? `http://${server.config?.server?.host ?? '127.0.0.1'}:${server.config?.server?.port ?? 5173}`
            fs.writeFileSync(hotFile, url)
          }
          catch (_) {}
        }
        // المستوى 1: بعد التهيئة مباشرةً (listening event)
        server.httpServer?.once('listening', writeHot)
        // المستوى 2: fallback بعد 2 ثانية
        setTimeout(() => { if (!fs.existsSync(hotFile)) writeHot() }, 2000)
        // المستوى 3: fallback بعد 6 ثوانٍ
        setTimeout(() => { if (!fs.existsSync(hotFile)) writeHot() }, 6000)
        // تنظيف عند إغلاق السيرفر
        const clean = () => { try { if (fs.existsSync(hotFile)) fs.rmSync(hotFile) } catch (_) {} }
        process.on('exit', clean)
        process.on('SIGINT', () => { clean(); process.exit() })
        process.on('SIGTERM', () => { clean(); process.exit() })
      },
    }] : []),
    VueRouter({
      routesFolder: 'resources/js/Pages',
      getRouteName: (routeNode) => {
        return getPascalCaseRouteName(routeNode)
          .replace(/([a-z\d])([A-Z])/g, '$1-$2')
          .toLowerCase()
      },
      beforeWriteFiles: (root) => {
        root.insert('/apps/email/:filter', '/resources/js/Pages/pages/apps/email/index.vue')
        root.insert('/apps/email/:label', '/resources/js/Pages/pages/apps/email/index.vue')
      },
    }),
    vue({
      template: {
        transformAssetUrls: {
          base: null,
          includeAbsolute: false,
        },
        compilerOptions: {
          isCustomElement: tag => tag === 'swiper-container' || tag === 'swiper-slide',
        },
      },
    }),
    // vueJsx(),
    vuetify({
      styles: {
        configFile: 'resources/assets/styles/variables/_vuetify.scss',
      },
    }),
    Layouts({
      layoutsDirs: './resources/js/layouts/',
    }),
    Components({
      dirs: ['resources/js/components', 'resources/js/@core/components', 'resources/js/views/demos'],
      dts: isDev ? 'resources/js/components.d.ts' : false,
      resolvers: [
        (componentName) => {
          if (componentName === 'VueApexCharts')
            return { name: 'default', from: 'vue3-apexcharts', as: 'VueApexCharts' }
        },
      ],
    }),
    AutoImport({
      imports: ['vue', VueRouterAutoImports, '@vueuse/core', '@vueuse/math', 'vue-i18n', 'pinia'],
      dirs: [
        './resources/js/@core/utils',
        './resources/js/@core/composable/',
        './resources/js/composables/',
        './resources/js/utils/',
        './resources/js/plugins/*/composables/*',
      ],
      vueTemplate: true,
      ignore: ['useCookies', 'useStorage', 'formatDate', 'usePermission'],
    }),
    ...(VueI18nPlugin
      ? [
          VueI18nPlugin({
            // runtimeOnly:false → full vue-i18n (message compiler). Do NOT set `include` for locale JSON here: pre-compiled AST + default compiler registration (compileToFunction) throws "Not support non-string message". Plain JSON strings + full bundler works with Vuetify merge in plugins/i18n.
            runtimeOnly: false,
            compositionOnly: true,
            strictMessage: false,
          }),
        ]
      : []),
    // pusher-js (Echo/Reverb): unload → pagehide. transform على المصدر + generateBundle احتياطي بعد الدمج/التصغير.
    {
      name: 'unload-to-pagehide-pusher-compat',
      enforce: 'pre',
      transform(code, id) {
        const norm = id.replace(/\\/g, '/')
        if (!norm.includes('node_modules'))
          return null
        if (!code.includes('unload'))
          return null
        const next = rewriteUnloadToPagehide(code)
        return next === code ? null : next
      },
      generateBundle(_options, bundle) {
        for (const chunk of Object.values(bundle)) {
          if (chunk.type !== 'chunk' || typeof chunk.fileName !== 'string' || !chunk.fileName.endsWith('.js'))
            continue
          const code = chunk.code
          // لا تعتمد على نمط واحد بعد التصغير — أي chunk يذكر unload يُعاد كتابته بأمان (الاستبدال يستهدف أنماط الاستماع فقط).
          if (!code.includes('unload'))
            continue
          const next = rewriteUnloadToPagehide(code)
          if (next !== code)
            chunk.code = next
        }
      },
    },
    ...(svgLoader ? [svgLoader()] : []),
    // Resolve flatpickr ESM: relative imports (l10n/default, ../l10n/default, ./utils/dates, etc.)
    {
      name: 'resolve-flatpickr-esm',
      async resolveId(id, importer) {
        const norm = importer && importer.replace(/\\/g, '/')
        const fromFlatpickrEsm = norm && norm.includes('flatpickr/dist/esm/')
        if (!fromFlatpickrEsm)
          return null
        const path = await import('node:path')
        const fs = await import('node:fs')
        const esmDir = fileURLToPath(new URL('./node_modules/flatpickr/dist/esm', import.meta.url))
        // l10n/default: resolve to default.js (english locale) in node_modules
        if (id === './l10n/default' || id === '../l10n/default' || id.endsWith('l10n/default')) {
          const defaultPath = path.join(esmDir, 'l10n', 'default.js')
          return fs.existsSync(defaultPath) ? defaultPath : path.join(esmDir, 'l10n', 'es.js')
        }
        const importerDir = importer ? path.dirname(importer) : esmDir
        const resolved = path.normalize(path.join(importerDir, id))
        const esmDirNorm = path.normalize(esmDir)
        if (!resolved.startsWith(esmDirNorm))
          return null
        for (const ext of ['', '.js']) {
          const full = resolved + ext
          if (fs.existsSync(full))
            return full
        }
        return null
      },
    },
    {
      name: 'resolve-tiptap-pm',
      async resolveId(id) {
        const m = /^@tiptap\/pm\/(.+)$/.exec(id)
        if (!m)
          return null
        const sub = m[1].replace(/\/$/, '')
        const base = fileURLToPath(new URL('./node_modules/@tiptap/pm', import.meta.url))
        const fs = await import('node:fs')
        const distPath = `${base}/${sub}/dist/index.js`
        const srcPath = `${base}/${sub}/index.ts`
        if (fs.existsSync(distPath))
          return distPath
        if (fs.existsSync(srcPath))
          return srcPath
        return null
      },
    },
    // حل تحميل مكونات Vuetify: الملفات مُصدّرة كـ .css لكن الحزمة تحتوي .sass
    {
      name: 'vuetify-css-to-sass',
      async resolveId(id, importer) {
        if (!importer || !id.endsWith('.css') || !id.startsWith('.'))
          return null
        if (!importer.includes('vuetify'))
          return null
        const path = await import('node:path')
        const fs = await import('node:fs')
        const dir = path.dirname(importer)
        const sassPath = path.join(dir, id.replace(/\.css$/, '.sass'))
        try {
          if (fs.existsSync(sassPath))
            return sassPath
        }
        catch (_) {}
        return null
      },
    },
  ]

  return {
    /** في dev: esnext يحافظ على import.meta.hot لـ HMR. في prod: es2018 لتوافق Firefox ESR / Safari القديم. */
    esbuild: {
      target: isDev ? 'esnext' : 'es2018',
    },
    plugins,
    define: {
      'process.env': {},
      // vue-i18n esm-bundler: without this, registerMessageCompiler(compileToFunction) runs and throws on non-string formats (nested objects, ICU from Vuetify, etc.). JIT registers `compile` which handles strings + AST.
      '__INTLIFY_JIT_COMPILATION__': true,
      '__INTLIFY_DROP_MESSAGE_COMPILER__': false,
    },
    server: {
      // 127.0.0.1 يضمن أن laravel-vite-plugin يكتب public/hot بعنوان يعمل في المتصفح (بدل 0.0.0.0 على ويندوز).
      // للاستماع على كل الواجهات: VITE_DEV_SERVER_HOST=0.0.0.0
      host:
            process.env.VITE_DEV_SERVER_HOST === 'localhost'
              ? 'localhost'
              : process.env.VITE_DEV_SERVER_HOST === '0.0.0.0'
                ? true
                : process.env.VITE_DEV_SERVER_HOST || '127.0.0.1',
      port: Number(process.env.VITE_PORT) || 5173,
      strictPort: true,
      ...(isDev && {
        /** يحمّل الـ entry قبل أول طلب متصفح — يقلّل 504 Outdated Optimize Dep عند البارد */
        warmup: {
          clientFiles: ['./resources/js/main.js'],
        },
        hmr: {
          protocol: 'ws',
          host: process.env.VITE_HMR_HOST || undefined,
          port: Number(process.env.VITE_PORT) || 5173,
          clientPort: Number(process.env.VITE_PORT) || 5173,
          overlay: true,
        },
        watch: {
          // على بعض البيئات (مثل وندوز + شبكات مشتركة) ضع VITE_USE_POLLING=1 في .env
          usePolling: process.env.VITE_USE_POLLING === '1',
          ignored: ['**/node_modules/**', '**/.git/**', '**/tests/**', '**/bootstrap/cache/**'],
        },
      }),
    },
    resolve: {
      dedupe: ['axios', '@tiptap/pm', '@inertiajs/core', '@inertiajs/vue3'],
      alias: {
        '@inertiajs/vue3': fileURLToPath(new URL('./resources/js/lib/inertia-prefetch.js', import.meta.url)),
        '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        '@themeConfig': fileURLToPath(new URL('./themeConfig.ts', import.meta.url)),
        '@core': fileURLToPath(new URL('./resources/js/@core', import.meta.url)),
        '@layouts': fileURLToPath(new URL('./resources/js/@layouts', import.meta.url)),
        '@images': fileURLToPath(new URL('./resources/assets/images/', import.meta.url)),
        '@styles': fileURLToPath(new URL('./resources/assets/styles/', import.meta.url)),
        '@configured-variables': fileURLToPath(new URL('./resources/assets/styles/variables/_template.scss', import.meta.url)),
        '@db': fileURLToPath(new URL('./resources/js/plugins/fake-api/handlers/', import.meta.url)),
        '@api-utils': fileURLToPath(new URL('./resources/js/plugins/fake-api/utils/', import.meta.url)),
        '@views': fileURLToPath(new URL('./resources/js/views', import.meta.url)),
        '@validators': fileURLToPath(new URL('./resources/js/@core/utils/validators.ts', import.meta.url)),
        // Explicit full build: unplugin-vue-i18n may still set alias; this matches `runtimeOnly: false` above.
        'vue-i18n': fileURLToPath(new URL('./node_modules/vue-i18n/dist/vue-i18n.esm-bundler.js', import.meta.url)),
        'vuetify/styles': fileURLToPath(new URL('./node_modules/vuetify/lib/styles/main.sass', import.meta.url)),
        // كل VSelect في المشروع يدعم البحث — الاستيراد الأصلي من vuetify/components/VSelect/VSelect
        'vuetify/components/VSelect': fileURLToPath(new URL('./resources/js/shims/VSelect.ts', import.meta.url)),
        // ApexCharts crashes on invalid color strings; all `vue3-apexcharts` imports use SafeVueApexCharts
        'vue3-apexcharts': fileURLToPath(new URL('./resources/js/shims/vue3-apexcharts-safe.ts', import.meta.url)),
        'vue3-apexcharts-raw': fileURLToPath(new URL('./node_modules/vue3-apexcharts/dist/vue3-apexcharts.js', import.meta.url)),
      },
    },
    build: {
      target: 'es2018',
      // vendor + maps يتجاوزان 800kB — الحد يعكس الواقع دون إخفاء مشاكل حقيقية
      chunkSizeWarningLimit: 10240,
      minify: 'esbuild',
      // false = ملف CSS واحد للإنتاج — يقلّل أخطاء «Unable to preload CSS» على الشبكة/الكاش وتحميلات الـ chunk المتزامنة
      cssCodeSplit: false,
      // Production: no source maps (smaller; avoids referencing dev-only paths). CSP-safe i18n: use compile() not compileToFunction in plugins/i18n.
      sourcemap: false,
      reportCompressedSize: false,
      cssMinify: true,
      // Inertia resolves pages via import.meta.glob → each page is a separate async chunk (lazy by route)
      rollupOptions: {
        // لا تفرض moduleSideEffects: 'no-external' — على الإنتاج كان يُسقط أجزاء من Vuetify/Inertia
        // فيُنتج شاشة بيضاء أو مكوّنات (VSelect/VMenu) بلا سلوك صحيح بعد minify.
        output: {
          manualChunks(id, { getModuleInfo }) {
            // وحدات CSS لا تدخل أي manualChunk: مع cssCodeSplit:false إجبار CSS داخل chunk
            // يجعل الـ entry يستورد الـ chunk كله eagerly (video-js.css كانت تجرّ video.js بالكامل على كل صفحة)
            if (/\.(?:css|scss|sass|less|styl)(?:\?|$)/.test(id) || id.includes('type=style'))
              return undefined

            // Helpers مشتركة صغيرة (plugin-vue:export-helper، commonjsHelpers، preload-helper):
            // كل ملفات Vue تستوردها — لو تُركت بلا chunk قد يضعها Rollup داخل chunk ضخم (مثل shiki)
            // فيستورده كل التطبيق استاتيكياً ويصبح eager بالكامل.
            // القائمة محصورة في وحدات معروفة بلا استيرادات خارجية لتجنّب circular chunks.
            if (id.includes('plugin-vue:export-helper') || id.includes('commonjsHelpers') || id.includes('vite/preload-helper') || id.includes('vite/modulepreload-polyfill'))
              return 'helpers'

            if (!id.includes('node_modules'))
              return undefined

            // اسم الحزمة الدقيق من المسار — المطابقة بـ includes كانت تسبب تطابقات خاطئة:
            // أي ملف اسمه video.js في أي حزمة كان يدخل chunk «video» فيُحمَّل eagerly على كل صفحة
            const norm = id.replace(/\\/g, '/')
            const m = norm.match(/node_modules\/(@[^/]+\/[^/]+|[^/]+)/)
            const pkg = m ? m[1] : ''

            if (pkg === 'vuetify')
              return 'vuetify'
            if (pkg.startsWith('@inertiajs/'))
              return 'inertia'
            if (pkg === 'pinia')
              return 'pinia'
            if (pkg === 'apexcharts' || pkg === 'chart.js' || pkg === 'vue-chartjs' || pkg === 'vue3-apexcharts')
              return 'charts'
            if (pkg.startsWith('@fullcalendar/'))
              return 'fullcalendar'
            if (pkg === 'vue-i18n' || pkg.startsWith('@intlify/'))
              return 'i18n'
            if (pkg.startsWith('@iconify') || pkg === '@mdi/font')
              return 'icons'
            if (pkg === 'leaflet' || pkg === 'mapbox-gl')
              return 'maps'
            // shiki: قواعد لغات + Oniguruma WASM مضمّن base64 — كان يتضخم داخل vendor (≈5MB)
            if (pkg === 'shiki' || pkg.startsWith('@shikijs/') || pkg === 'vscode-oniguruma' || pkg === 'vscode-textmate')
              return 'shiki'
            if (pkg === 'vue' || pkg.startsWith('@vue/'))
              return 'vue'
            if (pkg === 'vue-router')
              return 'vue-router'
            if (pkg.startsWith('@vueuse/'))
              return 'vueuse'
            if (pkg.startsWith('@tiptap/') || pkg.startsWith('prosemirror'))
              return 'tiptap'
            if (pkg === 'swiper')
              return 'swiper'
            if (pkg === 'shepherd.js' || pkg === 'vue-shepherd')
              return 'shepherd'
            if (pkg.startsWith('@casl/'))
              return 'casl'
            if (pkg === 'ziggy-js')
              return 'ziggy'
            if (pkg === 'axios')
              return 'axios'
            if (pkg.startsWith('@floating-ui/'))
              return 'floating-ui'
            if (pkg === 'prismjs' || pkg === 'vue-prism-component')
              return 'prism'
            if (pkg === 'flatpickr' || pkg === 'vue-flatpickr-component')
              return 'flatpickr'
            if (pkg === 'webfontloader')
              return 'webfont'
            if (pkg === 'video.js' || pkg === '@videojs-player/vue' || pkg.startsWith('videojs-') || pkg === 'mux.js' || pkg === 'm3u8-parser' || pkg === 'mpd-parser' || pkg === 'aes-decrypter' || pkg.startsWith('@videojs/')) {
              // DEBUG_CHUNKS=1: اطبع من يستورد video.js لتعقّب أي حافة eager غير متوقعة
              if (process.env.DEBUG_CHUNKS && (pkg === 'video.js' || pkg === '@videojs-player/vue')) {
                const importers = getModuleInfo(id)?.importers ?? []
                console.log(`\n[chunk-debug] ${norm.split('node_modules/').pop()}\n  <- ${importers.map(i => i.replace(/\\/g, '/').split('/').slice(-4).join('/')).join('\n  <- ')}`)
              }
              return 'video'
            }
            if (pkg === 'pusher-js' || pkg === 'laravel-echo')
              return 'realtime'
            if (pkg === 'perfect-scrollbar' || pkg === 'vue3-perfect-scrollbar')
              return 'scrollbar'
            if (pkg === 'core-js' || pkg === 'regenerator-runtime')
              return 'polyfills'
            return 'vendor'
          },
          chunkFileNames: 'assets/js/[name]-[hash].js',
          entryFileNames: 'assets/js/[name]-[hash].js',
          assetFileNames: 'assets/[ext]/[name]-[hash][extname]',
        },
      },
    },
    // تحذيرات Sass من Vuetify (if-function / legacy-js-api) — ضوضاء وليست فشل بناء
    css: {
      preprocessorOptions: {
        scss: {
          silenceDeprecations: ['legacy-js-api', 'if-function', 'global-builtin', 'import'],
        },
        sass: {
          silenceDeprecations: ['legacy-js-api', 'if-function', 'global-builtin', 'import'],
        },
      },
    },
    optimizeDeps: {
      esbuildOptions: {
        // esbuild pre-bundles deps WITHOUT running Vite plugin `transform` hooks,
        // so we must also rewrite `unload` → `pagehide` here via a native esbuild plugin.
        plugins: [
          {
            name: 'unload-to-pagehide-esbuild',
            setup(build) {
              build.onLoad({ filter: /\.(js|mjs|cjs|ts)$/ }, async args => {
                const fs = await import('node:fs/promises')
                let code
                try {
                  code = await fs.readFile(args.path, 'utf-8')
                }
                catch {
                  return undefined
                }
                if (!code.includes('unload'))
                  return undefined
                const next = rewriteUnloadToPagehide(code)
                if (next === code)
                  return undefined
                // Determine loader from extension
                const ext = args.path.split('.').pop()
                const loader = ext === 'ts' ? 'ts' : ext === 'mjs' || ext === 'cjs' ? 'js' : 'js'
                return { contents: next, loader }
              })
            },
          },
        ],
      },
      include: [
        'vue',
        'vue-router',
        'pinia',
        '@inertiajs/vue3',
        '@inertiajs/core',
        'vue-i18n',
        '@intlify/core-base',
        '@antfu/utils',
        'cookie-es',
        'axios',
        'lodash-es',
        'core-js/stable',
        'regenerator-runtime/runtime',
      ],
      exclude: ['vuetify'],
      /**
       * لا تُفعّل force في التطوير — سباقات مع المتصفح → 504 Outdated Optimize Dep.
       * مسح deps: npm run clear-cache:vite (أو CLEAR_VITE_DEPS=1 npm run dev).
       */
      force: false,
      // entries: main.js فقط — توسيع الـ glob لكل صفحات Vue كان يوسّع الاكتشاف على دفعات ويغيّر browserHash → 504.
      entries: ['./resources/js/main.js'],
    },
  }
})
