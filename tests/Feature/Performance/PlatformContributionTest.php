<?php

namespace Tests\Feature\Performance;

use App\Models\Account;
use App\Models\Platform;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformContributionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/performance/platform-contribution/transaction-metrics';

    private Account $manager;

    private Platform $platformA;

    private Platform $platformB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->first();
        $this->platformA = Platform::factory()->create(['slug' => 'app-a', 'name' => 'App A']);
        $this->platformB = Platform::factory()->create(['slug' => 'app-b', 'name' => 'App B']);
        Platform::factory()->create(['slug' => 'app-c', 'name' => 'App C']);
    }

    public function test_transaction_metrics_endpoint_requires_a_preset_and_uses_the_selected_platform(): void
    {
        $url = self::URL;

        $this->actingAs($this->manager)->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('preset');

        $this->getJson($url.'?preset=today&platforms%5B%5D=app-a')
            ->assertOk()
            ->assertJsonCount(1, 'data.platforms')
            ->assertJsonPath('data.platforms.0.slug', 'app-a')
            ->assertJsonStructure(['data' => ['platforms' => [['total_transactions', 'success_payments', 'status_breakdown', 'downloaders', 'success_per_downloader_percentage', 'revenue_comparison']]]]);
    }

    public function test_guest_cannot_view_platform_contribution(): void
    {
        $this->getJson(self::URL.'?preset=today')->assertUnauthorized();
    }

    public function test_legacy_route_returns_not_found(): void
    {
        $this->actingAs($this->manager)->getJson('/api/performance/platform-contribution')->assertNotFound();
    }
}
