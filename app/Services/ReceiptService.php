<?php

// Declare the service namespace for proof-of-cost receipt upload and linking logic.
namespace App\Services;

// Import the Receipt Eloquent model (defines `Receipt::DISK` and `receipts` table schema).
use App\Models\Receipt;
// Import Eloquent base Model type so any model using `App\Models\Concerns\HasReceipts` can be passed.
use Illuminate\Database\Eloquent\Model;
// Import HTTP Request to inspect uploaded `receipts` files and `receipt_reference_number`.
use Illuminate\Http\Request;
// Import UploadedFile to sanitize filenames, inspect size/MIME type, and move files to storage.
use Illuminate\Http\UploadedFile;
// Import Str helper for safe filename truncation and snake_case folder naming.
use Illuminate\Support\Str;

/**
 * Central place for validating and persisting proof-of-cost uploads.
 *
 * Connected to controllers (`AssetController`, `AssetAccessoryController`, `AssetNeedController`,
 * `AttachmentController`, `DeploymentController`, `InspectionController`, `MaintenanceController`,
 * `MaintenanceScheduleController`, `OperationalRequirementController`, `ReportedAssetController`),
 * FormRequests (`StoreAssetAccessoryRequest`, `StoreAssetNeedRequest`, `StoreMaintenanceScheduleRequest`,
 * `StoreReportedAssetRequest`), `HasReceipts` trait models, and `ReceiptController` (`receipts.show`, `receipts.destroy`).
 *
 * Usage in a controller:
 *   $request->validate([...ReceiptService::rules()]);
 *   ReceiptService::attachFromRequest($model, $request);
 */
class ReceiptService
{
    // Maximum number of receipt files accepted in a single request.
    public const MAX_FILES = 5;
    // Maximum allowed file size per uploaded receipt in kilobytes (5120 KB = 5 MB).
    public const MAX_KB = 5120; // 5 MB per file
    // Comma-separated list of permitted MIME extensions for Laravel's `mimes` validator.
    public const MIMES = 'pdf,jpg,jpeg,png,webp';

    /**
     * Validation rules to merge into any request that accepts receipts.
     */
    public static function rules(): array
    {
        // Return Laravel validation rules merged into controller `$request->validate()` or FormRequest `rules()`.
        return [
            // Optional array of up to `MAX_FILES` uploaded receipt files.
            'receipts'                 => ['nullable', 'array', 'max:' . self::MAX_FILES],
            // Each element in `receipts[]` must be a valid uploaded file within size and MIME constraints.
            'receipts.*'               => ['file', 'max:' . self::MAX_KB, 'mimes:' . self::MIMES],
            // Optional Official Receipt (OR) or invoice reference number restricted to safe characters.
            'receipt_reference_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-\/#\s]*$/'],
        ];
    }

    /**
     * Custom validation error messages paired with `ReceiptService::rules()`.
     */
    public static function messages(): array
    {
        // Return human-readable messages merged into controller/FormRequest validation messages.
        return [
            // Message shown when more than `MAX_FILES` files are submitted.
            'receipts.max'                   => 'You can upload at most ' . self::MAX_FILES . ' receipt files at a time.',
            // Message shown when any uploaded file exceeds 5 MB (`MAX_KB`).
            'receipts.*.max'                 => 'Each receipt file must not exceed 5 MB.',
            // Message shown when an uploaded file is not a PDF, JPG, PNG, or WEBP.
            'receipts.*.mimes'               => 'Receipts must be a PDF or image (JPG, PNG, WEBP).',
            // Message shown when PHP/Laravel fails to receive an uploaded file cleanly.
            'receipts.*.file'                => 'One of the receipt uploads failed. Please try again.',
            // Message shown when `receipt_reference_number` contains disallowed symbols.
            'receipt_reference_number.regex' => 'The receipt/OR number may only contain letters, numbers, spaces, dashes, slashes and #.',
        ];
    }

    /**
     * Persist every uploaded receipt on the request and link it to $model.
     *
     * @return int number of receipts stored
     */
    public static function attachFromRequest(Model $model, Request $request): int
    {
        // Exit early with 0 when the request contains no uploaded `receipts` files.
        if (! $request->hasFile('receipts')) {
            return 0;
        }

        // Retrieve uploaded file(s) and normalize single-file uploads into an array for uniform iteration.
        $files = $request->file('receipts');
        $files = is_array($files) ? $files : [$files];
        // Strip any HTML tags and surrounding whitespace from the optional receipt/OR reference number.
        $reference = trim(strip_tags((string) $request->input('receipt_reference_number'))) ?: null;

        // Track how many valid files were stored and linked to `$model`.
        $stored = 0;
        foreach ($files as $file) {
            // Only persist files that passed HTTP upload integrity checks.
            if ($file instanceof UploadedFile && $file->isValid()) {
                // Save the file to `Receipt::DISK` and create the polymorphic `Receipt` row.
                self::store($model, $file, $reference);
                // Increment the stored counter.
                $stored++;
            }
        }

        // Return total number of persisted receipt records.
        return $stored;
    }

    /**
     * Store a single UploadedFile on disk and create a polymorphic Receipt record on `$model`.
     */
    public static function store(Model $model, UploadedFile $file, ?string $reference = null): Receipt
    {
        // Extract original filename without extension and determine lowercase file extension.
        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        // Sanitize filename to alphanumeric/underscore/hyphen characters and cap at 80 characters.
        $safe = Str::limit(preg_replace('/[^A-Za-z0-9_\-]/', '_', $base) ?: 'receipt', 80, '');

        // Build model-scoped storage path such as `receipts/asset/12` or `receipts/maintenance/45`.
        $folder = 'receipts/' . Str::snake(class_basename($model)) . '/' . $model->getKey();
        // Store the file under Laravel's configured private receipt disk (`Receipt::DISK` = `'local'`).
        $path = $file->store($folder, Receipt::DISK);

        // Create the `Receipt` record via the owning model's `morphMany` `receipts()` relationship (`HasReceipts`).
        return $model->receipts()->create([
            'reference_number' => $reference,
            'file_path'        => $path,
            'file_name'        => $safe . '.' . $ext,
            'file_size'        => $file->getSize(),
            'mime_type'        => $file->getMimeType(),
            'uploaded_by'      => auth()->id(),
        ]);
    }

    /**
     * Link existing receipts to another record (shares the same stored file).
     * Useful when one purchase receipt covers several records (bulk quantity).
     *
     * Used by `AssetController::store()` and `AttachmentController::store()` when creating multiple units from one upload.
     */
    public static function linkExisting(iterable $receipts, Model $target): void
    {
        // Duplicate metadata rows onto `$target` pointing to the same `file_path`; `Receipt::booted()` avoids deleting shared files prematurely.
        foreach ($receipts as $receipt) {
            $target->receipts()->create($receipt->only([
                'reference_number', 'file_path', 'file_name', 'file_size', 'mime_type', 'uploaded_by',
            ]));
        }
    }
}
