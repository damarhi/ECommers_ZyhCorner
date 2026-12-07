<?php

namespace App\Services;

use App\Models\Pengguna;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class LayananNotifikasi
{
    /**
     * Send email notification to active cashiers (dispatched asynchronously after HTTP response in production).
     *
     * @param  \Illuminate\Mail\Mailable  $mailable
     * @return void
     */
    public static function sendToCashier($mailable): void
    {
        try {
            $configuredEmail = config('services.notifications.kasir_email');

            $activeCashierEmails = Pengguna::where('role', 'kasir')
                ->whereHas('cashier', function ($query) {
                    $query->where('status', 'Active');
                })
                ->pluck('email')
                ->filter()
                ->toArray();

            $recipients = array_values(array_unique(array_filter(array_merge(
                $configuredEmail ? [$configuredEmail] : [],
                $activeCashierEmails
            ))));

            if (empty($recipients)) {
                return;
            }

            self::dispatchMail($recipients, $mailable, 'Kasir');
        } catch (\Throwable $e) {
            Log::error('Failed to prepare Kasir email notification: ' . $e->getMessage());
        }
    }

    /**
     * Send email notification to active admins (dispatched asynchronously after HTTP response in production).
     *
     * @param  \Illuminate\Mail\Mailable  $mailable
     * @return void
     */
    public static function sendToAdmin($mailable): void
    {
        try {
            $configuredEmail = config('services.notifications.admin_email');

            $activeAdminEmails = Pengguna::where('role', 'admin')
                ->pluck('email')
                ->filter()
                ->toArray();

            $recipients = array_values(array_unique(array_filter(array_merge(
                $configuredEmail ? [$configuredEmail] : [],
                $activeAdminEmails
            ))));

            if (empty($recipients)) {
                $recipients = ['admin@zyhcorner.com'];
            }

            self::dispatchMail($recipients, $mailable, 'Admin');
        } catch (\Throwable $e) {
            Log::error('Failed to prepare Admin email notification: ' . $e->getMessage());
        }
    }

    /**
     * Send notification immediately in tests, or dispatch after HTTP response via SMTP in runtime.
     */
    private static function dispatchMail(array $recipients, $mailable, string $targetLabel): void
    {
        if (app()->runningUnitTests() || app()->environment('testing')) {
            Mail::to($recipients)->send($mailable);
            return;
        }

        dispatch(static function () use ($recipients, $mailable, $targetLabel): void {
            try {
                Mail::to($recipients)->send($mailable);
                Log::info("{$targetLabel} email notification sent via SMTP to: " . implode(', ', $recipients));
            } catch (\Throwable $e) {
                Log::error("Failed to send {$targetLabel} email notification via SMTP: " . $e->getMessage());
            }
        })->afterResponse();
    }
}
