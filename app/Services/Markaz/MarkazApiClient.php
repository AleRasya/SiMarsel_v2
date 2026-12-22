<?php

namespace App\Services\Markaz;

use App\Exceptions\MarkazApiException;
use App\Models\MarkazApiToken;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;

/** One page/dataset per call, with bounded transport retries through the shared request guard. */
class MarkazApiClient
{
    public function __construct(private readonly MarkazExecutionGuard $guard) {}

    /** @return array<string, mixed> */
    public function transactionPage(string $platform, string $from, string $to, int $page = 1, int $perPage = 1000): array
    {
        $this->platform($platform);
        $this->dates($from, $to, 31);

        if ($page < 1 || $perPage < 1 || $perPage > 1000) {
            throw new InvalidArgumentException('Invalid Markaz pagination parameters.');
        }

        $body = $this->request('/api/transaction', [
            'platform' => $platform, 'start_date' => $from, 'end_date' => $to,
            'date_by' => 'created', 'page' => $page, 'per_page' => $perPage,
        ]);

        // These are the only pagination metadata fields confirmed by the IT document.
        if (! array_is_list($body['data'])
            || ! is_int($body['meta']['total'] ?? null) || $body['meta']['total'] < 0
            || ! is_int($body['meta']['last_page'] ?? null) || $body['meta']['last_page'] < 1
            || $page > $body['meta']['last_page'] || count($body['data']) > $perPage
            || ($body['meta']['total'] === 0 && ($body['data'] !== [] || $body['meta']['last_page'] !== 1))
            || ($body['meta']['total'] > 0 && $body['data'] === [])) {
            throw new MarkazApiException('invalid_pagination');
        }

        $total = $body['meta']['total'];
        $expectedPages = max(1, (int) ceil($total / $perPage));
        $expectedRows = max(0, min($perPage, $total - ($page - 1) * $perPage));

        if ($body['meta']['last_page'] !== $expectedPages || count($body['data']) !== $expectedRows) {
            throw new MarkazApiException('inconsistent_pagination');
        }

        return $body;
    }

    /** @return array<string, mixed> */
    public function downloader(string $platform, string $date, #[\SensitiveParameter] ?string $candidateToken = null): array
    {
        $this->platform($platform);
        $this->dates($date, $date, 1);
        $body = $this->request('/api/user-daily', ['platform' => $platform, 'date' => $date], $candidateToken);
        $data = $body['data'];

        if (! is_int($data['total'] ?? null) || $data['total'] < 0
            || ($data['date'] ?? null) !== $date || ! is_bool($data['is_final'] ?? null)) {
            throw new MarkazApiException('invalid_downloader');
        }

        return $body;
    }

    /** Raw range data: DownloaderSyncService validates each day and range completeness. @return array<string, mixed> */
    public function downloaderRange(string $platform, string $from, string $to): array
    {
        $this->platform($platform);
        $this->dates($from, $to, 366);

        return $this->request('/api/user-daily', ['platform' => $platform, 'start_date' => $from, 'end_date' => $to]);
    }

    /** @param list<string> $platforms @return array<string, mixed> */
    public function dailyMetrics(array $platforms, string $from, string $to): array
    {
        if ($platforms === [] || count($platforms) > 20 || ! array_is_list($platforms)) {
            throw new InvalidArgumentException('Markaz daily metrics requires 1 to 20 platforms.');
        }

        foreach ($platforms as $platform) {
            $this->platform($platform);
        }

        $this->dates($from, $to, 92);

        return $this->request('/api/transaction/daily-metrics', [
            'platforms' => implode(',', $platforms), 'start_date' => $from, 'end_date' => $to,
        ]);
    }

    /** @param array<string, int|string> $query @return array<string, mixed> */
    private function request(string $endpoint, array $query, #[\SensitiveParameter] ?string $candidateToken = null): array
    {
        $attempts = $candidateToken !== null ? 1 : max(1, min(3, (int) config('markaz.request_attempts', 3)));
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->requestOnce($endpoint, $query, $candidateToken);
            } catch (MarkazApiException $exception) {
                $delay = $exception->retryAfterSeconds ?? ($attempt * 5);
                if (! $exception->isRetryable() || $attempt >= $attempts || $delay > 60) {
                    throw $exception;
                }
                Sleep::for(max(1, $delay))->seconds();
            }
        }
    }

