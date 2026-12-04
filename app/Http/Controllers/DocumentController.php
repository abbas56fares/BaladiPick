<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves an uploaded identity document.
 *
 * What this replaces took a free-form path off the URL and handed it to
 * `storage_path()`, unauthenticated, so `..` segments walked out of the storage
 * directory. Documents are now addressed by the account they belong to, and
 * only that account's owner or an admin may read one.
 *
 * New uploads land on the private disk. Files uploaded before that change are
 * still on the public disk and are served through here too, so the same
 * authorization applies to both.
 */
class DocumentController extends Controller
{
    public function show(Request $request, User $user): StreamedResponse
    {
        $viewer = $request->user();

        abort_unless($viewer->isAdmin() || $viewer->id === $user->id, 403, 'This document is not yours.');
        abort_if($user->id_document_path === null, 404, 'This account has not uploaded a document.');

        $path = $user->id_document_path;

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response(
                    $path,
                    'id-document-'.$user->id.'.'.pathinfo($path, PATHINFO_EXTENSION),
                    ['Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff']
                );
            }
        }

        abort(404, 'The stored document is missing.');
    }
}
