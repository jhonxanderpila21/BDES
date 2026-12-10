<?php

// Console command namespace registered automatically by Laravel's command discovery.
namespace App\Console\Commands;

// Eloquent model representing preventive maintenance schedules (`maintenance_schedules` table).
use App\Models\MaintenanceSchedule;
// Base Artisan console command class providing CLI I/O helpers (`info()`, `$signature`, etc.).
use Illuminate\Console\Command;

/**
 * Artisan command that batches preventive maintenance status recalculation across all schedules.
 * Runs the same `MaintenanceSchedule::refreshStatus()` check used on page load in `MaintenanceController::index()`.
 */
class UpdateMaintenanceStatus extends Command
{
    /**
     * The name and signature of the console command (invoked via `php artisan bdes:update-preventive-maintenance`).
     *
     * @var string
     */
    protected $signature = 'bdes:update-preventive-maintenance';

    /**
     * The console command description displayed in `php artisan list`.
     *
     * @var string
     */
    protected $description = 'Daily job to recalculate and update the status of preventive maintenance schedules.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Log the start of the batch status-refresh run to the console output.
        $this->info('Starting update of preventive maintenance schedules...');
        
        // Load every MaintenanceSchedule record so each schedule's `next_due_date` is checked against today's date.
        $schedules = MaintenanceSchedule::all();
        // Track how many schedules actually transitioned to a new status.
        $updatedCount = 0;

        // Iterate through all preventive maintenance schedules one by one.
        foreach ($schedules as $schedule) {
            // Re-evaluate status via `MaintenanceScheduleService::deriveStatus()`; returns true if saved quietly with a new status.
            if ($schedule->refreshStatus()) {
                // Increment the counter only when a status change was persisted.
                $updatedCount++;
            }
        }

        // Report the final count of updated schedules back to the CLI caller or scheduler log.
        $this->info("Completed. Updated {$updatedCount} schedules.");
    }
}
