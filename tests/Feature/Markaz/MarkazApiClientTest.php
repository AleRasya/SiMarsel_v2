<?php

namespace Tests\Feature\Markaz;

use App\Exceptions\MarkazApiException;
use App\Models\MarkazApiToken;
use App\Services\Markaz\MarkazApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarkazApiClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.timeout' => 30, 'markaz.connect_timeout' => 10,
            'markaz.request_attempts' => 1, 'markaz.cache_store' => 'array']);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'test-key', 'expires_at' => now()->addDay()]);
    }

    public function test_each_page_is_explicit_and_uses_created_date_without_status_filter(): void
    {
        Http::fakeSequence()->push($this->page([['id' => 1, 'status' => 0, 'effective_status' => 0]], 2, 2))
            ->push($this->page([['id' => 2, 'status' => 4]], 2, 2));

        $client = app(MarkazApiClient::class);
        $first = $client->transactionPage('jadiasn', '2024-01-01', '2024-01-31', 1, 1);
        $second = $client->transactionPage('jadiasn', '2024-01-01', '2024-01-31', 2, 1);

        $this->assertSame(0, $first['data'][0]['effective_status']);
        $this->assertSame(2, $second['data'][0]['id']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'test-key')
            && $request->hasHeader('Accept', 'application/json') && $request['date_by'] === 'created'
            && $request['start_date'] === '2024-01-01' && ! isset($request['status']) && $request['page'] === 2);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_later_page_failure_is_not_returned_as_empty_success(): void
    {
        Http::fakeSequence()->push($this->page([['id' => 1]], 2, 2))->push(['message' => 'private details'], 500);
        $client = app(MarkazApiClient::class);
        $client->transactionPage('jadiasn', '2024-01-01', '2024-01-01', 1, 1);

        try {
            $client->transactionPage('jadiasn', '2024-01-01', '2024-01-01', 2, 1);
            $this->fail('Expected page failure.');
        } catch (MarkazApiException $exception) {
            $this->assertSame(500, $exception->httpStatus);
            $this->assertStringNotContainsString('private details', $exception->getMessage());
            Http::assertSentCount(2);
        }
    }

    public function test_zero_downloader_is_valid_even_while_today_is_not_final(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 0, 'is_final' => false]])]);
        $body = app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
        $this->assertSame(0, $body['data']['total']);
        $this->assertFalse($body['data']['is_final']);
        $this->assertDatabaseCount('downloaders', 0);
    }

    public function test_candidate_key_is_checked_without_changing_stored_key(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 4, 'is_final' => false]])]);
        app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24', 'candidate-key');
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'candidate-key'));
        $this->assertSame('test-key', MarkazApiToken::first()->token);
    }

    public function test_expired_newest_key_does_not_fall_back_to_older_key(): void
    {
        MarkazApiToken::create(['token' => 'expired-key', 'expires_at' => now()->subMinute()]);
        try {
            app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
            $this->fail('Expected expired token.');
        } catch (MarkazApiException $exception) {
            $this->assertSame('token_missing_or_expired', $exception->reason);
            Http::assertNothingSent();
        }
    }

    public function test_missing_key_fails_before_request(): void
    {
        MarkazApiToken::query()->delete();
        $this->expectException(MarkazApiException::class);
        $this->expectExceptionMessage('token_missing_or_expired');
        app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
    }

    #[DataProvider('httpFailures')]
    public function test_http_errors_are_safe_and_do_not_retry_or_follow_redirects(int $status): void
    {
        Http::fake(['*' => Http::response(['message' => 'test-key customer@example.test'], $status, ['Location' => 'https://other.test'])]);
        try {
            app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
            $this->fail('Expected HTTP failure.');
        } catch (MarkazApiException $exception) {
            $this->assertSame($status, $exception->httpStatus);
            $this->assertNull($exception->getPrevious());
            $this->assertStringNotContainsString('test-key', $exception->getMessage());
            $this->assertStringNotContainsString('customer@', $exception->getMessage());
            Http::assertSentCount(1);
        }
    }

    public static function httpFailures(): array
    {
        return [[302], [400], [401], [403], [429], [500], [503]];
    }

    #[DataProvider('retryHeaders')]
    public function test_rate_limit_preserves_retry_after_for_future_job_layer(string $header, ?int $expected): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-24 10:00:00 UTC'));
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => $header])]);
        try {
            app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
            $this->fail('Expected rate limit.');
        } catch (MarkazApiException $exception) {
            $this->assertSame($expected, $exception->retryAfterSeconds);
        }
    }

    public static function retryHeaders(): array
    {
        return [['60', 60], ['Tue, 24 Nov 2026 10:01:00 GMT', 60], ['invalid', null]];
    }

    public function test_connection_failure_does_not_retain_request_exception(): void
    {
        Http::fake(['*' => Http::failedConnection('test-key customer@example.test')]);
        try {
            app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
            $this->fail('Expected connection failure.');
        } catch (MarkazApiException $exception) {
            $this->assertSame('connection_failed', $exception->reason);
            $this->assertNull($exception->getPrevious());
            $this->assertStringNotContainsString('test-key', $exception->getMessage());
        }
    }

    #[DataProvider('invalidResponses')]
    public function test_invalid_responses_are_never_turned_into_zero(mixed $body, string $reason): void
    {
        Http::fake(['*' => Http::response($body)]);
        $this->expectException(MarkazApiException::class);
        $this->expectExceptionMessage($reason);
        app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
    }

    public static function invalidResponses(): array
    {
        return [
            ['not json', 'invalid_json'],
            [['code' => 404, 'status' => true, 'data' => []], 'unknown_platform'],
            [['status' => false, 'data' => []], 'invalid_envelope'],
            [['status' => true, 'data' => null], 'invalid_envelope'],
            [['status' => true, 'data' => []], 'invalid_downloader'],
            [['status' => true, 'data' => ['total' => -1, 'date' => '2026-11-24', 'is_final' => true]], 'invalid_downloader'],
            [['status' => true, 'data' => ['total' => 0, 'date' => '2026-11-23', 'is_final' => true]], 'invalid_downloader'],
        ];
    }

    public function test_pagination_metadata_is_required(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'data' => []])]);
        $this->expectExceptionMessage('invalid_pagination');
        app(MarkazApiClient::class)->transactionPage('jadiasn', '2024-01-01', '2024-01-01');
    }

    public function test_empty_transaction_page_is_a_valid_result_with_confirmed_metadata(): void
    {
        Http::fake(['*' => Http::response($this->page([], 0, 1))]);
        $this->assertSame([], app(MarkazApiClient::class)->transactionPage('jadiasn', '2024-01-01', '2024-01-01')['data']);
    }

    public function test_truncated_page_is_rejected_instead_of_claiming_all_rows_were_fetched(): void
    {
        Http::fake(['*' => Http::response($this->page([['id' => 1]], 1500, 2))]);
        $this->expectExceptionMessage('inconsistent_pagination');
        app(MarkazApiClient::class)->transactionPage('jadiasn', '2024-01-01', '2024-01-01');
    }

    public function test_invalid_timeout_configuration_fails_before_request(): void
    {
        config(['markaz.timeout' => 0]);
        $this->expectExceptionMessage('invalid_timeout_configuration');
        app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
    }

    public function test_range_and_metrics_build_the_documented_queries_at_inclusive_limits(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'data' => []])]);
        $client = app(MarkazApiClient::class);
        $client->downloaderRange('jadiasn', '2024-01-01', '2024-12-31');
        $client->dailyMetrics(['jadiasn', 'cerebrum'], '2024-01-01', '2024-04-01');
        Http::assertSent(fn (Request $request) => isset($request['platforms']) && $request['platforms'] === 'jadiasn,cerebrum' && $request['end_date'] === '2024-04-01');
        Http::assertSentCount(2);
    }

    #[DataProvider('invalidInputs')]
    public function test_bad_inputs_fail_without_http_request(string $method, array $arguments): void
    {
        try {
            app(MarkazApiClient::class)->{$method}(...$arguments);
            $this->fail('Expected invalid input.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public static function invalidInputs(): array
    {
        return [
            ['transactionPage', ['jadiasn', '2024-01-01', '2024-02-01']],
            ['transactionPage', ['jadiasn', '2024-02-30', '2024-03-01']],
            ['transactionPage', ['jadiasn', '2024-01-02', '2024-01-01']],
            ['transactionPage', ['jadiasn', '2024-01-01', '2024-01-01', 0]],
            ['transactionPage', ['jadiasn', '2024-01-01', '2024-01-01', 1, 1001]],
            ['downloader', ['', '2024-01-01']],
            ['downloader', ['jadiasn', '2024-1-1']],
            ['downloaderRange', ['jadiasn', '2024-01-01', '2025-01-01']],
            ['dailyMetrics', [[], '2024-01-01', '2024-01-01']],
            ['dailyMetrics', [array_fill(0, 21, 'jadiasn'), '2024-01-01', '2024-01-01']],
            ['dailyMetrics', [['jadiasn'], '2024-01-01', '2024-04-02']],
        ];
    }

    #[DataProvider('invalidOrigins')]
    public function test_invalid_origin_fails_without_sending_credentials(string $url): void
    {
        config(['markaz.base_url' => $url]);
        $this->expectExceptionMessage('invalid_base_url');
        app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
    }

    public static function invalidOrigins(): array
    {
        return [[''], ['http://markaz.test'], ['https://user:pass@markaz.test'], ['https://markaz.test/api'], ['https://markaz.test?token=secret']];
    }

    private function page(array $rows, int $total, int $lastPage): array
    {
        return ['status' => true, 'data' => $rows, 'meta' => ['total' => $total, 'last_page' => $lastPage]];
    }
}
