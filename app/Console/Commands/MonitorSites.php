<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Site;

class MonitorSites extends Command
{
    protected $signature = 'app:monitor-sites';
    protected $description = 'Monitor all sites to check if they are up or down.';

    public function handle()
    {
        $sites = Site::all();
        $this->info("Checking {$sites->count()} sites...");

        foreach ($sites as $site) {
            $startTime = microtime(true);
            $isUpNow = false;

            try {
                // Use a reasonable timeout so one slow site doesn't kill the whole command
                $response = Http::timeout(10)->get($site->url);
                $isUpNow = $response->successful();
            } catch (\Exception $e) {
                $isUpNow = false;
            }

            $endTime = microtime(true);
            $responseTimeMs = round(($endTime - $startTime) * 1000);

            // Logic Fix: Capture the OLD status before updating
            $wasUp = $site->is_up;

            // Update site model data
            $site->response_time_ms = $responseTimeMs;
            $site->last_checked_at = now();
            $site->is_up = $isUpNow;

            // --- Status Change Logic ---
            
            if (!$isUpNow && $wasUp) {
                // Site JUST went down
                $this->sendAlertEmail($site, 'down');
                $site->is_down_notified = true;
                $this->warn("Site {$site->name} is DOWN. Alert sent.");
            } 
            elseif ($isUpNow && !$wasUp) {
                // Site JUST came back up
                $this->sendAlertEmail($site, 'up');
                $site->is_down_notified = false;
                $this->info("Site {$site->name} is UP again. Alert sent.");
            } 
            else {
                // No change in status
                $statusText = $isUpNow ? 'UP' : 'DOWN';
                $this->line("Site {$site->name} is $statusText. ({$responseTimeMs}ms)");
            }

            $site->save();
        }

        $this->info('Site monitoring completed.');
    }

    private function sendAlertEmail(Site $site, string $status)
    {
        $email = $site->alert_email ?: optional($site->user)->email;

        if (!$email) return;

        try {
            $isDown = $status === 'down';
            $subject = $isDown ? "🚨 [ALERT] Site DOWN: {$site->name}" : "✅ [RESOLVED] Site UP: {$site->name}";
            $color = $isDown ? '#dc3545' : '#28a745';
            $icon = $isDown ? '🚨' : '✅';
            $statusText = $isDown ? 'OFFLINE' : 'ONLINE';
            $appName = config('app.name');
            $time = now()->format('d F Y - h:i A');

            $htmlBody = "
                <div style=\"font-family: sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e9ecef; border-radius: 8px; overflow: hidden;\">
                    <div style=\"background-color: {$color}; color: white; padding: 20px; text-align: center;\">
                        <h1 style=\"margin: 0; font-size: 24px;\">{$icon} Website Status Update</h1>
                    </div>
                    <div style=\"padding: 30px; color: #333; line-height: 1.6;\">
                        <p style=\"font-size: 18px;\">Hello,</p>
                        <p>Your website <strong>{$site->name}</strong> is currently <strong style=\"color: {$color};\">{$statusText}</strong>.</p>
                        <div style=\"background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;\">
                            <p style=\"margin: 5px 0;\"><strong>URL:</strong> <a href=\"{$site->url}\">{$site->url}</a></p>
                            " . (!$isDown ? "<p style=\"margin: 5px 0;\"><strong>Response Time:</strong> {$site->response_time_ms}ms</p>" : "") . "
                            <p style=\"margin: 5px 0;\"><strong>Time Checked:</strong> {$time}</p>
                        </div>
                        <div style=\"text-align: center; margin-top: 30px;\">
                            <a href=\"{$site->url}\" style=\"background-color: {$color}; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; font-weight: bold;\">
                                " . ($isDown ? 'Check Server Now' : 'Visit Website') . "
                            </a>
                        </div>
                    </div>
                    <div style=\"background: #f1f3f5; padding: 15px; text-align: center; font-size: 12px; color: #6c757d;\">
                        Sent by {$appName} Monitoring System
                    </div>
                </div>
            ";

            // Using html() is fine, but consider Mail::send() with a view if this grows.
            Mail::html($htmlBody, function ($message) use ($email, $subject) {
                $message->to($email)->subject($subject);
            });

        } catch (\Exception $e) {
            Log::error("Failed to send site status email to {$email}: " . $e->getMessage());
        }
    }
}