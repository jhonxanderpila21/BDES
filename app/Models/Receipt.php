<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Base Eloquent Model class providing ORM persistence and lifecycle events.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type linking the receipt to the uploading User.
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// Eloquent polymorphic relationship type linking the receipt to any costed model via `HasReceipts`.
use Illuminate\Database\Eloquent\Relations\MorphTo;
// Laravel Storage facade used to check and delete physical receipt files on the configured disk.
use Illuminate\Support\Facades\Storage;

/**
 * Proof-of-cost evidence (receipt / invoice / quotation) for any costed record.
 *
 * Stored by `ReceiptService`, streamed/deleted by `ReceiptController` (`routes/web.php` `receipts.show` and
 * `receipts.destroy`), and attached to models using the `App\Models\Concerns\HasReceipts` trait.
 */
class Receipt extends Model
{
    // Filesystem disk configured in `config/filesystems.php` where receipt uploads are stored privately.
    public const DISK = 'local';

    // Columns permitted for mass assignment in `ReceiptService::store()` and `ReceiptService::linkExisting()`.
    protected $fillable = [
        // Polymorphic class name of the owning model (e.g. `App\Models\Maintenance`, `App\Models\Asset`).
        'receiptable_type',
        // Primary key of the owning polymorphic record.
        'receiptable_id',
        // Optional Official Receipt (OR), invoice, or reference number sanitized by `ReceiptService`.
        'reference_number',
        // Relative path to the stored file on `Receipt::DISK`.
        'file_path',
        // Sanitized original filename displayed in UI links and download headers.
        'file_name',
        // File size in bytes used by `getFormattedSizeAttribute()`.
        'file_size',
        // Detected MIME type (e.g. 'application/pdf', 'image/jpeg') used for inline streaming and `is_image`.
        'mime_type',
        // Foreign key (`users.id`) of the authenticated user who uploaded the file.
        'uploaded_by',
    ];

    // Attribute casts ensuring numeric file size calculations work reliably.
    protected $casts = [
        // Cast `file_size` from database string/numeric value to PHP integer.
        'file_size' => 'integer',
    ];

    // Automatically append computed UI helper attributes whenever `Receipt` is serialized to JSON/arrays.
    protected $appends = [
        // Computed route URL (`receipts.show`) for previewing/downloading the file.
        'file_url',
        // Boolean flag indicating whether the file MIME type is an image.
        'is_image',
        // Human-readable file size string (B / KB / MB).
        'formatted_size',
    ];

    /**
     * Register Eloquent model lifecycle hooks.
     */
    protected static function booted(): void
    {
        // Remove the physical file once no other receipt row references it
        // (one upload may be linked to several records, e.g. bulk-added assets).
        static::deleting(function (Receipt $receipt) {
            // Skip disk cleanup if the database row has no associated file path.
            if (! $receipt->file_path) {
                return;
            }
            // Check if any other `Receipt` row shares the exact same `file_path` (created via `ReceiptService::linkExisting()`).
            $shared = static::where('file_path', $receipt->file_path)
                // Exclude the current record being deleted from the shared-file check.
                ->where('id', '!=', $receipt->id)
                ->exists();
            // Delete the file from `Receipt::DISK` only when no other row references it and it exists on disk.
            if (! $shared && Storage::disk(self::DISK)->exists($receipt->file_path)) {
                Storage::disk(self::DISK)->delete($receipt->file_path);
            }
        });
    }

    /**
     * Get the owning costed record (e.g., Asset, Maintenance, MaintenanceSchedule, ReportedAsset, OperationalRequirementRestock).
     */
    public function receiptable(): MorphTo
    {
        // Resolve the polymorphic parent via `receiptable_type` and `receiptable_id`.
        return $this->morphTo();
    }

    /**
     * Get the user who uploaded this receipt.
     */
    public function uploader(): BelongsTo
    {
        // Link `receipts.uploaded_by` to `User` (checked in `ReceiptController::destroy()` for deletion authorization).
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Accessor returning the named route URL (`receipts.show`) that streams this receipt inline.
     */
    public function getFileUrlAttribute(): string
    {
        // Generate URL pointing to `ReceiptController::show()`.
        return route('receipts.show', $this->id);
    }

    /**
     * Accessor indicating whether the receipt MIME type represents an image suitable for inline thumbnail preview.
     */
    public function getIsImageAttribute(): bool
    {
        // Return true for MIME types starting with `image/` (JPG, PNG, WEBP), false for PDFs/other types.
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    /**
     * Accessor converting raw byte size into a human-readable B, KB, or MB string.
     */
    public function getFormattedSizeAttribute(): string
    {
        // Normalize `file_size` to an integer byte count.
        $bytes = (int) $this->file_size;
        // Format sizes >= 1 MB (1,048,576 bytes) with 2 decimal places.
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        // Format sizes >= 1 KB (1,024 bytes) with 1 decimal place.
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        // Format small files under 1 KB directly in bytes.
        return $bytes . ' B';
    }
}
