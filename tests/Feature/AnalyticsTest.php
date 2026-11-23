<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\QrCode;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AnalyticsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_bot_views_are_recorded_without_inflating_public_counters(): void
    {
        $page = Page::factory()->published()->create();

        $this->withServerVariables([
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        ])->get(route('public.page', $page->public_id))
            ->assertOk();

        $this->assertSame(0, (int) $page->fresh()->views_count);
        $this->assertDatabaseHas('page_views', [
            'page_id' => $page->id,
            'is_bot' => 1,
        ]);
    }

    public function test_repeated_views_from_the_same_visitor_are_deduplicated(): void
    {
        $page = Page::factory()->published()->create();

        $request = $this
            ->withCookie('qr_visitor', 'visitor-analytics-1')
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.21']);

        $request->get(route('public.page', $page->public_id))->assertOk();
        $request->get(route('public.page', $page->public_id))->assertOk();

        $this->assertSame(1, (int) $page->fresh()->views_count);
        $this->assertDatabaseCount('page_views', 1);
    }

    public function test_scan_and_view_counters_are_recorded_separately(): void
    {
        $page = Page::factory()->published()->create();
        $qrCode = QrCode::query()->create([
            'page_id' => $page->id,
            'token' => $page->qr_token,
            'target_url' => $page->qrUrl(),
        ]);

        $this->withCookie('qr_visitor', 'visitor-analytics-2')
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.22'])
            ->get(route('public.qr', $qrCode->token))
            ->assertRedirect();

        $this->withCookie('qr_visitor', 'visitor-analytics-2')
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.22'])
            ->get(route('public.page', ['publicId' => $page->public_id, 'src' => 'qr']))
            ->assertOk();

        $fresh = $page->fresh();
        $this->assertSame(1, (int) $fresh->scans_count);
        $this->assertSame(1, (int) $fresh->views_count);
        $this->assertTrue((bool) DB::table('page_views')->first()->is_qr);
    }

    public function test_analytics_tables_do_not_store_raw_ip_user_agent_or_cookie(): void
    {
        $page = Page::factory()->published()->create();

        $this->withCookie('qr_visitor', 'raw-cookie-secret')
            ->withServerVariables([
                'HTTP_USER_AGENT' => 'RawUserAgent/9.9',
                'REMOTE_ADDR' => '192.0.2.99',
            ])
            ->get(route('public.page', $page->public_id))
            ->assertOk();

        $row = (array) DB::table('page_views')->first();
        $serialized = implode('|', array_map(static fn (mixed $value): string => (string) $value, $row));

        $this->assertStringNotContainsString('192.0.2.99', $serialized);
        $this->assertStringNotContainsString('RawUserAgent/9.9', $serialized);
        $this->assertStringNotContainsString('raw-cookie-secret', $serialized);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $row['visitor_hash']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $row['user_agent_hash']);
    }

    public function test_admin_can_export_period_csv(): void
    {
        $admin = User::factory()->create();
        $page = Page::factory()->published()->create(['title' => 'Страница для экспорта']);

        $response = $this->actingAs($admin)
            ->get(route('admin.analytics.export', [
                'from' => now()->subDay()->toDateString(),
                'to' => now()->addDay()->toDateString(),
            ]))
            ->assertOk();

        $this->assertStringContainsString('Страница для экспорта', (string) $response->streamedContent());
    }
}
