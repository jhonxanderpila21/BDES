<?php

// Declare the service namespace for outbound SMS gateway integration.
namespace App\Services;

// Import Laravel's HTTP client facade to post form-encoded requests to Semaphore or Vonage.
use Illuminate\Support\Facades\Http;
// Import Log facade to record gateway configuration warnings and HTTP/connection errors (without secrets/OTPs).
use Illuminate\Support\Facades\Log;
// Import Throwable to safely catch network timeouts or transport errors during SMS dispatch.
use Throwable;

/**
 * Dispatches transactional SMS messages (OTPs and password reset links) through Semaphore or Vonage.
 *
 * Configured via `config/services.php` (`services.sms.provider`, `services.semaphore.*`, `services.vonage.*`),
 * and injected into `OtpService` and `App\Http\Controllers\Auth\PasswordResetLinkController`.
 */
class SmsService
{
    /**
     * Send an SMS message to a Philippine mobile number via the configured SMS gateway (Semaphore or Vonage).
     * Never logs the message content or OTP value to application logs.
     */
    public function send(string $phoneNumber, string $message): bool
    {
        // Read active SMS provider key from `config/services.php` (`SMS_PROVIDER`, defaulting to `'semaphore'`).
        $provider = strtolower((string) config('services.sms.provider', 'semaphore'));

        // Route the SMS payload to the configured provider driver, falling back to Semaphore.
        return match ($provider) {
            'vonage'    => $this->sendViaVonage($phoneNumber, $message),
            'semaphore' => $this->sendViaSemaphore($phoneNumber, $message),
            default     => $this->sendViaSemaphore($phoneNumber, $message),
        };
    }

    /**
     * Send SMS using Semaphore API (https://api.semaphore.co/api/v4/messages).
     */
    protected function sendViaSemaphore(string $phoneNumber, string $message): bool
    {
        // Load Semaphore API key, sender ID, and endpoint URL from `config/services.php`.
        $apiKey     = config('services.semaphore.api_key');
        $senderName = config('services.semaphore.sender_name', 'SEMAPHORE');
        $endpoint   = config('services.semaphore.endpoint', 'https://api.semaphore.co/api/v4/messages');

        // Abort gracefully (allowing local demo fallback in `OtpService` / `PasswordResetLinkController`) if API key is missing.
        if (empty($apiKey)) {
            Log::warning('SMS gateway (Semaphore) API key is not configured in environment.');
            return false;
        }

        try {
            // Build Semaphore form payload (`apikey`, destination `number`, and SMS `message` body).
            $payload = [
                'apikey'  => $apiKey,
                'number'  => $phoneNumber,
                'message' => $message,
            ];

            // Include optional approved sender name when configured.
            if (! empty($senderName)) {
                $payload['sendername'] = $senderName;
            }

            // Execute POST request with a 10-second timeout as `application/x-www-form-urlencoded`.
            $response = Http::timeout(10)
                ->asForm()
                ->post($endpoint, $payload);

            // Treat any HTTP 2xx response from Semaphore as successful dispatch.
            if ($response->successful()) {
                return true;
            }

            // Log HTTP failure status without leaking phone numbers, message bodies, or API keys.
            Log::error('Semaphore SMS gateway returned a non-2xx status.', [
                'status' => $response->status(),
            ]);

            return false;
        } catch (Throwable $e) {
            // Log transport/timeout exception message without sensitive payload data.
            Log::error('Semaphore SMS dispatch failed due to a connection exception.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Send SMS using Vonage (Nexmo) REST API (https://rest.nexmo.com/sms/json).
     */
    protected function sendViaVonage(string $phoneNumber, string $message): bool
    {
        // Load Vonage API key, secret, sender ID, and REST endpoint from `config/services.php`.
        $apiKey    = config('services.vonage.key');
        $apiSecret = config('services.vonage.secret');
        $from      = config('services.vonage.from', 'BDES');
        $endpoint  = config('services.vonage.endpoint', 'https://rest.nexmo.com/sms/json');

        // Return false when required Vonage credentials are not set in `.env`.
        if (empty($apiKey) || empty($apiSecret)) {
            Log::warning('SMS gateway (Vonage) credentials are not configured in environment.');
            return false;
        }

        try {
            // Vonage expects E.164 digits without a leading `+` (e.g. `639171234567`).
            $to = ltrim($phoneNumber, '+');

            // Send form-encoded SMS request to Vonage with a 10-second timeout.
            $response = Http::timeout(10)
                ->asForm()
                ->post($endpoint, [
                    'api_key'    => $apiKey,
                    'api_secret' => $apiSecret,
                    'to'         => $to,
                    'from'       => $from,
                    'text'       => $message,
                ]);

            if ($response->successful()) {
                // Parse Vonage JSON response; status `'0'` indicates the message was accepted for delivery.
                $data   = $response->json();
                $status = $data['messages'][0]['status'] ?? '1';

                if ((string) $status === '0') {
                    return true;
                }

                // Log non-zero Vonage API error status without exposing message text or credentials.
                Log::error('Vonage SMS gateway returned an error status code.', [
                    'vonage_status' => $status,
                ]);

                return false;
            }

            // Log non-2xx HTTP status returned by Vonage endpoint.
            Log::error('Vonage SMS gateway returned a non-2xx HTTP status.', [
                'status' => $response->status(),
            ]);

            return false;
        } catch (Throwable $e) {
            // Catch and log network/DNS/timeout exceptions safely.
            Log::error('Vonage SMS dispatch failed due to a connection exception.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}

