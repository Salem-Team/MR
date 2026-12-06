<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ProjectAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SignedProjectAttachmentController extends Controller
{
    public function show(Request $request, ProjectAttachment $attachment): StreamedResponse|\Illuminate\Http\Response
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'Invalid or expired link.');
        }

        $disk = $attachment->storageDisk();
        if (! Storage::disk($disk)->exists($attachment->file_path)) {
            abort(404);
        }

        return Storage::disk($disk)->download($attachment->file_path, $attachment->original_filename);
    }
}
