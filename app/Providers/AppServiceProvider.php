<?php

// Declare the application service provider namespace registered in `bootstrap/providers.php`.
namespace App\Providers;

// Import Eloquent models mapped to authorization policies in `boot()`.
use App\Models\Asset;
use App\Models\Deployment;
use App\Models\Maintenance;
// Import authorization policy classes paired with the models above.
use App\Policies\AssetPolicy;
use App\Policies\DeploymentPolicy;
use App\Policies\MaintenancePolicy;
// Import NotificationService injected into the global navbar/sidebar view composer.
use App\Services\NotificationService;
// Import Gate facade for registering model policies.
use Illuminate\Support\Facades\Gate;
// Import View facade for attaching view composers to shared Blade partials.
use Illuminate\Support\Facades\View;
// Import Laravel's base ServiceProvider class.
use Illuminate\Support\ServiceProvider;

/**
 * Primary Laravel service provider loaded via `bootstrap/providers.php`.
 *
 * Configures HTTPS behind reverse proxies, prepares local storage/SQLite paths,
 * registers model authorization policies (`AssetPolicy`, `DeploymentPolicy`, `MaintenancePolicy`),
 * and shares recent notifications with `partials.navbar` and `partials.sidebar`.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Reserved for container bindings needed before framework boot.
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS URL generation during HTTP requests when terminated behind a reverse proxy (e.g. Render/Railway/Nginx).
        if (!app()->runningInConsole() && request()->header('X-Forwarded-Proto') === 'https') {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Verify required writable storage directories and SQLite database file exist before queries/views execute.
        $this->ensureEnvironmentReadiness();

        // Bind Eloquent models to their authorization policies for `Gate::authorize()` and `@can` / `$user->can()`.
        Gate::policy(Asset::class, AssetPolicy::class);
        Gate::policy(Deployment::class, DeploymentPolicy::class);
        Gate::policy(Maintenance::class, MaintenancePolicy::class);

        // Share real-time notifications with the top navigation bar and sidebar
        // View composer supplies `$navbarNotifications` to `resources/views/partials/navbar.blade.php` and `sidebar.blade.php`.
        View::composer(['partials.navbar', 'partials.sidebar'], function ($view) {
            $notificationService = app(NotificationService::class);
            $view->with('navbarNotifications', $notificationService->getRecentNotifications(20));
        });
    }

    /**
     * Ensure storage directories and SQLite database file exist on fresh environments.
     */
    protected function ensureEnvironmentReadiness(): void
    {
        // 1. Ensure essential storage directories exist
        // List Laravel framework view, cache, session, log, and public upload directories.
        $storagePaths = [
            storage_path('framework/views'),
            storage_path('framework/cache/data'),
            storage_path('framework/sessions'),
            storage_path('logs'),
            storage_path('app/public'),
        ];

        // Recursively create any missing storage folder with 0755 permissions.
        foreach ($storagePaths as $path) {
            if (!is_dir($path)) {
                @mkdir($path, 0755, true);
            }
        }

        // 2. Ensure SQLite database file exists if using sqlite connection
        if (config('database.default') === 'sqlite') {
            // Read configured SQLite path from `config/database.php`.
            $dbPath = config('database.connections.sqlite.database');
            // Skip in-memory or URI-based SQLite databases that do not correspond to a filesystem file.
            if ($dbPath && $dbPath !== ':memory:' && !str_contains($dbPath, 'mode=memory') && !str_starts_with($dbPath, 'file:')) {
                // Check whether `$dbPath` resolves directly or relative to `base_path()`.
                $resolved = realpath($dbPath) ?: (function_exists('base_path') ? realpath(base_path($dbPath)) : false);
                if ($resolved === false) {
                    // Preserve absolute Unix/Windows paths as-is, or resolve relative paths from the project root.
                    $target = (str_starts_with($dbPath, DIRECTORY_SEPARATOR) || preg_match('/^[a-zA-Z]:/', $dbPath))
                        ? $dbPath
                        : base_path($dbPath);

                    // Create the parent directory for the SQLite database file if missing.
                    $dir = dirname($target);
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0755, true);
                    }

                    // Seed from bundled `capstone_db` snapshot if present; otherwise create an empty SQLite file.
                    if (file_exists(base_path('capstone_db')) && realpath(base_path('capstone_db')) !== realpath($target)) {
                        @copy(base_path('capstone_db'), $target);
                    } else {
                        @touch($target);
                    }
                }
            }
        }
    }
}
