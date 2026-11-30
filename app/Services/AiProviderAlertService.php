<?php

namespace App\Services;

use App\Mail\AiProviderQuotaAlertMail;
use App\Support\SuperAdmins;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Emails super admins when a Hugging Face, Anthropic or DeepInfra
 * response looks like the account is out of credits/quota rather than a
 * transient failure, so someone notices in time to add funds or flip
 * AI_PROVIDER to the other one.
 *
 * Only a 402 is taken as that on its own. A 429 is usually a rate limit
 * or a busy model (DeepInfra's "Model busy, retry later"), so like any
 * other error it counts only when its body talks about credit or quota.
 *
 * Debounced to one email per provider per ALERT_TTL_HOURS: a queue
 * worker can retry the same failure many times in a row, and this must
 * not turn into a flood of identical emails.
 */
class AiProviderAlertService
{
    private const ALERT_TTL_HOURS = 24;

    private const QUOTA_KEYWORDS = ['credit', 'quota', 'insufficient', 'balance'];

    /**
     * @param  string|null  $context  What failed and what to do about it, for
     *                                the email body; null keeps the default
     *                                media description / weekly overview text.
     * @return bool whether it looked like that, emailed or not
     */
    public function alertIfQuotaExceeded(string $provider, Response $response, ?string $context = null): bool
    {
        if (! $this->looksLikeQuotaExceeded($response)) {
            return false;
        }

        $recipients = SuperAdmins::recipients();

        if ($recipients->isEmpty()) {
            return true;
        }

        // Checked only once recipients are confirmed to exist: reserving the
        // debounce slot before that would silently swallow the next 24h of
        // alerts if the failure recurred before any super admin was added.
        if (! Cache::add("ai-provider-quota-alert:{$provider}", true, now()->addHours(self::ALERT_TTL_HOURS))) {
            return true;
        }

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient->email)->send(
                    new AiProviderQuotaAlertMail($provider, $response->status(), $response->body(), $context)
                );
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return true;
    }

    private function looksLikeQuotaExceeded(Response $response): bool
    {
        if ($response->paymentRequired()) {
            return true;
        }

        $body = mb_strtolower($response->body());

        foreach (self::QUOTA_KEYWORDS as $keyword) {
            if (str_contains($body, $keyword)) {
                return true;
            }
        }

        return false;
    }
}