    /** @param array<string, int|string> $query @return array<string, mixed> */
    private function requestOnce(string $endpoint, array $query, #[\SensitiveParameter] ?string $candidateToken = null): array
    {
        $baseUrl = (string) config('markaz.base_url');
        $parts = parse_url($baseUrl);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || trim($parts['path'] ?? '', '/') !== '') {
            throw new MarkazApiException('invalid_base_url');
        }

        $timeout = (int) config('markaz.timeout');
        $connectTimeout = (int) config('markaz.connect_timeout');

        if ($timeout < 1 || $timeout > 60 || $connectTimeout < 1 || $connectTimeout > $timeout) {
            throw new MarkazApiException('invalid_timeout_configuration');
        }

        $token = $candidateToken;

        if ($token === null) {
            // Never fall back to an older key after the newest key expires.
            $active = MarkazApiToken::query()->latest('id')->first();

            if ($active === null || $active->expires_at === null || $active->expires_at->isPast()) {
                throw new MarkazApiException('token_missing_or_expired');
            }

            $token = $active->token;
        }

        if (trim($token) === '' || preg_match('/[\r\n]/', $token)) {
            throw new MarkazApiException('invalid_token');
        }

        return $this->guard->request($token, function () use ($baseUrl, $endpoint, $query, $token, $timeout, $connectTimeout) {
            try {
                $response = Http::acceptJson()->withHeaders(['Authorization' => $token])
                    ->connectTimeout($connectTimeout)->timeout($timeout)->withoutRedirecting()
                    ->get(rtrim($baseUrl, '/').$endpoint, $query);
            } catch (ConnectionException) {
                // The original exception can contain request details; do not chain it.
                throw new MarkazApiException('connection_failed');
            }

            if (! $response->successful()) {
                $retryAfter = $response->header('Retry-After');
                $seconds = null;

                if ($response->status() === 429 && $retryAfter !== '') {
                    if (ctype_digit($retryAfter)) {
                        $seconds = (int) $retryAfter;
                    } else {
                        $timestamp = strtotime($retryAfter);
                        $seconds = $timestamp === false ? null : max(0, $timestamp - now()->timestamp);
                    }
                }

                // Markaz answers 401/403 when it rejects the key; the user can fix that by replacing the token.
                $rejected = in_array($response->status(), [401, 403], true);

                throw new MarkazApiException($rejected ? 'token_rejected' : 'http_error', $response->status(), $seconds);
            }

            $body = $endpoint === '/api/transaction'
                ? $this->decodeTransactionPage($response->body())
                : $response->json();

            if (! is_array($body)) {
                throw new MarkazApiException('invalid_json');
            }

            if (in_array($body['code'] ?? null, [404, '404'], true)) {
                throw new MarkazApiException('unknown_platform', $response->status());
            }

            if (($body['status'] ?? null) !== true || ! is_array($body['data'] ?? null)) {
                throw new MarkazApiException('invalid_envelope');
            }

            return $body;
        });
    }

    /** @return array<string, mixed>|null */
    private function decodeTransactionPage(#[\SensitiveParameter] string $json): ?array
    {
        $envelope = json_decode($json);
        if (! $envelope instanceof \stdClass) {
            return null;
        }

        $body = (array) $envelope;
        if (($body['meta'] ?? null) instanceof \stdClass) {
            $body['meta'] = (array) $body['meta'];
        }
        if (is_array($body['data'] ?? null)) {
            // Keep nested JSON objects intact so the mapper can distinguish {} from [] in promo_codes.
            $body['data'] = array_map(
                fn (mixed $row) => $row instanceof \stdClass ? (array) $row : $row,
                $body['data'],
            );
        }

        return $body;
    }

    private function platform(string $platform): void
    {
        if (! preg_match('/\A[a-z0-9][a-z0-9_-]*\z/', $platform)) {
            throw new InvalidArgumentException('Invalid Markaz platform slug.');
        }
    }

    private function dates(string $from, string $to, int $maxDays): void
    {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to);

        if (! $start || ! $end || $start->format('Y-m-d') !== $from || $end->format('Y-m-d') !== $to
            || $start > $end || (int) $start->diff($end)->days + 1 > $maxDays) {
            throw new InvalidArgumentException('Invalid Markaz date range.');
        }
    }
}
