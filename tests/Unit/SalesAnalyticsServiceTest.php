<?php

namespace Tests\Unit;

use App\Models\BoostOrder;
use App\Models\BoostService;
use App\Models\FundingTransaction;
use App\Models\LogOrder;
use App\Models\Setting;
use App\Models\SmsOrder;
use App\Models\User;
use App\Services\SalesAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesAnalyticsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_calculates_real_sales_api_spend_net_profit_and_excludes_refunds_and_wallet_deposits(): void
    {
        Setting::updateOrCreate(['key' => 'ngn_per_usd'], ['value' => '1500']);
        Setting::updateOrCreate(['key' => 'sms_markup_percent'], ['value' => '25']); // 25% markup -> 20% gross margin
        Setting::updateOrCreate(['key' => 'boost_markup_percent'], ['value' => '20']);

        $user = User::factory()->create(['account_status' => 'active']);

        // 1. Wallet deposit of $100 (₦150,000) -> MUST NOT be counted as service sales revenue
        FundingTransaction::create([
            'user_id' => $user->id,
            'payment_method' => 'pocketfi',
            'provider' => 'pocketfi',
            'currency' => 'NGN',
            'amount' => 150000,
            'amount_usd' => 100.00,
            'rate_ngn_per_usd' => 1500,
            'reference' => 'FUND-TEST-1',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        // 2. Completed SMS order: $1.25 (₦1,875.00). At 25% markup, wholesale cost = ₦1,500.00, net profit = ₦375.00
        SmsOrder::create([
            'user_id' => $user->id,
            'provider' => 'herosms',
            'order_id' => 'HERO-101',
            'phone_number' => '16069452388',
            'country' => 'usa',
            'operator' => 'any',
            'product' => 'whatsapp',
            'price' => 1.25,
            'status' => 'RECEIVED',
            'sms_code' => '780456',
        ]);

        // 3. Refunded SMS order: $2.00 (₦3,000.00) -> MUST be excluded from Total Sales and counted in Refunded
        SmsOrder::create([
            'user_id' => $user->id,
            'provider' => 'herosms',
            'order_id' => 'HERO-102',
            'phone_number' => '18102967246',
            'country' => 'usa',
            'operator' => 'any',
            'product' => 'whatsapp',
            'price' => 2.00,
            'status' => 'CANCELED',
        ]);

        // 4. Completed Boost order with exact wholesale rate from BoostService
        $boostSvc = BoostService::create([
            'jap_service_id' => 9001,
            'name' => 'Instagram Real Followers',
            'category' => 'Instagram',
            'type' => 'Default',
            'rate' => 1.00, // $1.00 per 1,000 wholesale cost (₦1,500.00)
            'min' => 100,
            'max' => 10000,
            'is_active' => true,
        ]);

        BoostOrder::create([
            'user_id' => $user->id,
            'boost_service_id' => $boostSvc->id,
            'jap_order_id' => 55501,
            'link' => 'https://instagram.com/may22sms',
            'quantity' => 1000, // Wholesale cost = $1.00 = ₦1,500.00
            'charge' => 1.50,   // Sold to user = $1.50 = ₦2,250.00 -> Profit = ₦750.00
            'status' => 'Completed',
        ]);

        // 5. Completed Log order: $2.00 (₦3,000.00)
        LogOrder::create([
            'user_id' => $user->id,
            'total_amount' => 2.00,
            'total_items' => 1,
            'status' => 'completed',
        ]);

        $service = app(SalesAnalyticsService::class);
        $report = $service->buildDashboardAnalytics('30d', null, null, 'daily');
        $kpis = $report['kpis'];

        // Total Sales = ₦1,875 (SMS) + ₦2,250 (Boost) + ₦3,000 (Logs) = ₦7,125.00
        $this->assertEquals(7125.00, $kpis['total_sales_ngn']);
        $this->assertEquals(3, $kpis['total_completed_orders']);

        // API Spend = ₦1,500 (SMS) + ₦1,500 (Boost) + ₦0 (Logs default 0%) = ₦3,000.00
        $this->assertEquals(3000.00, $kpis['api_spend_ngn']);

        // Net Profit = ₦7,125.00 - ₦3,000.00 = ₦4,125.00
        $this->assertEquals(4125.00, $kpis['net_profit_ngn']);

        // Refunded = ₦3,000.00 (1 refunded SMS order)
        $this->assertEquals(3000.00, $kpis['refunded_ngn']);
        $this->assertEquals(1, $kpis['refunded_count']);

        // Wallet deposits tracked separately = ₦150,000.00
        $this->assertEquals(150000.00, $kpis['wallet_deposits_ngn']);
    }

    public function test_simulator_price_launch_updates_database_and_records_audit_log(): void
    {
        Setting::updateOrCreate(['key' => 'ngn_per_usd'], ['value' => '1500']);
        Setting::updateOrCreate(['key' => 'sms_markup_percent'], ['value' => '10']);

        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Super Admin']);
        $service = app(SalesAnalyticsService::class);

        // If wholesale cost is ₦1,000 and admin launches new selling price of ₦1,250 (+25% markup)
        $res = $service->applySimulatorPriceUpdate(
            'setting_percent',
            'sms_markup_percent',
            1250.00,
            1000.00,
            25.0,
            'HeroSMS Global Verification API',
            'Increase SMS markup from 10% to 25%',
            $admin,
            '127.0.0.1',
            'PHPUnit'
        );

        $this->assertEquals('25', Setting::where('key', 'sms_markup_percent')->value('value'));
        $history = $service->getPricingAuditHistory();
        $this->assertNotEmpty($history);
        $this->assertEquals('HeroSMS Global Verification API', $history[0]['service']);
        $this->assertEquals('Increase SMS markup from 10% to 25%', $history[0]['reason']);
    }
}

