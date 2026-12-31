<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** Uploads land under /storage, where the web server can execute PHP. */
class BlockExecutableUploads
{
    public function handle(Request $request, Closure $next)
    {
        foreach (Arr::flatten($request->allFiles()) as $file) {
            $ext = strtolower(trim($file->getClientOriginalExtension()));

            abort_if((bool) preg_match('/^(php\d*|phtml|phps|pht|phar|htaccess)$/', $ext), 422, 'نوع الملف غير مسموح برفعه.');
        }

        return $next($request);
    }
}
