<?php

// Controller namespace for HTTP request handlers.
namespace App\Http\Controllers;

// Eloquent model representing proof-of-cost receipt files (app/Models/Receipt.php).
use App\Models\Receipt;
// Laravel Storage facade for reading files from the configured receipt disk.
use Illuminate\Support\Facades\Storage;

/**
 * Serves and removes proof-of-cost receipt attachments across costed modules.
 * Connected to routes `receipts.show` and `receipts.destroy` in routes/web.php,
 * and linked from views such as resources/views/asset-financials/expenses.blade.php.
 */
class ReceiptController extends Controller
{
    /**
     * Stream a receipt (inline so images/PDFs open in the browser).
     * Connected to GET /receipts/{receipt} (`receipts.show`).
     */
    public function show(Receipt $receipt)
    {
        // Verify the physical receipt file still exists on Receipt::DISK before streaming.
        if (! Storage::disk(Receipt::DISK)->exists($receipt->file_path)) {
            return back()->with('error', 'The receipt file could not be found. It may have been removed.');
        }

        // Strip directory paths and unsafe characters to build a clean Content-Disposition filename.
        $safeName = preg_replace('/[^A-Za-z0-9_\.\-]/', '_', basename($receipt->file_name));

        // Stream the file inline with its stored MIME type and nosniff security header.
        return Storage::disk(Receipt::DISK)->response($receipt->file_path, $safeName, [
            'Content-Type'           => $receipt->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Remove a receipt. Only administrators or the original uploader may delete.
     * Connected to DELETE /receipts/{receipt} (`receipts.destroy`).
     */
    public function destroy(Receipt $receipt)
    {
        // Fetch the authenticated user to enforce ownership or administrator privilege.
        $user = auth()->user();
        if (! $user->isAdmin() && (int) $receipt->uploaded_by !== (int) $user->id) {
            return back()->with('error', 'You can only remove receipts that you uploaded.');
        }

        // Delete the Receipt record (and any associated cleanup handled by model hooks).
        $receipt->delete();

        // Redirect back to the calling module page with a confirmation message.
        return back()->with('success', 'Receipt successfully removed.');
    }
}

