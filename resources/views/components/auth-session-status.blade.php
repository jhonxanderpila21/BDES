{{-- Auth Session Status Component (`<x-auth-session-status>`): displays one-time status feedback banners (such as password reset or OTP notices) on authentication pages. --}}
{{-- Connected views: used in `resources/views/auth/login.blade.php`, `forgot-password.blade.php`, `first-time-password.blade.php`, and `verify-otp.blade.php`, typically passed `:status="session('status')"`. --}}
{{-- Declares the required `status` prop forwarded from Laravel's session flash data by auth controllers. --}}
@props(['status'])

{{-- Only render the status banner when a non-empty `$status` message is present in the session. --}}
@if ($status)
    {{-- Merges caller spacing/layout classes (e.g., `mb-4`) with default green status typography; outputs the escaped status text inside. --}}
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-green-600']) }}>
        {{-- Escaped status message string flashed by auth controllers (e.g., `PasswordResetLinkController` or `AuthenticatedSessionController`). --}}
        {{ $status }}
    </div>
@endif
