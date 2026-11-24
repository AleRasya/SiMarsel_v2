<?php

namespace Tests\Feature\Markaz;

use App\Exceptions\MarkazApiException;
use App\Models\Downloader;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Services\Markaz\DownloaderSyncResult;
use App\Services\Markaz\DownloaderSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DownloaderSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private Platform $platform;

    protected function setUp(): void
    {
        parent::setUp();
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.request_attempts' => 1, 'markaz.cache_store' => 'array']);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'test-key', 'expires_at' => now()->addDay()]);
        $this->platform = Platform::factory()->create();
    }

    #[DataProvider('finality')]
    public function test_valid_zero_is_saved_as_success_and_finality_is_retained(bool $final): void
    {
        Http::fake(['*' => Http::response($this->body($this->day('2026-11-24', 0, $final)))]);
        $result = $this->sync();
        $this->assertSame('success', $result->log->status);
        $this->assertSame(1, $result->log->records_created);
        $this->assertSame(1, $result->log->records_fetched);
        $this->assertSame(0, Downloader::sole()->total);
        $this->assertSame($final, $result->days[0]['is_final']);
        $this->assertDatabaseCount('dashboard_snapshots', 0);
    }

    public static function finality(): array
    {
        return [[true], [false]];
    }

    public function test_repeated_sync_updates_same_row_and_allows_a_lower_or_zero_total(): void
    {
        Http::fakeSequence()->push($this->body($this->day('2026-11-24', 100)))
            ->push($this->body($this->day('2026-11-24', 80)))
            ->push($this->body($this->day('2026-11-24', 0)))
            ->push($this->body($this->day('2026-11-24', 0)));
        $this->sync();
        $id = Downloader::sole()->id;
        $this->assertSame(1, $this->sync()->log->records_updated);
        $this->assertSame(80, Downloader::sole()->total);
        $this->assertSame(1, $this->sync()->log->records_updated);
        $this->assertSame(0, $this->sync()->log->records_updated);
        $this->assertSame($id, Downloader::sole()->id);
        $this->assertSame(0, Downloader::sole()->total);
        $this->assertDatabaseCount('downloaders', 1);
    }

    public function test_platform_and_date_scope_does_not_change_other_platforms_or_dates(): void
    {
        $other = Platform::factory()->create();
        Downloader::factory()->for($other)->create(['date' => '2026-11-24', 'total' => 50]);
        Downloader::factory()->for($this->platform)->create(['date' => '2026-11-23', 'total' => 60]);
        Http::fake(['*' => Http::response($this->body($this->day('2026-11-24', 0)))]);
        $this->sync();
        $this->assertDatabaseCount('downloaders', 3);
        $this->assertDatabaseHas('downloaders', ['platform_id' => $other->id, 'total' => 50]);
        $this->assertSame(60, Downloader::where('platform_id', $this->platform->id)->whereDate('date', '2026-11-23')->sole()->total);
    }

    #[DataProvider('httpErrors')]
    public function test_http_failure_keeps_previous_total_and_marks_log_failed(int $status): void
    {
        $this->existing();
        Http::fake(['*' => Http::response(['message' => 'test-key private@example.test'], $status, ['Retry-After' => '60'])]);
        try {
            $this->sync();
            $this->fail('Expected request failure.');
        } catch (MarkazApiException $exception) {
            $this->assertSame($status, $exception->httpStatus);
            if ($status === 429) {
                $this->assertSame(60, $exception->retryAfterSeconds);
            }
        }
        $this->assertPreservedAfterFailure();
        Http::assertSentCount(1);
    }

    public static function httpErrors(): array
    {
        return [[400], [401], [429], [500]];
    }

    public function test_connection_failure_keeps_previous_total(): void
    {
        $this->existing();
        Http::fake(['*' => Http::failedConnection()]);
        try {
            $this->sync();
            $this->fail('Expected connection failure.');
        } catch (MarkazApiException $exception) {
            $this->assertSame('connection_failed', $exception->reason);
        }
        $this->assertPreservedAfterFailure();
    }

    #[DataProvider('invalidSingles')]
    public function test_bad_response_is_not_silently_replaced_by_zero(mixed $body): void
    {
        $this->existing();
        Http::fake(['*' => Http::response($body)]);
        try {
            $this->sync();
            $this->fail('Expected invalid response.');
        } catch (MarkazApiException) {
            $this->assertPreservedAfterFailure();
        }
    }

    public static function invalidSingles(): array
    {
        return [
            ['not json'], [['status' => false, 'data' => null]], [['code' => 404, 'status' => true, 'data' => []]],
            [['status' => true, 'data' => []]],
            [['status' => true, 'data' => ['date' => '2026-11-24', 'is_final' => true]]],
            [['status' => true, 'data' => ['date' => '2026-11-24', 'total' => null, 'is_final' => true]]],
            [['status' => true, 'data' => ['date' => '2026-11-24', 'total' => -1, 'is_final' => true]]],
            [['status' => true, 'data' => ['date' => '2026-11-24', 'total' => '0', 'is_final' => true]]],
            [['status' => true, 'data' => ['date' => '2026-11-23', 'total' => 0, 'is_final' => true]]],
            [['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 0, 'is_final' => 'false']]],
        ];
    }

    public function test_range_validates_every_day_and_saves_sorted_results_atomically(): void
    {
        Http::fake(['*' => Http::response($this->body([
            $this->day('2026-11-24', 0, false), $this->day('2026-11-23', 100, true),
        ]))]);
        $result = $this->sync('2026-11-23', '2026-11-24');
        $this->assertSame('success', $result->log->status);
        $this->assertSame(2, $result->log->records_created);
        $this->assertSame(['2026-11-23', '2026-11-24'], array_column($result->days, 'date'));
        $this->assertSame([true, false], array_column($result->days, 'is_final'));
        $this->assertDatabaseCount('downloaders', 2);
        Http::assertSent(fn ($request) => $request['start_date'] === '2026-11-23' && ! isset($request['date']));
    }

    #[DataProvider('invalidRanges')]
    public function test_incomplete_or_invalid_range_leaves_all_existing_totals_unchanged(array $days): void
    {
        $this->existing();
        Http::fake(['*' => Http::response($this->body($days))]);
        try {
            $this->sync('2026-11-23', '2026-11-24');
            $this->fail('Expected range failure.');
        } catch (MarkazApiException) {
            $this->assertPreservedAfterFailure();
        }
    }

    public static function invalidRanges(): array
    {
        $day = ['date' => '2026-11-23', 'total' => 0, 'is_final' => true];

        return [
            [[]], [[$day]], [[$day, $day]],
            [[$day, ['date' => '2026-11-25', 'total' => 0, 'is_final' => true]]],
            [[$day, ['date' => '2026-11-24', 'total' => -1, 'is_final' => false]]],
            [[$day, ['date' => '2026-11-24', 'total' => 0]]],
            [['2026-11-23' => 0, '2026-11-24' => 0]],
        ];
    }

    public function test_storage_failure_rolls_back_all_days_and_rethrows_the_original_error(): void
    {
        $this->existing();
        Http::fake(['*' => Http::response($this->body([
            $this->day('2026-11-23', 10), $this->day('2026-11-24', 0),
        ]))]);
        $event = 'eloquent.saving: '.Downloader::class;
        Event::listen($event, function (Downloader $row) {
            if ($row->date->toDateString() === '2026-11-24') {
                throw new \RuntimeException('unexpected storage failure');
            }
        });
        try {
            $this->sync('2026-11-23', '2026-11-24');
            $this->fail('Expected storage failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('unexpected storage failure', $exception->getMessage());
            $this->assertPreservedAfterFailure();
            $this->assertSame(0, SyncLog::sole()->records_created);
        } finally {
            Event::forget($event);
        }
    }

    public function test_leap_year_accepts_exactly_366_days(): void
    {
        $days = [];
        for ($date = CarbonImmutable::parse('2024-01-01'); $date->year === 2024; $date = $date->addDay()) {
            $days[] = $this->day($date->toDateString(), 0);
        }
        Http::fake(['*' => Http::response($this->body($days))]);
        $result = $this->sync('2024-01-01', '2024-12-31');
        $this->assertSame(366, $result->log->records_created);
        $this->assertDatabaseCount('downloaders', 366);
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_unit_never_sends_request_or_creates_a_running_log(string $from, ?string $to, string $trigger): void
    {
        $this->expectException(\InvalidArgumentException::class);
        try {
            app(DownloaderSyncService::class)->sync($this->platform, $from, $to, $trigger);
        } finally {
            $this->assertDatabaseCount('sync_logs', 0);
            Http::assertNothingSent();
        }
    }

    public static function invalidInputs(): array
    {
        return [['2024-02-30', null, 'manual'], ['2024-01-02', '2024-01-01', 'manual'],
            ['2024-01-01', '2025-01-01', 'manual'], ['2024-01-01', null, 'invalid']];
    }

    private function existing(): void
    {
        Downloader::factory()->for($this->platform)->create(['date' => '2026-11-24', 'total' => 99]);
    }

    private function assertPreservedAfterFailure(): void
    {
        $this->assertDatabaseCount('downloaders', 1);
        $this->assertSame(99, Downloader::sole()->total);
        $log = SyncLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertSame(0, $log->records_created);
        $this->assertSame(0, $log->records_updated);
        $this->assertNotNull($log->finished_at);
        $this->assertStringNotContainsString('test-key', $log->error_message);
        $this->assertStringNotContainsString('private@', $log->error_message);
        $this->assertDatabaseCount('dashboard_snapshots', 0);
    }

    private function sync(string $from = '2026-11-24', ?string $to = null): DownloaderSyncResult
    {
        return app(DownloaderSyncService::class)->sync($this->platform, $from, $to);
    }

    private function body(array $data): array
    {
        return ['status' => true, 'data' => $data];
    }

    private function day(string $date, int $total, bool $final = true): array
    {
        return ['date' => $date, 'total' => $total, 'is_final' => $final];
    }
}
