<?php
// Console command route definitions, registered by bootstrap/app.php via withRouting(commands: ...).

// Provides Laravel's built-in collection of inspiring quotes.
use Illuminate\Foundation\Inspiring;
// Artisan facade used to define closure-based CLI commands.
use Illuminate\Support\Facades\Artisan;

// Register the `php artisan inspire` command that prints a random quote to the console.
Artisan::command('inspire', function () {
    // Output an inspiring quote using the command instance's comment styling.
    $this->comment(Inspiring::quote());
// Describe the command's purpose in `php artisan list` output.
})->purpose('Display an inspiring quote');
