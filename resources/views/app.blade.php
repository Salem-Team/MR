@php
$__cspNonce = function_exists('csp_nonce') ? csp_nonce() : '';
$__appLocale = app()->getLocale();
$__isRtlLocale = in_array($__appLocale, ['ar', 'he', 'fa', 'ur'], true);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $__appLocale) }}" dir="{{ $__isRtlLocale ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        {{-- لطلبات fetch (تصدير التقارير عبر POST) مع Laravel VerifyCsrfToken — يُكمّل كوكي XSRF --}}
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- بادئة تطبيق Laravel (مجلد فرعي على الخادم) — لـ fetch المطلق؛ لا تُستخدم import.meta.env.BASE_URL من Vite (/build/) --}}
        <meta name="crm-app-base-path" content="{{ request()->getBasePath() }}">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        {{-- CSP: script-src uses nonce (strict); style-src allows unsafe-inline for Vuetify. Expose nonce for any legacy use. --}}
        <script nonce="{{ $__cspNonce }}">
        (function(){ var n = "{{ $__cspNonce }}"; if (n) window.__CSP_NONCE__ = n; })();
        </script>
        {{-- منع تسجيل unload listeners المهملة (deprecated): يقاطع أي مكتبة (pusher, leaflet, etc.)
             تحاول استخدام addEventListener('unload') — حتى من الكاش القديم للمتصفح --}}
        <script nonce="{{ $__cspNonce }}">
        (function(){
          try{
            var _origAEL=EventTarget.prototype.addEventListener;
            EventTarget.prototype.addEventListener=function(type,fn,opts){
              if(type==='unload'){
                // بدّل unload → pagehide (المعادل الحديث)
                return _origAEL.call(this,'pagehide',fn,opts);
              }
              return _origAEL.call(this,type,fn,opts);
            };
          }catch(e){}
        })();
        </script>
        @php
            $__echoRaw = config('broadcasting.echo_client_enabled');
            if ($__echoRaw === null || $__echoRaw === '') {
                // محلياً/اختبارات: لا محاولات WebSocket حتى لا تظهر أخطاء ws://localhost:8080 بدون Reverb.
                // للتفعيل: BROADCAST_ECHO_CLIENT=true في .env مع تشغيل php artisan reverb:start
                if (in_array(config('app.env'), ['local', 'testing'], true)) {
                    $__crmEchoClientEnabled = false;
                } else {
                    $__crmEchoClientEnabled = config('broadcasting.default') === 'reverb'
                        && filled((string) config('broadcasting.connections.reverb.key'));
                }
            } else {
                $__crmEchoClientEnabled = filter_var($__echoRaw, FILTER_VALIDATE_BOOLEAN);
            }
        @endphp
        <script nonce="{{ $__cspNonce }}">window.__crmEchoClientEnabled = @json($__crmEchoClientEnabled);</script>
        {{-- منع طلبات Google Analytics / GTM / GA4 MP جذرياً: لا يُستدعى الشبكة → لا ERR_BLOCKED_BY_CLIENT في أدوات التطبيق. --}}
        <script nonce="{{ $__cspNonce }}">
        (function(){
          function resolveUrl(input){
            if(input==null||input===undefined) return '';
            try{
              if(typeof input==='string') return input;
              if(typeof URL!=='undefined'&&input instanceof URL) return input.href;
              if(typeof Request!=='undefined'&&input instanceof Request) return input.url||'';
              if(typeof input==='object'){
                if(typeof input.url==='string') return input.url;
                if(typeof input.href==='string') return input.href;
              }
              return String(input);
            }catch(e){ return String(input); }
          }
          function isAnalyticsUrl(raw){
            var u=(resolveUrl(raw)||'').toLowerCase();
            if(!u) return false;
            if(u.indexOf('google-analytics.com')!==-1) return true;
            if(u.indexOf('analytics.google.com')!==-1) return true;
            if(u.indexOf('googletagmanager.com')!==-1) return true;
            if(u.indexOf('www.google.com/ccm/collect')!==-1) return true;
            if(u.indexOf('/mp/collect')!==-1) return true;
            if(u.indexOf('/g/collect')!==-1) return true;
            if(u.indexOf('measurement_id=')!==-1) return true;
            if(u.indexOf('api_secret=')!==-1) return true;
            if(u.indexOf('tid=')!==-1&&(u.indexOf('google')!==-1||u.indexOf('analytics')!==-1||u.indexOf('collect')!==-1)) return true;
            return false;
          }
          if(window.fetch){
            var origFetch=window.fetch;
            window.fetch=function(input,init){
              if(isAnalyticsUrl(input)) return Promise.resolve(new Response('',{status:204,statusText:'No Content'}));
              return origFetch.call(this,input,init);
            };
          }
          var origOpen=XMLHttpRequest.prototype.open;
          var origSend=XMLHttpRequest.prototype.send;
          XMLHttpRequest.prototype.open=function(method,url){
            this._gaUrl=isAnalyticsUrl(url);
            return origOpen.apply(this,arguments);
          };
          XMLHttpRequest.prototype.send=function(body){
            if(this._gaUrl){
              var self=this;
              setTimeout(function(){
                try{ self.readyState=4; self.status=204; self.responseText=''; if(self.onreadystatechange) self.onreadystatechange(); }catch(e){}
                try{ if(self.onload) self.onload(); }catch(e){}
              },0);
              return;
            }
            return origSend.apply(this,arguments);
          };
          if(navigator.sendBeacon){
            var origBeacon=navigator.sendBeacon.bind(navigator);
            navigator.sendBeacon=function(url,data){
              if(isAnalyticsUrl(url)) return true;
              return origBeacon(url,data);
            };
          }
          // بكسل التتبع (new Image().src = …) — يقلل طلبات mp/collect الظاهرة في Network عند سكربتات طرف ثالث
          try {
            var imgProto = typeof HTMLImageElement !== 'undefined' ? HTMLImageElement.prototype : null;
            var desc = imgProto ? Object.getOwnPropertyDescriptor(imgProto, 'src') : null;
            if (desc && desc.set && desc.get) {
              Object.defineProperty(imgProto, 'src', {
                configurable: true,
                enumerable: desc.enumerable,
                get: function () { return desc.get.call(this); },
                set: function (v) {
                  if (typeof v === 'string' && isAnalyticsUrl(v)) {
                    desc.set.call(this, 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
                    return;
                  }
                  desc.set.call(this, v);
                },
              });
            }
          } catch (e) {}
        })();
        </script>
        {{-- كاش تلقائي: في الإنتاج نسمح بالكاش، في التطوير نمنعه لظهور التعديلات --}}
        @if(config('app.debug'))
        <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
        <meta http-equiv="Pragma" content="no-cache">
        <meta http-equiv="Expires" content="0">
        @else
        <meta http-equiv="Cache-Control" content="public, max-age=3600">
        @endif
        {{-- فلتر الكونسول + unhandledrejection: إخفاء رسائل تحليلات محجوبة (ERR_BLOCKED_BY_CLIENT / google-analytics) وجميع رسائل الإضافات/الشبكة غير المهمة --}}
        <script nonce="{{ $__cspNonce }}">
        (function(){
          var origLog=console.log,origWarn=console.warn,origError=console.error,origDebug=console.debug;
          function msgStr(a){ try { var x=a; if(typeof x==='string')return x; if(x&&typeof x.message==='string')return x.message; if(x&&x.reason&&typeof x.reason.message==='string')return x.reason.message; if(x===null||x===undefined)return ''; return String(x); } catch(e){ return ''; } }
          function skip(args){ try { var s=''; for(var i=0;i<args.length;i++){ var a=args[i]; s+=msgStr(a); try{ if(a&&typeof a==='object'&&a.stack) s+=String(a.stack); }catch(e2){} } s=s.toLowerCase(); return s.indexOf('feature_collector')!==-1||(s.indexOf('deprecated parameters')!==-1&&s.indexOf('initialization')!==-1)||s.indexOf('deferred dom node')!==-1||s.indexOf('could not be resolved to a valid node')!==-1||s.indexOf('node cannot be found in the current page')!==-1||s.indexOf('browser logger active')!==-1||s.indexOf('mcp server detected')!==-1||s.indexOf('suspense')!==-1||s.indexOf('experimental feature')!==-1||s.indexOf('api will likely change')!==-1||s.indexOf('slow network')!==-1||s.indexOf('fallback font')!==-1||s.indexOf('intervention')!==-1||s.indexOf('receiving end does not exist')!==-1||s.indexOf('could not establish connection')!==-1||s.indexOf('runtime.lasterror')!==-1||s.indexOf('unchecked')!==-1||s.indexOf('lasterror')!==-1||(s.indexOf('preloaded')!==-1&&s.indexOf('not used')!==-1)||s.indexOf('err_blocked_by_client')!==-1||s.indexOf('blocked_by_client')!==-1||s.indexOf('net::err_blocked')!==-1||s.indexOf('err_network_changed')!==-1||s.indexOf('network_changed')!==-1||s.indexOf('throttled')!==-1&&s.indexOf('background')!==-1||s.indexOf('failed to load resource')!==-1||s.indexOf('failed to send logs')!==-1||s.indexOf('flushlogs')!==-1||s.indexOf('google-analytics')!==-1||s.indexOf('googletagmanager')!==-1||s.indexOf('mp/collect')!==-1||s.indexOf('measurement_id')!==-1||s.indexOf('api_secret')!==-1||s.indexOf('academia-')!==-1||s.indexOf('academia')!==-1||s.indexOf('reportcustomevent')!==-1||s.indexOf('request aborted')!==-1||s.indexOf('axioserror')!==-1||(s.indexOf('aborted')!==-1&&s.indexOf('axios')!==-1)||(s.indexOf('mapbox')!==-1&&s.indexOf('invalid')!==-1&&s.indexOf('token')!==-1)||(s.indexOf('mapbox')!==-1&&s.indexOf('missing')!==-1)||(s.indexOf('post')!==-1&&s.indexOf('/collect')!==-1)||s.indexOf('409')!==-1||s.indexOf('conflict')!==-1; } catch(e){ return false; } }
          var c=console; var f={log:function(){try{if(!skip(arguments))origLog.apply(c,arguments)}catch(e){origLog.apply(c,arguments)}},warn:function(){try{if(!skip(arguments))origWarn.apply(c,arguments)}catch(e){origWarn.apply(c,arguments)}},error:function(){try{if(!skip(arguments))origError.apply(c,arguments)}catch(e){origError.apply(c,arguments)}},debug:origDebug?function(){try{if(!skip(arguments))origDebug.apply(c,arguments)}catch(e){origDebug.apply(c,arguments)}}:undefined,info:function(){try{if(!skip(arguments))(origLog).apply(c,arguments)}catch(e){origLog.apply(c,arguments)}}};
          try{['log','warn','error','info','debug'].forEach(function(k){if(f[k])console[k]=f[k]});}catch(e){}
          window.addEventListener('unhandledrejection',function(e){
            // undefined/null rejection — غالباً من analytics أو academia أو Inertia navigation
            if(e.reason===undefined||e.reason===null){ e.preventDefault(); e.stopPropagation(); return; }
            var m=(e.reason&&(e.reason.message||(e.reason.toString&&e.reason.toString()))||'').toLowerCase();
            var u=(e.reason&&(e.reason.url||e.reason.filename)||'').toLowerCase();
            var stack=(e.reason&&e.reason.stack||'').toLowerCase();
            if((u.indexOf('5173')!==-1&&u.indexOf('.vite/deps')!==-1)||(stack.indexOf('5173')!==-1&&stack.indexOf('.vite/deps')!==-1)||(m.indexOf('dynamically imported module')!==-1&&(stack.indexOf('5173')!==-1||u.indexOf('5173')!==-1||m.indexOf('5173')!==-1))){
              try{
                e.preventDefault();
                e.stopPropagation();
                var vaKey='vite_504_attempts';
                var n=parseInt(sessionStorage.getItem(vaKey)||'0',10)||0;
                if(n<1){ sessionStorage.setItem(vaKey,'1'); location.reload(); return; }
                if(n<2){ sessionStorage.setItem(vaKey,'2'); var ru=new URL(location.href); ru.searchParams.set('_strip_vite_hot','1'); location.replace(ru.toString()); return; }
              }catch(x){}
            }
            if(m.indexOf('receiving end does not exist')!==-1||m.indexOf('could not establish connection')!==-1||m.indexOf('failed to send logs')!==-1||m.indexOf('flushlogs')!==-1||m.indexOf('blocked_by_client')!==-1||m.indexOf('err_blocked_by_client')!==-1||m.indexOf('err_network_changed')!==-1||m.indexOf('network_changed')!==-1||m.indexOf('failed to fetch')!==-1||m.indexOf('network request failed')!==-1||m.indexOf('loading chunk')!==-1||m.indexOf('request aborted')!==-1||m.indexOf('axioserror')!==-1||(m.indexOf('aborted')!==-1&&m.indexOf('axios')!==-1)||m.indexOf('409')!==-1||m.indexOf('conflict')!==-1||m.indexOf('deferred dom node')!==-1||m.indexOf('could not be resolved to a valid node')!==-1||m.indexOf('node cannot be found in the current page')!==-1||m.indexOf('feature_collector')!==-1||m.indexOf('reportcustomevent')!==-1||u.indexOf('google-analytics')!==-1||u.indexOf('googletagmanager')!==-1||u.indexOf('mp/collect')!==-1||u.indexOf('measurement_id')!==-1||u.indexOf('feature_collector')!==-1||stack.indexOf('google-analytics')!==-1||stack.indexOf('mp/collect')!==-1||stack.indexOf('academia-')!==-1||stack.indexOf('academia')!==-1||stack.indexOf('reportcustomevent')!==-1||stack.indexOf('feature_collector')!==-1){ e.preventDefault(); e.stopPropagation(); return; }
          }, true);
          window.addEventListener('error',function(ev){
            var msg=(ev.message||'').toLowerCase();
            var src=(ev.filename||(ev.target&&ev.target.src)||'').toLowerCase();
            if(src.indexOf('feature_collector')!==-1||msg.indexOf('deferred dom node')!==-1||msg.indexOf('could not be resolved to a valid node')!==-1||msg.indexOf('node cannot be found in the current page')!==-1){ ev.preventDefault(); ev.stopPropagation(); return false; }
            if(msg.indexOf('blocked')!==-1||(msg.indexOf('collect')!==-1&&msg.indexOf('err')!==-1)){ ev.preventDefault(); ev.stopPropagation(); return false; }
            if((src.indexOf(':5173')!==-1&&src.indexOf('.vite/deps')!==-1)||msg.indexOf('outdated optimize dep')!==-1||(msg.indexOf('504')!==-1&&src.indexOf('5173')!==-1)){
              try{
                var vaKey='vite_504_attempts';
                var n=parseInt(sessionStorage.getItem(vaKey)||'0',10)||0;
                if(n<1){ sessionStorage.setItem(vaKey,'1'); location.reload(); return false; }
                if(n<2){ sessionStorage.setItem(vaKey,'2'); var ru=new URL(location.href); ru.searchParams.set('_strip_vite_hot','1'); location.replace(ru.toString()); return false; }
              }catch(x){}
              return false;
            }
            if((ev.target&&ev.target.tagName==='SCRIPT')||(src&&src.indexOf('/build/')!==-1)){
              var key='network_error_reload_at';
              var now=Date.now();
              var last=0;
              try{ last=parseInt(sessionStorage.getItem(key),10)||0; }catch(e){}
              if(!last||now-last>60000){
                try{ sessionStorage.setItem(key,String(now)); }catch(e){}
                location.reload();
                return;
              }
              var banner=document.getElementById('network-error-banner');
              if(!banner){
                banner=document.createElement('div');
                banner.id='network-error-banner';
                banner.className='app-network-error-banner';
                var span=document.createElement('span');
                span.textContent='انقطع الاتصال أو تغيّرت الشبكة. حدّث الصفحة للمتابعة.';
                banner.appendChild(span);
                var btn=document.createElement('button');
                btn.type='button';
                btn.className='app-network-error-btn';
                btn.textContent='تحديث';
                btn.onclick=function(){
                  var finish=function(){ try{ sessionStorage.removeItem('network_error_reload_at'); }catch(e){} location.reload(); };
                  try{
                    var tasks=[];
                    if(navigator.serviceWorker&&navigator.serviceWorker.getRegistrations){
                      tasks.push(navigator.serviceWorker.getRegistrations().then(function(rs){
                        return Promise.all(rs.map(function(r){ return r.unregister(); }));
                      }));
                    }
                    if(window.caches&&caches.keys){
                      tasks.push(caches.keys().then(function(ks){
                        return Promise.all(ks.map(function(k){ return caches.delete(k); }));
                      }));
                    }
                    if(tasks.length){ Promise.all(tasks).then(finish).catch(finish); }
                    else finish();
                  }catch(e){ finish(); }
                };
                banner.appendChild(btn);
                document.body.appendChild(banner);
              }
            }
          }, true);
          window.addEventListener('load',function(){ try{ if(String(location.search).indexOf('_strip_vite_hot')===-1) sessionStorage.removeItem('vite_504_attempts'); }catch(e){} });
        })();
        </script>
        {{-- أعلاه: meta csrf-token لـ fetch؛ Inertia يستخدم أيضاً كوكي XSRF-TOKEN --}}
        <title>{{ branding()->websiteTitle() }}</title>
        <meta name="application-name" content="{{ branding()->displayName() }}">
        <meta name="description" content="{{ branding()->websiteDescription() ?: config('seo.default_description') }}">
        <meta name="keywords" content="{{ config('seo.default_keywords') }}">
        <link rel="canonical" href="{{ url()->current() }}">
        <meta name="theme-color" content="{{ branding()->colors()['theme_color_dark'] ?? branding()->secondaryColor() }}">
        <link rel="manifest" href="{{ url('/branding/manifest.webmanifest') }}">
        {{-- Favicon --}}
        <link rel="icon" href="{{ branding()->faviconUrl() }}">
        <link rel="shortcut icon" href="{{ branding()->faviconUrl() }}">
        {{-- Open Graph (default; pages may override via Inertia Head) --}}
        <meta property="og:type" content="{{ config('seo.og_type', 'website') }}">
        <meta property="og:site_name" content="{{ branding()->websiteTitle() }}">
        <meta property="og:title" content="{{ branding()->websiteTitle() }}">
        <meta property="og:description" content="{{ branding()->websiteDescription() ?: config('seo.default_description') }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ branding()->logoLightAbsoluteUrl() }}">
        <meta property="og:image:width" content="{{ config('seo.og_image_width', 512) }}">
        <meta property="og:image:height" content="{{ config('seo.og_image_height', 512) }}">
        <meta property="og:locale" content="{{ config('seo.og_locale', 'ar_EG') }}">
        {{-- Twitter Card --}}
        <meta name="twitter:card" content="{{ config('seo.twitter_card', 'summary_large_image') }}">
        <meta name="twitter:title" content="{{ branding()->websiteTitle() }}">
        <meta name="twitter:description" content="{{ branding()->websiteDescription() ?: config('seo.default_description') }}">
        <meta name="twitter:image" content="{{ branding()->logoLightAbsoluteUrl() }}">
        {{-- Schema.org Organization (JSON-LD) — مصدر مركزي من SeoService / branding --}}
        @php
            try {
                $orgJson = app(\App\Services\Seo\SeoService::class)->organizationAccountingNode();
                $orgJson['@context'] = 'https://schema.org';
            } catch (\Throwable $e) {
                $orgJson = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => branding()->displayName()];
            }
        @endphp
        <script type="application/ld+json" nonce="{{ $__cspNonce }}">@json($orgJson)</script>
        {{-- ROOTK white-label injection markers (anti-FOUC CSS + logo overrides) --}}
        <!-- ROOTK_TENANT_BRANDING_START -->
        <style id="rootk-branding-vars" nonce="{{ $__cspNonce }}">{!! branding()->cssVariablesBlock() !!}</style>
        <!-- ROOTK_TENANT_BRANDING_END -->
        {{-- CSP: utility classes for JS-created UI (no inline styles) — avoids "Applying inline style violates CSP" --}}
        <style id="app-critical-utilities" nonce="{{ $__cspNonce }}">
          .app-network-error-banner { position: fixed; top: 0; left: 0; right: 0; background: #b45309; color: #fff; padding: 12px 16px; padding-top: max(12px, env(safe-area-inset-top, 0px)); padding-left: max(16px, env(safe-area-inset-left, 0px)); padding-right: max(16px, env(safe-area-inset-right, 0px)); text-align: center; z-index: 99999; display: flex; align-items: center; justify-content: center; gap: 12px; flex-wrap: wrap; font-size: 14px; touch-action: manipulation; }
          .app-network-error-banner .app-network-error-btn { padding: 6px 16px; min-height: 44px; background: #fff; color: #b45309; border: none; border-radius: 6px; cursor: pointer; font-weight: 600; touch-action: manipulation; }
          .app-vite-setup-required { position: fixed; bottom: 0; left: 0; right: 0; background: #b45309; color: #fff; padding: 12px 16px; text-align: center; font-size: 14px; z-index: 9999; display: flex; align-items: center; justify-content: center; gap: 12px; flex-wrap: wrap; }
          .app-vite-setup-required .app-vite-dismiss-btn { background: rgba(255,255,255,0.25); border: none; color: #fff; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 13px; }
          .app-util-hidden { display: none !important; }
        </style>
        {{-- Theme: قبل Vue — يمنع وميضاً. المفتاح = themeConfig.app.themeStorageKey. الافتراضي دائماً فاتح إلا إذا خزّن المستخدم صراحةً dark/light/system. --}}
        <script nonce="{{ $__cspNonce }}" id="app-theme-init">
          (function() {
            var key = 'app-ui-theme-v1';
            var defaultTheme = 'light';
            try {
              try { localStorage.removeItem('app-theme'); } catch (e0) {}
              var stored = localStorage.getItem(key);
              var effective;
              if (stored === 'dark' || stored === 'light') effective = stored;
              else if (stored === 'system') effective = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
              else effective = defaultTheme;
              var root = document.documentElement;
              root.classList.remove('v-theme--light', 'v-theme--dark', 'dark');
              root.classList.add('v-theme--' + effective);
              if (effective === 'dark') root.classList.add('dark');
              root.setAttribute('data-theme', effective);
              /* Theme engine — قبل Vue/Vuetify: يمنع شاشة سوداء إذا تعطّلت قيم ‎--v-theme-*‎ */
              var surf = effective === 'dark'
                ? { bg: '#0f172a', text: '#f1f5f9', card: '#1e293b', border: '#334155', chrome: '#1e293b' }
                : { bg: '#ffffff', text: '#0f172a', card: '#f8fafc', border: '#e2e8f0', chrome: '#ffffff' };
              try {
                root.style.setProperty('--bg', surf.bg);
                root.style.setProperty('--text', surf.text);
                root.style.setProperty('--card', surf.card);
                root.style.setProperty('--border', surf.border);
                root.style.setProperty('--app-chrome-bg', surf.chrome);
              } catch (e1) {}
              function syncBodyTheme() {
                try {
                  var b = document.body;
                  if (!b) return;
                  b.setAttribute('data-theme', effective);
                  b.classList.remove('v-theme--light', 'v-theme--dark');
                  b.classList.add('v-theme--' + effective);
                  try {
                    b.style.setProperty('--bg', surf.bg);
                    b.style.setProperty('--text', surf.text);
                    b.style.setProperty('--card', surf.card);
                    b.style.setProperty('--border', surf.border);
                    b.style.setProperty('--app-chrome-bg', surf.chrome);
                  } catch (e3) {}
                } catch (e2) {}
              }
              if (document.body) syncBodyTheme();
              else document.addEventListener('DOMContentLoaded', syncBodyTheme);
            } catch (e) {}
          })();
        </script>

        {{-- خطوط Cairo + Inter تُحمَّل من الحزمة (@fontsource) عبر Vite — لا اعتماد على CDN (لا فشل stylesheet) --}}

        <!-- Scripts: إن وجد hot و خادم Vite شغال نحمّل منه، وإلا من الـ build. VITE_USE_BUILD=true يفرض الـ build دائماً. (آمن عند فشل public_path أو ملفات مفقودة) -->
        {{-- Ziggy: يجب تمرير نفس nonce الـ CSP وإلا يُحظر السكربت المضمّن في الإنتاج --}}
        {!! app(\Tighten\Ziggy\BladeRouteGenerator::class)->generate(null, $__cspNonce !== '' ? $__cspNonce : null) !!}
        {{-- لا نُعيد parse لملف manifest الضخم هنا: فشل json_decode أو ذاكرة منخفضة كان يُسقط hasBuild=false فيحمّل 5173 بدون خادم → صفحة بلا تنسيق. Laravel يتحقق من المanifest داخل @vite. --}}
        @php
            $viteUseBuild = config('app.vite_use_build', false);
            $hasHot = ! $viteUseBuild && is_file(public_path('hot'));
            $hasViteAssets = $hasHot || is_file(public_path('build/manifest.json'));
        @endphp
        @if ($hasViteAssets)
            @vite(['resources/js/main.js'])
            @php $__viteGlobalCss = vite_global_stylesheet_href(); @endphp
            @if ($__viteGlobalCss)
                <link rel="stylesheet" href="{{ $__viteGlobalCss }}" crossorigin>
            @endif
        @else
            {{-- Local fallback: نفس hostname الطلب + :5173 (أو VITE_DEV_ORIGIN) — يصلح عدم تحميل CSS/JS عند استخدام 127.0.0.1 بدل localhost --}}
            @if (app()->environment('local'))
                @php
                    $viteDevOrigin = env('VITE_DEV_ORIGIN');
                    if (! is_string($viteDevOrigin) || trim($viteDevOrigin) === '') {
                        $viteDevOrigin = request()->getScheme().'://'.request()->getHost().':5173';
                    } else {
                        $viteDevOrigin = rtrim($viteDevOrigin, '/');
                    }
                @endphp
                <script type="module" src="{{ $viteDevOrigin }}/@@vite/client"></script>
                <script type="module" src="{{ $viteDevOrigin }}/resources/js/main.js"></script>
            @endif
            <meta name="vite-missing" content="1">
            <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
            <meta http-equiv="Pragma" content="no-cache">
        @endif
        @inertiaHead
        
    </head>
    <body class="font-sans antialiased text-start app-body" data-built-at="{{ now()->format('Y-m-d H:i:s') }}" data-vite-mode="{{ !empty($hasHot) ? 'dev' : 'build' }}">
        @inertia
        {{-- Logo splash on every full page load; hides itself once Vue fills #app (≥0.6s so it is seen). z-index stays under the 9999 error banners. --}}
        <style nonce="{{ $__cspNonce }}">
            #app-splash { position: fixed; inset: 0; z-index: 9000; display: flex; align-items: center; justify-content: center; background: #000; }
            .app-splash-mark { position: relative; width: min(60vw, 13rem); aspect-ratio: 1; }
            .app-splash-mark img { width: 100%; height: 100%; border-radius: 50%; animation: app-splash-in .7s ease-out both; }
            .app-splash-mark::before, .app-splash-mark::after { content: ""; position: absolute; inset: -2px; border-radius: 50%; }
            .app-splash-mark::before { border: 1.5px solid rgb(255 255 255 / .25); box-shadow: 0 0 28px rgb(255 255 255 / .18); }
            .app-splash-mark::after { background: conic-gradient(transparent 280deg, #fff 350deg, transparent); -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 3px), #000 calc(100% - 2px)); mask: radial-gradient(farthest-side, transparent calc(100% - 3px), #000 calc(100% - 2px)); animation: app-splash-orbit 2.8s linear infinite; }
            @keyframes app-splash-in { from { opacity: 0; transform: scale(.92); } }
            @keyframes app-splash-orbit { to { transform: rotate(360deg); } }
            @media (prefers-reduced-motion: reduce) { .app-splash-mark img, .app-splash-mark::after { animation: none; } }
            #app:not(:empty) ~ #app-splash { opacity: 0; visibility: hidden; pointer-events: none; transition: opacity .3s .6s, visibility 0s .9s; }
            @if (\App\Support\Platform\Tenancy::brand())
            {{-- شعار المستأجر بأي شكل ولون: خلفية بيضاء وبدون قص دائري --}}
            #app-splash { background: #fff; }
            .app-splash-mark img { border-radius: 0; padding: 22%; object-fit: contain; }
            .app-splash-mark::before { border-color: rgb(0 0 0 / .1); box-shadow: none; }
            .app-splash-mark::after { background: conic-gradient(transparent 280deg, {{ branding()->get()['colors']['primary_color'] }} 350deg, transparent); }
            @endif
        </style>
        <div id="app-splash"><div class="app-splash-mark"><img src="{{ \App\Support\Platform\Tenancy::brand() ? branding()->logoLightUrl() : asset('branding/logo-splash.png') }}" alt="{{ branding()->displayName() }}" width="1024" height="1024" fetchpriority="high"></div></div>
        {{-- هدف ثابت لـ Vue Teleport (السايدبار) يقلل تعارض إضافات المتصفح مع document.body --}}
        {{-- توكنات سايدبار فاتحة عند الوضع الداكن: المحتوى يُنقل هنا على الموبايل فيجب أن يكون المنفذ يحمل نفس التوكنات --}}
        {{-- لا تستخدم aria-hidden هنا: المحتوى المنقول (السايدبار) تفاعلي ويحتاج أن يكون مرئياً لتقنيات المساعدة عند التركيز --}}
        <div id="app-sidebar-portal" class="app-sidebar-portal app-shell-light-tokens"></div>
        @if (!($hasViteAssets ?? false))
            <div id="vite-setup-required" class="app-vite-setup-required">
                <span>{{ app()->environment('local') ? 'تشغيل الفرونت مطلوب: نفّذ npm run dev أو npm run build ثم حدّث الصفحة (Ctrl+Shift+R لتفريغ الكاش).' : 'نفّذ npm run build ثم حدّث الصفحة.' }}</span>
                <button type="button" id="vite-bar-dismiss" class="app-vite-dismiss-btn" aria-label="إغلاق">إغلاق</button>
            </div>
            <script nonce="{{ $__cspNonce }}">
            (function(){
                try {
                    if (sessionStorage.getItem('vite-bar-dismissed') === '1') {
                        var el = document.getElementById('vite-setup-required');
                        if (el) el.classList.add('app-util-hidden');
                    }
                    var btn = document.getElementById('vite-bar-dismiss');
                    if (btn) btn.addEventListener('click', function(){
                        try { sessionStorage.setItem('vite-bar-dismissed', '1'); } catch(e) {}
                        var el = document.getElementById('vite-setup-required');
                        if (el) el.classList.add('app-util-hidden');
                    });
                } catch(e) {}
            })();
            </script>
        @endif
        {{-- إصلاح حرج للشاشات الصغيرة: يُحمّل آخراً ليفرض منع التمرير الأفقي وضبط السايدبار --}}
        <style id="critical-mobile-layout" nonce="{{ $__cspNonce }}">
        @media (max-width: 919px) {
            html, body { overflow-x: hidden !important; max-width: 100vw !important; width: 100% !important; touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
            #app, .v-application, .v-application__wrap { max-width: 100vw !important; overflow-x: hidden !important; min-width: 0 !important; width: 100% !important; }
            .app-layout { max-width: 100vw !important; overflow-x: hidden !important; width: 100% !important; }
            .app-layout__sidebar-wrap { width: 0 !important; min-width: 0 !important; max-width: 0 !important; flex: 0 0 0 !important; overflow: hidden !important; }
            .app-layout__main { width: 100% !important; max-width: 100vw !important; min-width: 0 !important; overflow-x: hidden !important; flex: 1 1 100% !important; }
            .v3-enterprise-layout { max-width: 100vw !important; overflow-x: hidden !important; }
            .v3-main-frame { max-width: 100% !important; overflow-x: hidden !important; min-width: 0 !important; box-sizing: border-box !important; }
            .v3-main-frame > * { max-width: 100% !important; min-width: 0 !important; overflow-x: hidden !important; box-sizing: border-box !important; }
            .v3-master-navbar { max-width: 100vw !important; width: 100% !important; box-sizing: border-box !important; }
            .navbar-inner { max-width: 100% !important; min-width: 0 !important; }
            .sidebar { width: min(280px, 92vw) !important; max-width: 300px !important; min-width: 0 !important; box-sizing: border-box !important; margin: 0 !important; }
            .sidebar:not(.sidebar--mobile-open) { visibility: hidden !important; pointer-events: none !important; }
            .sidebar.sidebar--rtl { left: auto !important; right: 0 !important; }
            .sidebar:not(.sidebar--rtl) { left: 0 !important; right: auto !important; }
        }
        .app-layout { justify-content: flex-start !important; }
        .app-layout__sidebar-wrap { margin-left: 0 !important; margin-right: 0 !important; }
        .sidebar { margin-left: 0 !important; margin-right: 0 !important; }
        </style>
        <script nonce="{{ $__cspNonce }}">
        (function(){
          try {
            var key = 'blank_app_auto_recover_v21';
            if (sessionStorage.getItem(key)) return;
            function appIsBlank(){
              var el = document.getElementById('app');
              if (!el) return true;
              return (el.innerText || '').replace(/\s+/g, '').length < 20
                && (el.innerHTML || '').replace(/\s+/g, '').length < 80;
            }
            function recover(){
              try { sessionStorage.setItem(key, '1'); } catch(e) {}
              var finish = function(){ location.reload(); };
              var tasks = [];
              if (navigator.serviceWorker && navigator.serviceWorker.getRegistrations) {
                tasks.push(navigator.serviceWorker.getRegistrations().then(function(registrations){
                  return Promise.all(registrations.map(function(registration){ return registration.unregister(); }));
                }));
              }
              if (window.caches && caches.keys) {
                tasks.push(caches.keys().then(function(keys){
                  return Promise.all(keys.map(function(cacheKey){ return caches.delete(cacheKey); }));
                }));
              }
              if (tasks.length) Promise.all(tasks).then(finish).catch(finish);
              else finish();
            }
            window.addEventListener('load', function(){
              setTimeout(function(){ if (appIsBlank()) recover(); }, 2500);
            });
          } catch(e) {}
        })();
        </script>
    </body>
</html>
