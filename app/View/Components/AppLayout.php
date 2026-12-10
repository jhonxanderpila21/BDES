<?php

// Namespace for class-based Blade view components (`<x-app-layout>`).
namespace App\View\Components;

// Base Blade Component class resolved automatically by `<x-app-layout>` tags.
use Illuminate\View\Component;
// Return type contract for Blade view instances.
use Illuminate\View\View;

/**
 * Class-based Blade component backing `<x-app-layout>` for authenticated application shell pages.
 */
class AppLayout extends Component
{
    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        // Render `resources/views/layouts/app.blade.php` (includes `layouts.navigation`, Vite assets, optional `$header`, and `$slot`).
        return view('layouts.app');
    }
}
