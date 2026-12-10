<?php

// Declare the Eloquent model namespace for application domain entities.
namespace App\Models;

// Base Eloquent Model class providing database persistence, attributes, and casting.
use Illuminate\Database\Eloquent\Model;
// Eloquent BelongsTo relationship type for linking documents back to an Asset and uploading User.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// Storage facade (reserved/available alongside AssetDocumentController file streaming/deletion on the public disk).
use Illuminate\Support\Facades\Storage;

/**
 * Represents a digital document uploaded for a specific Asset (manual, warranty, registration, certificate, invoice, etc.).
 *
 * Managed by `App\Http\Controllers\AssetDocumentController` (routes `assets.documents.store`, `assets.documents.view`,
 * `assets.documents.download`, `assets.documents.destroy`), attached to `App\Models\Asset::documents()`,
 * and rendered in the asset detail view (`resources/views/asset-management/assets/show.blade.php`).
 */
class AssetDocument extends Model
{
    /**
     * Mass-assignable columns populated by `AssetDocumentController::store()` when saving uploaded file metadata.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'asset_id',      // Foreign key referencing assets.id (parent Asset owning this document).
        'title',         // Sanitized human-readable document title entered by the uploader.
        'document_type', // Document classification (manual, warranty, registration, certificate, invoice, deed_of_donation, other).
        'file_path',     // Relative path on the 'public' storage disk (asset-documents/{asset_id}/...).
        'file_name',     // Sanitized original filename used for inline viewing and download headers.
        'file_size',     // File size in bytes recorded from the uploaded file.
        'mime_type',     // Detected MIME type (e.g., application/pdf, image/png) used as Content-Type on inline preview.
        'expiry_date',   // Optional expiration date for warranties, registrations, or certificates.
        'uploaded_by',   // Foreign key referencing users.id (authenticated uploader via auth()->id()).
        'notes',         // Optional sanitized remarks or context about the document.
    ];

    /**
     * Attribute type casts applied automatically when reading/writing Eloquent attributes.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'expiry_date' => 'date',     // Cast to Carbon date instance so isPast() and diffInDays() work in expiry accessors.
        'file_size' => 'integer',    // Cast raw byte count to integer for arithmetic in getFormattedSizeAttribute().
        'created_at' => 'datetime',  // Cast upload timestamp to Carbon datetime.
        'updated_at' => 'datetime',  // Cast last-updated timestamp to Carbon datetime.
    ];

    /**
     * Asset the document belongs to (inverse of `Asset::documents()`).
     */
    public function asset(): BelongsTo
    {
        // Links asset_documents.asset_id to assets.id; used by AssetDocumentController Gate checks on view/delete.
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /**
     * Uploader user who submitted the document.
     */
    public function uploader(): BelongsTo
    {
        // Links asset_documents.uploaded_by to users.id for audit display on asset detail pages.
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Get human-readable file size via `$document->formatted_size` accessor.
     */
    public function getFormattedSizeAttribute(): string
    {
        // Read the integer byte count stored on the model.
        $bytes = $this->file_size;
        // Format sizes >= 1 MiB (1,048,576 bytes) in megabytes with two decimals.
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        // Format sizes >= 1 KiB (1,024 bytes) in kilobytes with one decimal.
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        // Otherwise return raw byte count with 'B' unit suffix.
        return $bytes . ' B';
    }

    /**
     * Check if the document has expired via `$document->is_expired` accessor.
     */
    public function getIsExpiredAttribute(): bool
    {
        // True only when an expiry_date exists and that Carbon date is strictly in the past.
        return $this->expiry_date && $this->expiry_date->isPast();
    }

    /**
     * Check if the document is expiring soon (within 30 days) via `$document->is_expiring_soon` accessor.
     */
    public function getIsExpiringSoonAttribute(): bool
    {
        // True when expiry_date is set, not yet expired, and within 30 days from now().
        return $this->expiry_date && !$this->is_expired && $this->expiry_date->diffInDays(now()) <= 30;
    }
}

