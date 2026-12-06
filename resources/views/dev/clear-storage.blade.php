<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>مسح التخزين المحلي</title>
    <meta http-equiv="Cache-Control" content="no-store">
</head>
<body>
    <p>جاري مسح localStorage و sessionStorage و IndexedDB و Cache API ثم إعادة التوجيه...</p>
    <script nonce="{{ csp_nonce() }}">
        try { localStorage.clear(); sessionStorage.clear(); } catch (e) {}
        if (typeof caches !== 'undefined' && caches.keys) {
            caches.keys().then(function(names) { names.forEach(function(n) { caches.delete(n); }); }).catch(function() {});
        }
        function go() { window.location.replace({{ json_encode($redirect) }}); }
        if (typeof indexedDB !== 'undefined' && indexedDB.databases) {
            indexedDB.databases().then(function(dbs) {
                (dbs || []).forEach(function(db) { if (db.name) indexedDB.deleteDatabase(db.name); });
                go();
            }).catch(function() { go(); });
        } else {
            try { if (indexedDB && indexedDB.deleteDatabase) indexedDB.deleteDatabase('offline'); } catch (e) {}
            go();
        }
    </script>
</body>
</html>
