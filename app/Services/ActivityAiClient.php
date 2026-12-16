<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use App\Models\ServiceFailure;
use App\Jobs\WakeServiceJob;
use App\Support\ServiceReply;
use App\Support\ServiceWake;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Shared real integration with the deployed gemini_activity_gen service —
 * used by ActivityController (Module 2, Teacher-authored activities) and
 * LearnerDiagnosticController (Sprint 4 Slice 4, system-generated
 * diagnostic passages) so this doesn't drift into two copies. No mock.
 */
class ActivityAiClient
{
    /** How many times a temporary hosting error (502, 503, 504, 429) is asked again before giving up. */
    private const TEMPORARY_ERROR_TRIES = 4;

    /** Seconds to wait before the 2nd try, doubled and tripled for the later ones (8, 16, 24). */
    private const TEMPORARY_ERROR_PAUSE = 8;

    /** The most time those waits can add up to (8 + 16 + 24), plus a little room. */
    private const TEMPORARY_ERROR_BUDGET = 60;

    /**
     * Returns the decoded bundle response array on success. Throws a
     * plain \RuntimeException with a friendly message on any real
     * failure (not configured, unreachable, API error) — callers wrap it
     * into their own ValidationException with whatever field key fits
     * their form, since that differs per caller.
     */
    public function generateBundle(array $payload, int $timeout = 150, int $attempts = 1): array
    {
        $url = config('services.activity_ai.url');
        $key = config('services.activity_ai.key');

        if (! $url || ! $key) {
            throw new \RuntimeException(
                'Activity generation isn\'t configured yet — ACTIVITY_AI_URL/ACTIVITY_AI_KEY are missing from .env.'
            );
        }

        // A real Gemini call generating 3 difficulty tiers (each with its
        // own retry-on-validation-failure loop) plus a possible Render
        // free-tier cold start can genuinely exceed PHP's default 30s
        // script limit — confirmed by hitting exactly that in testing.
        //
        // The PHP limit must be LONGER than the HTTP timeout below. When
        // both were 150 the script limit fired first, and PHP's "Maximum
        // execution time exceeded" is an uncatchable fatal error — a raw
        // 500 page (seen on the first-login diagnostic) instead of the
        // friendly "unreachable, try again" message the catch below gives.
        set_time_limit($timeout * $attempts + 30 + self::TEMPORARY_ERROR_BUDGET);

        // A free host answers a service that is waking up, restarting or busy with a quick 502, 503, 504
        // or 429 (a plain web page, not the service's own message). That is not a real failure: asking
        // again a few seconds later is what a person would do. A real mistake in the request (401, 413,
        // 422 and so on) is never repeated, since it cannot get better.
        $response = null;
        $trail = [];

        for ($try = 1; $try <= self::TEMPORARY_ERROR_TRIES; $try++) {
            try {
                // A request that hangs (the service sometimes never answers) is
                // tried again when the caller allows it, instead of holding a child
                // on a waiting screen for the full timeout.
                $response = Http::withHeaders(['X-App-Key' => $key])
                    ->timeout($timeout)
                    ->retry($attempts, 500, when: fn ($e) => $e instanceof ConnectionException, throw: false)
                    ->post(rtrim($url, '/').'/generate-bundle', $payload);
            } catch (ConnectionException $e) {
                Log::error('Activity AI connection failed', ['error' => $e->getMessage()]);

                $shown = 'The activity generator is unreachable right now. Please try again in a moment.';
                ServiceFailure::record('generator', null, $shown, $trail, $e->getMessage());

                throw new \RuntimeException($shown);
            }

            if ($response->failed()) {
                $trail[] = $response->status();
            }

            if (! $response->failed() || ! ServiceReply::isTransient($response) || $try === self::TEMPORARY_ERROR_TRIES) {
                break;
            }

            Log::warning('Activity AI answered with a temporary error, trying again', [
                'status' => $response->status(),
                'attempt' => $try,
                'page' => ServiceReply::snippet($response),
            ]);

            // Ask the health page and wait for the answer (that is what wakes a sleeping service); only if that does
            // not work is there a plain pause before the next try.
            ServiceWake::forget('generator');

            $wait = (int) config('services.activity_ai.ready_wait', 100);

            if ($wait > 0 && $this->awaitReady(min($wait, 60))) {
                continue;
            }

            sleep(ServiceReply::pause($response, $try, (int) config('services.retry_pause', self::TEMPORARY_ERROR_PAUSE)));
        }

        // Any real answer proves the generator is awake.
        if (! ServiceReply::isTransient($response)) {
            ServiceWake::markAwake('generator');
        }

        if ($response->failed()) {
            Log::error('Activity AI request failed', [
                'status' => $response->status(),
                'host' => parse_url($url, PHP_URL_HOST),
                'content_type' => $response->header('Content-Type'),
                'body' => mb_substr($response->body(), 0, 2000),
            ]);

            $shown = $this->friendlyApiError($response);
            ServiceFailure::record('generator', $response, $shown, $trail);

            // The code is Google's own reason, when the writer passed one on; the caller decides from it whether to ask again.
            throw new \RuntimeException($shown, (int) $response->json('detail.gemini_code'));
        }

        $json = $response->json();

        if (! is_array($json)) {
            Log::error('Activity AI answered with something unreadable', ['body' => substr($response->body(), 0, 300)]);

            throw new \RuntimeException('The activity generator sent back something unreadable. Please try again.');
        }

        return $json;
    }

