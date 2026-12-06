<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetNeed;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\MaintenanceSchedule;
use App\Models\OperationalRequirement;
use App\Models\ReportedAsset;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class SingleAssetDemoSeeder extends Seeder
{
    /**
     * Ensure every module that requires an asset record has at least 1 clean record.
     */
    public function run(): void
    {
        $asset = Asset::with(['category', 'location'])->orderBy('id')->first();
        if (!$asset) {
            $this->command?->warn('No assets found in database. Create at least 1 asset first.');
            return;
        }

        $admin = User::where('role', 'administrator')->first() ?? User::first();
        $officer = User::whereIn('role', ['inventory_officer', 'maintenance_officer'])->first() ?? $admin;
        $reporter = User::whereIn('role', ['viewer', 'bdrrmc_officer', 'staff'])->first() ?? $admin;

        // 1. Operational Requirement (if empty)
        if (OperationalRequirement::count() === 0) {
            OperationalRequirement::create([
                'asset_type_id'    => $asset->type_id,
                'requirement_type' => 'Backup Battery / Power Supply',
                'unit'             => 'Units',
                'current_level'    => 8.00,
                'maximum_capacity' => 10.00,
                'minimum_level'    => 3.00,
                'description'      => "Operational power supply reserve for {$asset->name} ({$asset->code}).",
            ]);
        }

        // 2. Asset Need (if empty)
        if (AssetNeed::count() === 0) {
            AssetNeed::create([
                'asset_id'         => $asset->id,
                'asset_type'       => $asset->category?->name ?? 'General',
                'requirement'      => 'Backup Battery / Power Supply',
                'unit'             => 'Units',
                'maximum_capacity' => 10,
                'minimum_level'    => 3,
                'current_level'    => 8,
            ]);
        }

        // 3. Maintenance (if empty)
        if (Maintenance::count() === 0) {
            Maintenance::create([
                'asset_id'           => $asset->id,
                'type'               => 'preventive',
                'priority'           => 'medium',
                'work_order_number'  => 'WO-' . date('Y') . '-001',
                'technician'         => 'Barangay Equipment Maintenance Unit',
                'assigned_to'        => $officer?->id,
                'scheduled_date'     => Carbon::now()->addDays(7),
                'estimated_duration' => '1 day',
                'notes'              => "Scheduled preventive checkup and diagnostics for {$asset->name} ({$asset->code}).",
                'status'             => 'scheduled',
            ]);
        }

        // 3b. Completed Maintenance (if none completed)
        if (Maintenance::where('status', 'completed')->count() === 0) {
            Maintenance::create([
                'asset_id'           => $asset->id,
                'type'               => 'routine',
                'priority'           => 'low',
                'work_order_number'  => 'WO-' . date('Y') . '-002',
                'technician'         => 'Barangay Equipment Maintenance Unit',
                'assigned_to'        => $officer?->id,
                'confirmed_at'       => Carbon::now()->subDays(10),
                'confirmed_by'       => $admin?->id,
                'verified_by'        => $admin?->id,
                'final_condition'    => 'good',
                'scheduled_date'     => Carbon::now()->subDays(10),
                'completed_at'       => Carbon::now()->subDays(9),
                'estimated_duration' => '1 day',
                'cost'               => 500.00,
                'notes'              => "Completed routine maintenance and system check for {$asset->name} ({$asset->code}).",
                'status'             => 'completed',
            ]);
        }

        // 4. Maintenance Schedule (if empty)
        if (MaintenanceSchedule::count() === 0) {
            $lastDate = Carbon::now()->subDays(92);
            MaintenanceSchedule::create([
                'asset_id'              => $asset->id,
                'asset_type'            => $asset->category?->name ?? 'General',
                'maintenance_task'      => "Quarterly Routine Checkup ({$asset->name})",
                'interval_type'         => 'Quarterly',
                'interval_days'         => 90,
                'last_maintenance_date' => $lastDate->format('Y-m-d'),
            ]);
        }

        // 5. Inspection (if empty)
        if (Inspection::count() === 0) {
            Inspection::create([
                'asset_id'        => $asset->id,
                'inspector'       => $officer?->name ?? 'Barangay Inspector',
                'inspection_date' => Carbon::now()->subDays(3),
                'result'          => 'passed',
                'findings'        => "Routine physical and operational inspection passed for {$asset->name} ({$asset->code}).",
                'next_due_date'   => Carbon::now()->addMonths(3),
                'status'          => 'completed',
            ]);
        }

        // 6. Reported Asset (if empty)
        if (ReportedAsset::count() === 0) {
            ReportedAsset::create([
                'asset_id'       => $asset->id,
                'asset_category' => $asset->category?->name ?? 'General',
                'asset_name'     => "{$asset->code} — {$asset->name}",
                'reported_by'    => $reporter?->id,
                'reported_type'  => 'Maintenance',
                'status'         => 'For Review',
                'location'       => $asset->location?->name ?? 'Main Barangay Hall Storage',
                'description'    => "Routine field check noted minor wear on {$asset->name} ({$asset->code}); logged for review.",
                'action'         => 'Pending administrator review for preventive checkup',
                'reported_date'  => Carbon::now()->format('Y-m-d'),
            ]);
        }
    }
}

