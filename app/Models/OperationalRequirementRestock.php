<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Trait enabling polymorphic `receipts()` attachments for proof-of-cost documents on restock transactions.
use App\Models\Concerns\HasReceipts;
// Base Eloquent Model class providing ORM persistence and relationships.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type linking restock records to their parent OperationalRequirement and recording User.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model representing a single supply restock transaction (`operational_requirement_restocks` table).
 *
 * Created in `OperationalRequirementController::refill()` with attached `Receipt` files and aggregated into
 * the financial expenses ledger by `ExpenseLedgerService::getLedger()`.
 */
class OperationalRequirementRestock extends Model
{
    // Enable polymorphic proof-of-cost receipt attachments via `$restock->receipts()` and `ReceiptService`.
    use HasReceipts;

    // Columns permitted for mass assignment when logging a restock transaction.
    protected $fillable = [
        // Foreign key (`operational_requirements.id`) of the supply item being replenished.
        'operational_requirement_id',
        // Quantity added during this restock batch.
        'quantity',
        // Cost per unit in PHP at the time of restock.
        'unit_cost',
        // Total cost (`quantity * unit_cost`) of this restock shipment, read by `ExpenseLedgerService`.
        'total_cost',
        // Calendar date the restock occurred (`Y-m-d`).
        'restocked_at',
        // Optional vendor or supplier name.
        'supplier',
        // Optional delivery or purchase remarks.
        'notes',
        // Foreign key (`users.id`) of the staff member/officer who recorded the restock.
        'recorded_by',
    ];

    // Attribute casts ensuring decimal precision for cost calculations and Carbon dates/timestamps.
    protected $casts = [
        // Cast `quantity` to a 2-decimal string.
        'quantity' => 'decimal:2',
        // Cast `unit_cost` to a 2-decimal string.
        'unit_cost' => 'decimal:2',
        // Cast `total_cost` to a 2-decimal string.
        'total_cost' => 'decimal:2',
        // Cast `restocked_at` to a Carbon date instance.
        'restocked_at' => 'date',
        // Cast creation timestamp to Carbon.
        'created_at' => 'datetime',
        // Cast update timestamp to Carbon.
        'updated_at' => 'datetime',
    ];

    /**
     * Get the parent operational requirement that was replenished.
     */
    public function requirement(): BelongsTo
    {
        // Link `operational_requirement_id` back to `OperationalRequirement`.
        return $this->belongsTo(OperationalRequirement::class, 'operational_requirement_id');
    }

    /**
     * Get the user who recorded this restock entry.
     */
    public function recordedBy(): BelongsTo
    {
        // Link `recorded_by` to the `User` who logged the refill.
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

