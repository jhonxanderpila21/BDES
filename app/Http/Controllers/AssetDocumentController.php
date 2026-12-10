<?php

// Declare the root HTTP controllers namespace used by routes/web.php.
namespace App\Http\Controllers;

// Import Asset model (app/Models/Asset.php) to bind parent asset records and authorize via AssetPolicy.
use App\Models\Asset;
// Import AssetDocument model (app/Models/AssetDocument.php) representing stored digital asset files.
use App\Models\AssetDocument;
// Import AuditTrailService (app/Services/AuditTrailService.php) to record document upload/removal audit logs.
use App\Services\AuditTrailService;
// Import Request to process multipart file uploads and metadata inputs.
use Illuminate\Http\Request;
// Import Gate facade to run AssetPolicy authorization checks (`uploadDocument`, `view`, `deleteDocument`).
use Illuminate\Support\Facades\Gate;
// Import Storage facade to store, stream, download, and delete files on the 'public' disk.
use Illuminate\Support\Facades\Storage;
// Import ValidationException (available for validation error handling).
use Illuminate\Validation\ValidationException;

/**
 * Manages digital documents attached to assets (manuals, warranties, invoices, deeds, certificates).
 * Connected to `assets.documents.*` routes in routes/web.php, AssetPolicy, AssetDocument model, and resources/views/asset-management/assets/show.blade.php.
 */
class AssetDocumentController extends Controller
{
    /**
     * Store an uploaded digital document for an asset.
     * Invoked by POST /assets/{asset}/documents (`assets.documents.store` in routes/web.php).
     */
    public function store(Request $request, Asset $asset)
    {
        // Enforce AssetPolicy::uploadDocument() so unauthorized or viewer/staff users receive 403.
        Gate::authorize('uploadDocument', $asset);

        // Input sanitization: strip HTML tags and trim whitespace from text inputs before validation.
        if ($request->has('title')) {
            $request->merge(['title' => strip_tags(trim($request->title))]);
        }
        if ($request->has('notes')) {
            $request->merge(['notes' => strip_tags(trim($request->notes))]);
        }

        // Validate document metadata and restrict uploads to safe file extensions under 20 MB.
        $validated = $request->validate([
            'title'         => 'required|string|max:255', // Human-readable document title shown in the asset profile.
            'document_type' => 'required|string|in:manual,warranty,registration,certificate,invoice,deed_of_donation,other', // Allowed document classifications.
            'document_file' => [
                'required', // A file must be uploaded with the form.
                'file', // Must be a valid PHP uploaded file.
                'max:20480', // 20MB max limit (value is in kilobytes).
                'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,webp,gif,txt', // Whitelisted document and image formats.
            ],
            'expiry_date'   => 'nullable|date', // Optional expiration date (e.g., warranty or registration expiry).
            'notes'         => 'nullable|string|max:1000', // Optional descriptive notes.
        ]);

        // Retrieve the UploadedFile instance from the validated request.
        $file = $request->file('document_file');
        // Extract the original filename without its extension.
        $originalBase = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        // Extract the original file extension.
        $extension = $file->getClientOriginalExtension();
        // Sanitize the filename base to alphanumeric characters, underscores, and hyphens to prevent path/header issues.
        $safeBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $originalBase);
        // Truncate the safe base name to 80 chars and append the lowercased extension for display/download naming.
        $fileName = \Illuminate\Support\Str::limit($safeBase, 80, '') . '.' . strtolower($extension);

        // Persist the uploaded file under storage/app/public/asset-documents/{asset_id} with a unique generated filename.
        $filePath = $file->store('asset-documents/' . $asset->id, 'public');

        // Create the AssetDocument database record linking file metadata and uploader to the Asset.
        $document = AssetDocument::create([
            'asset_id'      => $asset->id, // Foreign key referencing assets.id.
            'title'         => $validated['title'], // Sanitized document title.
            'document_type' => $validated['document_type'], // Selected document category.
            'file_path'     => $filePath, // Relative path on the 'public' storage disk.
            'file_name'     => $fileName, // Sanitized original filename for downloads.
            'file_size'     => $file->getSize(), // File size in bytes.
            'mime_type'     => $file->getMimeType(), // Detected MIME type used when streaming inline.
            'expiry_date'   => $validated['expiry_date'] ?? null, // Optional expiration date.
            'uploaded_by'   => auth()->id(), // ID of the authenticated User uploading the document.
            'notes'         => $validated['notes'] ?? null, // Optional sanitized notes.
        ]);

        // Record the document upload in the asset's audit trail (viewed in AssetController::show and AssetHistoryController).
        AuditTrailService::log('updated', $asset, "Document {$document->title} ({$document->document_type}) uploaded to asset details.", null, ['document_id' => $document->id, 'title' => $document->title]);

        // Redirect back to the asset detail page (`assets.show` -> AssetController::show) with a success flash message.
        return redirect()->route('assets.show', $asset)
            ->with('success', "Document {$document->title} uploaded and saved successfully!");
    }

    /**
     * Stream an asset document inline (for viewing images/PDFs in browser).
     * Invoked by GET /documents/{document}/view (`assets.documents.view` in routes/web.php).
     */
    public function view(AssetDocument $document)
    {
        // Authorize via AssetPolicy::view() against the parent asset.
        Gate::authorize('view', $document->asset);

        // Return 404 if the physical file is missing from the 'public' storage disk.
        if (!Storage::disk('public')->exists($document->file_path)) {
            abort(404, 'File not found on storage disk.');
        }

        // Strip unsafe characters from the filename before sending it in response headers.
        $safeName = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', basename($document->file_name));

        // Stream the file inline with its stored MIME type and X-Content-Type-Options: nosniff against MIME sniffing.
        return Storage::disk('public')->response($document->file_path, $safeName, [
            'Content-Type'           => $document->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Download an asset document.
     * Invoked by GET /documents/{document}/download (`assets.documents.download` in routes/web.php).
     */
    public function download(AssetDocument $document)
    {
        // Authorize via AssetPolicy::view() against the parent asset.
        Gate::authorize('view', $document->asset);

        // Return 404 if the stored file cannot be found on disk.
        if (!Storage::disk('public')->exists($document->file_path)) {
            abort(404, 'File not found on storage disk.');
        }

        // Sanitize the download filename so Content-Disposition stays safe across browsers.
        $safeDownloadName = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', basename($document->file_name));

        // Return a file download response (Content-Disposition: attachment) from the 'public' disk.
        return Storage::disk('public')->download($document->file_path, $safeDownloadName);
    }

    /**
     * Delete an asset document.
     * Invoked by DELETE /documents/{document} (`assets.documents.destroy` in routes/web.php).
     */
    public function destroy(AssetDocument $document)
    {
        // Resolve the parent Asset before deleting the document record.
        $asset = $document->asset;
        // Enforce AssetPolicy::deleteDocument() on the parent asset.
        Gate::authorize('deleteDocument', $asset);

        // Capture the document title before deletion for audit logging and the flash message.
        $title = $document->title;

        // Remove the physical file from the 'public' storage disk if it exists.
        if (Storage::disk('public')->exists($document->file_path)) {
            Storage::disk('public')->delete($document->file_path);
        }

        // Delete the AssetDocument database record.
        $document->delete();

        // Log the document removal on the parent asset's audit trail.
        AuditTrailService::log('updated', $asset, "Document [{$title}] removed from asset details.");

        // Redirect back to the asset detail view (`assets.show`) with confirmation.
        return redirect()->route('assets.show', $asset)
            ->with('success', "Document [{$title}] successfully deleted.");
    }
}
