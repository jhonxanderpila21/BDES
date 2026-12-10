<?php

// Namespace for class-based Blade view components (`<x-guest-layout>`).
namespace App\View\Components;

// Base Blade Component class resolved automatically by `<x-guest-layout>` tags.
use Illuminate\View\Component;
// Return type contract for Blade view instances.
use Illuminate\View\View;

/**
 * Class-based Blade component backing `<x-guest-layout>` for unauthenticated and onboarding auth views
 * (e.g., `auth/login`, `auth/register`, `auth/forgot-password`, `auth/reset-password`, `auth/verify-otp`, `auth/first-time-password`).
 */
class GuestLayout extends Component
{
    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        // Render `resources/views/layouts/guest.blade.php` wrapping auth pages via `$slot`.
        return view('layouts.guest');
    }
}