    /**
     * Wake the generator if it is asleep. Its free hosting sleeps when idle and a cold start can
     * take a minute, which on top of a generation can pass the wait we allow. The Generate window
     * calls this the moment it opens, so the service is waking while the teacher fills the form.
     * Only a request that STAYS CONNECTED wakes it (a ping that gives up after a few seconds very likely does
     * not), so the waiting is done by a background job. Never throws and never makes the page wait.
     */
    public function wake(): void
    {
        $url = config('services.activity_ai.url');

        if (! $url || ServiceWake::isKnownAwake('generator') || ! Cache::add('activity-api-wake-requested', true, now()->addMinutes(2))) {
            return;
        }

        WakeServiceJob::start('generator');
    }

    /**
     * Waits (up to $seconds) until the generator answers its health page, which is how a sleeping free
     * service is known to be awake. For the background job only: nobody is watching a screen there, so
     * waiting is free, and it keeps the real request from landing on a service that is still starting.
     * Never throws; the answer is whether it came up in time, and the caller goes on either way.
     */
    public function awaitReady(int $seconds = 100): bool
    {
        return ServiceWake::await(config('services.activity_ai.url'), 'generator', $seconds);
    }

    /**
     * Several bundle requests at once, for the first-login reading check
     * (which can need two different kinds of content, each taking several
     * seconds). Same failure behavior as generateBundle(): a plain
     * \RuntimeException with a friendly message if any one of them fails.
     *
     * @param  array<string, array>  $payloads  request bodies, keyed by any label
     * @return array<string, array>  the decoded bundles under the same labels
     */
    public function generateBundles(array $payloads, int $timeout = 150, int $attempts = 1): array
    {
        if (count($payloads) === 1) {
            $label = array_key_first($payloads);

            return [$label => $this->generateBundle($payloads[$label], $timeout, $attempts)];
        }

        $url = config('services.activity_ai.url');
        $key = config('services.activity_ai.key');

        if (! $url || ! $key) {
            throw new \RuntimeException(
                'Activity generation isn\'t configured yet — ACTIVITY_AI_URL/ACTIVITY_AI_KEY are missing from .env.'
            );
        }

        // Longer than the HTTP timeouts below, for the same reason as generateBundle().
        set_time_limit($timeout * $attempts + 30);

        $responses = Http::pool(function (Pool $pool) use ($payloads, $url, $key, $timeout) {
            foreach ($payloads as $label => $payload) {
                $pool->as((string) $label)
                    ->withHeaders(['X-App-Key' => $key])
                    ->timeout($timeout)
                    ->post(rtrim($url, '/').'/generate-bundle', $payload);
            }
        });

        $bundles = [];

        foreach (array_keys($payloads) as $label) {
            $response = $responses[$label] ?? null;

            // A request that could not connect (or hung until the timeout) comes
            // back as the exception itself. Try that one again on its own.
            if (! $response instanceof Response) {
                Log::warning('Activity AI request did not answer', ['error' => $response instanceof \Throwable ? $response->getMessage() : 'no response']);

                if ($attempts > 1) {
                    $bundles[$label] = $this->generateBundle($payloads[$label], $timeout, $attempts - 1);

                    continue;
                }

                throw new \RuntimeException('The activity generator is unreachable right now. Please try again in a moment.');
            }

            if ($response->failed()) {
                Log::error('Activity AI request failed', ['status' => $response->status(), 'body' => $response->body()]);

                throw new \RuntimeException($this->friendlyApiError($response));
            }

            $bundles[$label] = $response->json();
        }

        return $bundles;
    }

