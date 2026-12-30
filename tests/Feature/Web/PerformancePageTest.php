<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Platform;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerformancePageTest extends TestCase
{
    use RefreshDatabase;

    private Account $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $this->employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Siti Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_sales_summary_shows_seven_metrics_in_two_blocks_and_a_supporting_row(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['x-data="performanceSummary" @performance-filter.window="loadSummary($event.detail)"', 'x-data="performanceSalesSummary"'], false)
            ->assertDontSee('applySalesSummaryFilter', false)
            ->assertSeeInOrder([
                'Ringkasan Sales',
                'Hasil Penjualan',
                'Berdasarkan tanggal pembayaran',
                'Omzet',
                'Transaksi Berhasil',
                'Aktivitas Transaksi',
                'Berdasarkan tanggal transaksi dibuat',
                'Total Transaksi',
                'Konversi Transaksi',
                'Rata-rata Nilai Order',
                'Pembeli Unik',
                'Downloader',
            ])
            ->assertDontSee('Pengguna Baru')
            ->assertDontSee('Repeat Order')
            ->assertDontSee('Period Comparison');
    }

    public function test_each_sales_summary_card_shows_its_comparison_and_labelled_change_under_the_active_value(): void
    {
        $response = $this->actingAs($this->employee)->get('/dashboard')->assertOk();

        $response->assertSeeInOrder([
            'data-sales-summary-metric="revenue"',
            'x-text="salesCards.revenue.value"',
            'Pembanding:',
            'x-text="salesCards.revenue.comparison"',
            'Perubahan:',
            'aria-hidden="true" x-text="salesCards.revenue.change.symbol"',
            'class="sr-only" x-text="salesCards.revenue.change.label"',
            'x-text="salesCards.revenue.note"',
            'x-text="salesCards.revenue.detail"',
        ], false);

        $this->assertSame(7, substr_count($response->getContent(), 'data-sales-summary-metric='));
    }

    public function test_sales_summary_error_offers_coba_lagi_for_the_same_filter(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-text="salesSummaryError"', false)
            ->assertSee('@click="retrySalesSummary()"', false)
            ->assertSeeInOrder(['x-text="salesSummaryError"', 'Coba Lagi'], false);
    }

    public function test_dashboard_has_global_platform_period_and_comparison_filters(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="dashboardFilter(', false)
            ->assertSee('@performance-period="receivePeriod($event.detail)"', false)
            ->assertSee('id="filter-platforms-label"', false)
            ->assertSee('aria-controls="filter-platforms-options"', false)
            ->assertSee('@change="selectAllPlatforms()"', false)
            ->assertSee('@change="togglePlatform(platform.value)"', false)
            ->assertSee('Semua Platform')
            ->assertSee('id="filter-preset"', false)
            ->assertSee('@change="changePreset()"', false)
            ->assertSee('id="filter-comparison"', false)
            ->assertSee('@change="changeComparison()"', false)
            ->assertSeeInOrder(['Platform', 'Periode', 'Pembanding'])
            ->assertDontSee('id="filter-mode"', false)
            ->assertDontSee('toggleYear(year)', false);
    }

    public function test_custom_ranges_have_labelled_inputs_with_errors_under_them(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['x-if="isDateRange"', 'Rentang Tanggal', 'for="filter-start"', 'Tanggal Mulai', 'for="filter-end"', 'Tanggal Akhir', 'aria-describedby="filter-end-error"', 'id="filter-end-error"'], false)
            ->assertSee('x-model="filter.date_to"', false)
            ->assertSee(':aria-invalid="Boolean(filterErrors.date_to).toString()"', false)
            ->assertSeeInOrder(['x-if="isCustomComparison"', 'Rentang Pembanding Khusus', 'for="filter-comparison-start"', 'Tanggal Mulai Pembanding', 'for="filter-comparison-end"', 'Tanggal Akhir Pembanding', 'id="filter-comparison-end-error"'], false)
            ->assertSee('x-text="filterErrors.comparison_to"', false);
    }

    public function test_filter_shows_the_resolved_period_status_and_empty_data_notice(): void
    {
        $response = $this->actingAs($this->employee)->get('/dashboard');
        $filterCard = str($response->getContent())->betweenFirst('data-dashboard-section="filter"', 'data-dashboard-section="sales-summary"');
        $this->assertStringContainsString('Export Data', $filterCard);
        $this->assertStringNotContainsString('Rentang aktif', $filterCard);

        $response
            ->assertOk()
            ->assertSee('role="status"', false)
            ->assertSee('x-text="!filterPanelOpen ? filterStatus : \'\'"', false)
            ->assertSeeInOrder(['Rentang aktif', 'periodInfo?.provisionalLabel', 'Rentang pembanding', 'Batas lengkap', 'Catatan pembanding', 'Rentang yang dipakai untuk perubahan', 'Durasi'], false)
            ->assertSee('x-show="emptyMessage"', false)
            ->assertSeeInOrder(['data-dashboard-section="filter"', 'data-dashboard-section="sales-summary"', 'Ringkasan Sales</h2>', 'Rentang aktif', 'x-text="emptyMessage"'], false)
            ->assertSee('Pantau penjualan dan transaksi per platform.');
    }

    public function test_cards_shimmer_and_tables_show_a_spinner_while_loading(): void
    {
        $response = $this->actingAs($this->employee)->get('/dashboard')->assertOk();
        $html = $response->getContent();

        $this->assertSame(7, substr_count($html, 'x-show="salesSummaryLoading"'), 'Every Ringkasan Sales value turns into shimmer bars.');
        $this->assertSame(7, substr_count($html, 'x-show="!salesSummaryLoading"'));
        $this->assertSame(14, substr_count($html, 'animate-shimmer'));
        $response->assertDontSee('blur-[2px]', false);

        foreach (['paymentLoading', 'productLoading'] as $state) {
            $response->assertSee('x-show="'.$state.'"', false);
        }
        $response->assertSee('x-show="trendLoading && !hasPoints"', false);
        $response->assertSee('x-show="hourlyLoading && !hasSlots"', false);
        $response->assertSee('x-show="listLoading"', false);
        $this->assertSame(11, substr_count($html, 'size-8 animate-spin'));
        $response->assertDontSee('Loading && contributionState', false);
    }

    public function test_the_filter_section_has_one_dashboard_report_export_that_follows_the_screen_choices(): void
    {
        $response = $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="dashboardReportExport"', false)
            ->assertSee('@performance-trend-granularity.window="rememberGranularity($event.detail)"', false)
            ->assertSee('@performance-purchase-day.window="rememberDay($event.detail)"', false)
            ->assertSee(':disabled="exporting || filterInvalid"', false)
            ->assertSee('@click="exportReport()"', false)
            ->assertSee('Export Data')
            ->assertDontSee('Ekspor Laporan Dashboard')
            ->assertDontSee('CSV');

        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'data-dashboard-slot="dashboard-export"'));
    }

    public function test_platform_filter_lists_platforms_from_database(): void
    {
        Platform::factory()->create(['slug' => 'jadiasn', 'name' => 'JadiASN']);
        Platform::factory()->create(['slug' => 'cerebrum', 'name' => 'Cerebrum']);

        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['cerebrum', 'Cerebrum', 'jadiasn', 'JadiASN']);
    }

    public function test_performance_page_has_trend_analysis_controls(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Analisis Tren &amp; Performa', false)
            ->assertSee('x-data="performanceTrend"', false)
            ->assertSee('@performance-filter.window="applyFilter($event.detail)"', false)
            ->assertSeeInOrder(['aria-label="Pengelompokan"', 'aria-label="Legenda grafik tren"', 'x-ref="canvas"', 'Waktu aktif', 'Waktu pembanding'], false)
            ->assertSee('@click="setGranularity(option.value)"', false)
            ->assertSee(':disabled="isGranularityDisabled(option.value)"', false)
            ->assertSee('@click="toggleSeries(item.key)"', false)
            ->assertSee(':aria-pressed="isSeriesVisible(item.key).toString()"', false)
            ->assertSee('@keydown.arrow-right.prevent="movePoint(1)"', false)
            ->assertSee('@keydown.arrow-left.prevent="movePoint(-1)"', false)
            ->assertDontSee('aria-label="Metrik"', false)
            ->assertDontSee('id="trend-chart"', false);
    }

    public function test_downloader_section_has_a_chart_and_an_expandable_five_column_table(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="performanceDownloader"', false)
            ->assertSee('@performance-filter.window="applyDownloaderFilter($event.detail)"', false)
            ->assertSeeInOrder(['data-dashboard-section="downloader"', 'aria-label="Legenda grafik Downloader"', 'x-ref="downloaderCanvas"', 'Lihat Rincian', 'id="downloader-details"'], false)
            ->assertSee('aria-controls="downloader-details"', false)
            ->assertSee(':aria-expanded="detailsOpen.toString()"', false)
            ->assertSee('@click.outside="closeDownloaderPoint()"', false)
            ->assertSeeInOrder(['>Periode Aktif</th>', '>Downloader</th>', '>Periode Pembanding</th>', '>Downloader Pembanding</th>', '>Perubahan</th>'], false);
    }

    public function test_performance_page_has_platform_contribution_section(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Kontribusi Platform')
            ->assertSee('x-data="performanceContribution"', false)
            ->assertSee('@performance-filter.window="applyContributionFilter($event.detail)"', false)
            ->assertDontSee('contributionCanvas', false)
            ->assertDontSee('role="tooltip"', false)
            ->assertSeeInOrder(['Analisis Tren &amp; Performa', 'Kontribusi Platform'], false);
    }

    public function test_platform_contribution_has_an_accessible_mode_switch(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['id="performance-contribution-title"', 'role="radiogroup" aria-label="Mode Kontribusi Platform"', 'x-for="mode in contributionModes"', 'type="radio" name="platform-contribution-mode"', ':checked="isContributionMode(mode.value)"', '@change="setContributionMode(mode.value)"'], false);
    }

    public function test_platform_contribution_table_pins_platform_and_shows_comparison_under_each_value(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['id="platform-contribution-table"', 'class="overflow-x-auto', 'x-for="column in contributionColumns"', "'sticky left-0 z-10 w-40 bg-soft'", 'x-text="column.basis"'], false)
            ->assertSeeInOrder(['x-for="row in contributionRows"', 'class="sticky left-0 z-10 w-40 bg-surface', 'x-for="cell in row.cells"', 'x-text="cell.value"', 'x-text="cell.note"'], false)
            ->assertSee('x-text="ratioNote"', false);
    }

    public function test_platform_contribution_status_details_open_with_a_keyboard_button_in_transaksi_mode(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['type="button"', 'x-show="canShowStatusDetails"', 'aria-controls="platform-contribution-table"', ':aria-expanded="statusDetailsShown.toString()"', '@click="toggleStatusDetails()"', 'Tampilkan Rincian Status'], false)
            ->assertSeeInOrder(['x-show="statusDetailsShown"', 'Rincian Status', 'Kelompok tanggal dibuat', 'x-for="status in row.statuses"'], false);
    }

    public function test_platform_contribution_shows_loading_and_error_states(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee("contributionState === 'loading'", false)
            ->assertSee('contributionState === &#039;error&#039;', false)
            ->assertSee('? contributionError : ', false);
    }

    public function test_transaction_status_chart_shows_bars_with_purchases_and_claims_and_the_subtotal_under_it(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="performanceTransactionStatus"', false)
            ->assertSee('@performance-filter.window="applyStatusFilter($event.detail)"', false)
            ->assertSeeInOrder([
                'data-dashboard-section="transaction-status"',
                'id="dashboard-transaction-status-title"',
                'id="transaction-status-chart"',
                'x-for="bar in statusBars"',
                'x-text="bar.label"',
                'x-text="bar.value"',
                'x-text="bar.share"',
                'x-text="bar.breakdown"',
                'x-text="statusNominalLabel"',
                'x-text="bar.nominal"',
                'data-transaction-status-subtotal',
                'x-text="statusSubtotal.label"',
                'x-text="statusUnknownNote"',
            ], false)
            ->assertSee("statusState === 'loading'", false)
            ->assertSee('statusState === &#039;error&#039;', false)
            ->assertSee('? statusError : ', false);
    }

    public function test_composition_bar_details_open_on_focus_and_tap(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder([':aria-controls="`transaction-status-detail-${bar.key}`"', '@focus="openStatusDetail(bar.key)"', '@click="openStatusDetail(bar.key)"', 'x-show="isStatusDetailOpen(bar.key)"'], false)
            ->assertSeeInOrder([':aria-controls="`product-type-detail-${bar.id}`"', '@focus="openProductTypeDetail(bar.id)"', '@click="openProductTypeDetail(bar.id)"', 'x-show="isProductTypeDetailOpen(bar.id)"'], false);
    }

    public function test_each_composition_chart_has_its_own_labelled_comparison_toggle(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['data-dashboard-section="transaction-status"', 'aria-label="Tampilkan Pembanding Status Transaksi"', 'aria-controls="transaction-status-chart"', ':aria-pressed="statusComparisonShown.toString()"', '@click="toggleStatusComparison()"'], false)
            ->assertSeeInOrder(['data-dashboard-section="product-type"', 'aria-label="Tampilkan Pembanding Perdana vs Perpanjangan"', 'aria-controls="product-type-chart"', ':aria-pressed="productTypeComparisonShown.toString()"', '@click="toggleProductTypeComparison()"'], false)
            ->assertSee('x-show="statusComparisonVisible"', false)
            ->assertSee('x-show="productTypeComparisonVisible"', false);
    }

    public function test_product_type_chart_has_a_labelled_metric_choice_and_conversion_under_the_chart(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="performanceProductType"', false)
            ->assertSee('@performance-filter.window="applyProductTypeFilter($event.detail)"', false)
            ->assertSeeInOrder([
                'id="dashboard-product-type-title"',
                'role="radiogroup" aria-label="Metrik Perdana vs Perpanjangan"',
                ':aria-checked="isProductTypeMetric(metric.value).toString()"',
                '@click="setProductTypeMetric(metric.value)"',
                'id="product-type-chart"',
                'x-for="bar in productTypeBars"',
                'data-product-type-conversion',
                'Konversi per Tipe',
                'x-for="conversion in productTypeConversions"',
                'x-text="conversion.detail"',
                'x-text="conversion.note"',
            ], false)
            ->assertSee('productTypeState === &#039;error&#039;', false);
    }

    public function test_payment_method_section_listens_to_the_global_filter_and_comes_after_platform_contribution(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="performancePaymentMethod"', false)
            ->assertSee('@performance-filter.window="applyPaymentFilter($event.detail)"', false)
            ->assertDontSee('setPaymentParameter', false)
            ->assertDontSee('x-ref="paymentCanvas"', false)
            ->assertSeeInOrder(['Kontribusi Platform', 'Metode Pembayaran'], false);
    }

    public function test_payment_method_table_shows_comparisons_under_values_and_a_keyboard_status_detail(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-for="column in paymentColumns"', false)
            ->assertSee('id="payment-method-table"', false)
            ->assertSee(":class=\"column.key === 'payment_method' ? 'sticky left-0 z-10 w-44 bg-soft' : 'text-right'\"", false)
            ->assertSeeInOrder([
                'x-for="row in paymentRows"',
                'x-text="row.name"',
                ':aria-expanded="isPaymentDetailOpen(row.key).toString()"',
                '@click="togglePaymentDetail(row.key)"',
                'Rincian',
                'x-for="cell in row.cells"',
                'x-text="cell.value"',
                'x-text="cell.note"',
                'Pembanding:',
                'x-text="cell.comparison"',
                'aria-hidden="true" x-text="cell.change.symbol"',
                'class="sr-only" x-text="cell.change.label"',
                'x-text="cell.change.text"',
                'x-show="isPaymentDetailOpen(row.key)"',
                'x-for="group in row.details"',
            ], false);
    }

    public function test_payment_method_section_has_loading_empty_and_error_states(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee("paymentState === 'loading'", false)
            ->assertSee('paymentState === &#039;error&#039;', false)
            ->assertSee("x-show=\"paymentState === 'empty'\"", false)
            ->assertSee('x-text="paymentEmptyMessage"', false)
            ->assertSee('? paymentError : ', false)
            ->assertDontSee('retryPayment', false)
            ->assertDontSee('closePaymentDetail', false);
    }

    public function test_performance_page_has_peak_purchase_hours_after_product_performance(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Jam Ramai Pembelian')
            ->assertSee('x-data="performancePurchaseTime"', false)
            ->assertSee('@performance-filter.window="applyFilter($event.detail)"', false)
            ->assertSeeInOrder(['Metode Pembayaran', 'Performa Produk', 'Jam Ramai Pembelian'], false)
            ->assertDontSee('Waktu Pembelian');
    }

    public function test_peak_purchase_hours_has_day_choice_comparison_switch_chart_and_states(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-show="daySelectable"', false)
            ->assertSee('@change="setDay($event.target.value)"', false)
            ->assertSee('Tampilkan Pembanding')
            ->assertSee(':aria-checked="comparisonShown.toString()"', false)
            ->assertSee(':disabled="!comparisonAvailable"', false)
            ->assertSee('x-ref="canvas"', false)
            ->assertSee(':aria-label="chartLabel"', false)
            ->assertSee('@keydown.arrow-right.prevent="moveSlot(1)"', false)
            ->assertSee('x-text="unavailableNote"', false)
            ->assertSee('Lihat tabel per jam')
            ->assertSee('@click="retry()"', false);
    }

    public function test_theme_toggle_is_in_the_sidebar_outside_creative_desk(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['id="sidebar"', 'data-theme-toggle', '</aside>'], false);
    }

    public function test_sidebar_links_performance_page_and_marks_it_active(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Analitik', 'Dashboard', 'Pekerjaan', 'Sistem'])
            ->assertSee('href="'.route('dashboard').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_page_and_browser_tab_are_titled_dashboard(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('<title>Dashboard — simarsel</title>', false)
            ->assertSee('<h1 class="text-2xl font-bold tracking-tight text-ink">Dashboard</h1>', false)
            ->assertDontSee('Ringkasan Performa');
    }

    public function test_dashboard_sections_follow_the_reading_order(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder([
                'data-dashboard-section="filter"',
                'data-dashboard-section="sales-summary"',
                'data-dashboard-section="trend"',
                'data-dashboard-section="platform-contribution"',
                'data-dashboard-section="downloader"',
                'data-dashboard-section="transaction-status"',
                'data-dashboard-section="product-type"',
                'data-dashboard-section="payment-method"',
                'data-dashboard-section="product-performance"',
                'data-dashboard-section="purchase-time"',
                'data-dashboard-section="transactions"',
            ], false)
            ->assertSeeInOrder(['Ringkasan Sales', 'Downloader', 'Status Transaksi', 'Perdana vs Perpanjangan', 'Metode Pembayaran', 'Performa Produk', 'Jam Ramai Pembelian', 'Daftar Transaksi']);
    }

    public function test_paired_blocks_stack_on_phones_and_sit_side_by_side_on_wide_screens(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['data-dashboard-section="sales-summary"', 'class="mt-3 grid gap-4 lg:grid-cols-2"', 'data-sales-summary-block="sales-result"', 'class="mt-3 grid gap-3 sm:grid-cols-2"', 'data-sales-summary-block="transaction-activity"', 'class="mt-3 grid gap-3 sm:grid-cols-2"', 'data-sales-summary-block="supporting"'], false)
            ->assertSeeInOrder(['class="mt-4 grid gap-4 lg:grid-cols-2"', 'data-dashboard-section="transaction-status"', 'data-dashboard-section="product-type"'], false);
    }

    public function test_compact_header_keeps_the_active_period_and_an_accessible_filter_button(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="dashboardShell"', false)
            ->assertSeeInOrder(['data-dashboard-compact-header', 'x-text="activeRangeLabel || \'Mengambil periode…\'"', 'aria-label="Buka panel filter dashboard"'], false)
            ->assertSee('aria-controls="dashboard-filter-panel"', false)
            ->assertSee(':aria-expanded="filterPanelOpen.toString()"', false)
            ->assertSeeInOrder(['id="dashboard-filter-panel"', 'x-dialog="filterPanelOpen"', 'aria-modal="true"', '@keydown.escape.stop="closeFilterPanel()"', 'data-dashboard-slot="filter-panel"'], false)
            ->assertSeeInOrder(['data-dashboard-slot="filter-panel"', 'id="panel-filter-platforms-label"', 'id="panel-filter-preset"', 'id="panel-filter-comparison"', 'for="panel-filter-end"', 'x-text="filterPanelOpen ? filterStatus : \'\'"', 'Catatan pembanding'], false)
            ->assertSeeInOrder(['data-dashboard-compact-header', 'x-ref="pageHeader"'], false);
    }

    public function test_export_actions_sit_in_their_own_sections(): void
    {
        $response = $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['x-ref="pageHeader"', '</header>', 'data-dashboard-section="filter"', 'data-dashboard-slot="dashboard-export"', 'Export Data', 'data-dashboard-section="sales-summary"'], false)
            ->assertSeeInOrder(['data-dashboard-section="transactions"', 'data-dashboard-slot="transactions-export"', 'Export Daftar Transaksi'], false)
            ->assertSeeInOrder(['x-data="transactionExport"', '@click="exportList()"', 'Export Daftar Transaksi', '</main>'], false);

        $html = $response->getContent();
        $headerStart = strpos($html, 'x-ref="pageHeader"');
        $header = substr($html, $headerStart, strpos($html, '</header>', $headerStart) - $headerStart);
        $this->assertStringNotContainsString('dashboard-export', $header);
        $this->assertStringNotContainsString('Export Data', $header);
    }

    public function test_transaction_list_shows_nine_columns_in_order_with_its_local_filters(): void
    {
        $response = $this->actingAs($this->employee)->get('/dashboard')->assertOk();

        $response
            ->assertSee('x-data="performanceTransactions"', false)
            ->assertSeeInOrder(['data-dashboard-section="transactions"', 'id="dashboard-transactions-title"', 'role="search"', 'Cari ID, nama, email, atau telepon', 'aria-label="Dasar Tanggal"', 'Filter Lainnya'], false)
            ->assertSeeInOrder(['>ID Transaksi</th>', '>Tanggal Dibuat</th>', '>Tanggal Dibayar</th>', '>Platform</th>', '>Produk</th>', '>Customer</th>', '>Metode Pembayaran</th>', '>Nominal Tagihan</th>', '>Status</th>'], false)
            ->assertSee('Tidak Berhasil')
            ->assertSee('@click="resetLocal()"', false)
            ->assertSee('Reset Filter Daftar')
            ->assertSee('@click="goToPage(page + 1)"', false)
            ->assertDontSee('data-dashboard-slot="transactions"', false);
    }

    public function test_transaction_list_follows_only_the_main_filter_and_keeps_the_id_column_in_view(): void
    {
        $html = $this->actingAs($this->employee)->get('/dashboard')->assertOk()->getContent();
        $start = strpos($html, 'x-data="performanceTransactions"');
        $section = substr($html, $start, strpos($html, '</section>', $start) - $start);

        // AC-07: aggregate figures dispatch nothing this list listens to; only the main filter reloads it.
        $this->assertSame(1, preg_match_all('/@[a-z-]+\.window=/', $section));
        $this->assertStringContainsString('@performance-filter.window="applyFilter($event.detail)"', $section);
        $this->assertStringContainsString('sticky left-0', $section);
        $this->assertStringContainsString('@click="openDetail(row.id)"', $section);
    }

    public function test_transaction_detail_is_a_labelled_dialog_with_retry_and_close(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['id="transaction-detail"', 'x-dialog="detailOpen"', 'role="dialog"', 'aria-modal="true"', 'aria-labelledby="transaction-detail-title"'], false)
            ->assertSee('@click="retryDetail()"', false)
            ->assertSee('Coba Lagi')
            ->assertSeeInOrder(['Rincian Keuangan', 'Anggota Grup'], false)
            ->assertSeeInOrder(['id="transaction-more-filters"', 'x-dialog="moreOpen"', 'aria-labelledby="transaction-more-filters-title"'], false);
    }

    public function test_product_performance_table_sits_between_payment_method_and_purchase_time_and_listens_to_the_global_filter(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-data="performanceProductPerformance"', false)
            ->assertSee('@performance-filter.window="applyProductFilter($event.detail)"', false)
            ->assertDontSee('data-dashboard-slot="product-performance"', false)
            ->assertSeeInOrder([
                'data-dashboard-section="payment-method"',
                'data-dashboard-section="product-performance"',
                'id="dashboard-product-performance-title"',
                'Performa Produk',
                'data-dashboard-section="purchase-time"',
            ], false);
    }

    public function test_product_performance_has_labelled_search_and_sort_above_the_table_and_pagination_under_it(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder([
                'data-dashboard-section="product-performance"',
                'for="product-performance-search"',
                'Cari produk',
                'id="product-performance-search"',
                'type="search"',
                'maxlength="100"',
                'x-model="productSearch"',
                '@input.debounce.400ms="searchProducts()"',
                'for="product-performance-sort"',
                'Urutkan',
                '@change="sortProducts($event.target.value)"',
                'x-for="option in productSorts"',
                'id="product-performance-table"',
                'aria-label="Halaman Performa Produk"',
                '@click="goToProductPage(productPagination.current - 1)">Sebelumnya',
                'x-text="productPagination.page"',
                '@click="goToProductPage(productPagination.current + 1)">Berikutnya',
                'data-dashboard-section="purchase-time"',
            ], false)
            ->assertDontSee('product-performance-direction', false)
            ->assertDontSee('productPagination.range', false);
    }

    public function test_product_performance_table_pins_the_product_and_its_platform_and_opens_status_details_with_a_button(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('x-for="column in productColumns"', false)
            ->assertSee(":class=\"column.key === 'product' ? 'sticky left-0 z-10 w-52 bg-soft' : 'text-right'\"", false)
            ->assertSeeInOrder([
                'x-for="row in productRows"',
                'class="sticky left-0 z-10 w-52 bg-surface',
                'x-text="row.name"',
                'x-text="row.platform"',
                ':aria-expanded="isProductDetailOpen(row.key).toString()"',
                ':aria-controls="row.detailId"',
                '@click="toggleProductDetail(row.key)"',
                'Rincian',
                'x-for="cell in row.cells"',
                'x-text="cell.value"',
                'x-show="isProductDetailOpen(row.key)"',
                ':id="row.detailId"',
                'x-for="group in row.details"',
            ], false);
    }

    public function test_product_performance_has_loading_empty_no_match_and_error_states(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee("productState === 'loading'", false)
            ->assertSeeInOrder(['productState === &#039;error&#039;', 'role="alert"', 'productError', 'retryProducts()'], false)
            ->assertSeeInOrder(["x-show=\"productState === 'empty'\"", 'x-text="productEmptyMessage"'], false)
            ->assertSeeInOrder(["x-show=\"productState === 'no-match'\"", 'x-text="productNoMatchMessage"', 'clearProductSearch(); $refs.productSearch.focus()', 'Hapus Pencarian'], false);
    }

    public function test_dashboard_does_not_load_the_legacy_products_frontend(): void
    {
        $this->actingAs($this->employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('/api/products', false)
            ->assertDontSee('productOverview', false)
            ->assertDontSee('performance/products', false);
    }
}