    /**
     * The real MATATAG curriculum records (official code + subdomain) the
     * generator maps a grade + grouped competency onto, from the
     * generator's own GET /matatag/alignment. Reading-api v4 and the
     * adaptive recommender both need a valid subdomain and a competency
     * code for every activity.
     *
     * Returns null on ANY problem (not configured, unreachable, unexpected
     * shape) and never throws, because a reading must never be blocked just
     * because this lookup failed; the caller falls back to a valid default.
     * Short timeout for the same reason: this is a quick lookup, not a
     * generation, and a cold Render service shouldn't stall a child who is
     * waiting on their results.
     *
     * @return list<array{code: string, subdomain: string}>|null
     */
    public function alignmentRecords(int $grade, string $competency): ?array
    {
        $url = config('services.activity_ai.url');
        $key = config('services.activity_ai.key');

        if (! $url || ! $key) {
            return null;
        }

        try {
            $response = Http::withHeaders(['X-App-Key' => $key])
                ->timeout(8)
                ->get(rtrim($url, '/').'/matatag/alignment', ['grade' => $grade, 'competency' => $competency]);
        } catch (ConnectionException $e) {
            Log::warning('MATATAG alignment lookup failed', ['error' => $e->getMessage()]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('MATATAG alignment lookup failed', ['status' => $response->status()]);

            return null;
        }

        $records = collect($response->json('records', []))
            ->filter(fn ($record) => is_array($record) && ! empty($record['code']) && ! empty($record['subdomain']))
            ->map(fn (array $record) => ['code' => (string) $record['code'], 'subdomain' => (string) $record['subdomain']])
            ->values()
            ->all();

        return $records === [] ? null : $records;
    }

    /**
     * Turns the API's error shapes (plain string detail, or the structured
     * {message, failed_level, gemini_code, ...} dict main.py sends on a
     * Gemini failure) into one clean sentence — never raw JSON in front of
     * a Teacher.
     */
    private function friendlyApiError(Response $response): string
    {
        // Two of Google's reasons mean nothing is wrong with the request or with TaraBasa: say that in plain words. The status
        // stays in brackets because GenerateActivitiesJob reads "(error 502)" to decide whether to ask again.
        $plain = [
            503 => 'The AI that writes activities is very busy right now. Please try again in a few minutes.',
            429 => 'The AI that writes activities has reached its usage limit for now. Please try again later.',
        ][(int) $response->json('detail.gemini_code')] ?? null;

        if ($plain !== null) {
            return $plain.' (error '.$response->status().')';
        }

        return ServiceReply::message($response, 'Activity generation', 'The activity generator is waking up or busy right now');
    }
}
