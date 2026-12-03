<?php

namespace Tests\Unit;

use App\Services\BigiSubService;
use App\Services\UtilityPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BigiSubUtilityFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_extracts_nested_electricity_token_units_and_ref_from_bigisub_v2_payload(): void
    {
        config()->set('services.bigisub.api_token', 'test_token');
        config()->set('services.bigisub.pin', '1234');
        config()->set('services.bigisub.simulate', false);

        Http::fake([
            'https://api.bigisub.ng/api/v2/bills/electricity/pay/' => Http::response([
                'success' => true,
                'message' => 'Electricity payment successful',
                'data' => [
                    'order_id' => 'BIGI-ELC-998877',
                    'purchased_code' => 'Token : 4123-5678-9012-3456-7890',
                    'units' => '15.2 kWh',
                ],
            ], 200),
        ]);

        $svc = app(BigiSubService::class);
        $res = $svc->payElectricity('abuja-electric', '0163251063562', 'prepaid', 1000, 'ABBE PAUL OSAGIE', '08077406889', 'UTL-ELC-TEST01');

        $this->assertTrue($res['success']);
        $this->assertSame('4123-5678-9012-3456-7890', $res['token']);
        $this->assertSame('15.2 kWh', $res['units']);
        $this->assertSame('BIGI-ELC-998877', $res['provider_reference']);
    }

    public function test_extracts_electricity_token_from_message_string_fallback(): void
    {
        $svc = app(BigiSubService::class);
        $meta = $svc->extractElectricityMetadata([
            'success' => true,
            'message' => 'Recharge successful. Token: 5511-2233-4455-6677-8899 (14.8 kWh)',
            'data' => ['reference' => 'REF-ABC-123'],
        ]);

        $this->assertSame('5511-2233-4455-6677-8899', $meta['token']);
        $this->assertSame('14.8 kWh', $meta['units']);
        $this->assertSame('REF-ABC-123', $meta['provider_reference']);
    }

    public function test_betting_validate_and_fund_passes_validation_reference_and_is_enabled_by_default(): void
    {
        config()->set('services.bigisub.api_token', 'test_token');
        config()->set('services.bigisub.pin', '1234');
        config()->set('services.bigisub.simulate', false);

        Http::fake([
            'https://api.bigisub.ng/api/v2/betting/validate/' => Http::response([
                'success' => true,
                'message' => 'Customer validated successfully',
                'data' => [
                    'biller_code' => 'biller-sporty-bet',
                    'customer_id' => '08077406889',
                    'customer_name' => 'ANDY PRECIOUS',
                    'requires_validation_ref' => true,
                    'validation_reference' => 'BIGI-VR-XYZ123',
                ],
            ], 200),
            'https://api.bigisub.ng/api/v2/betting/fund/' => Http::response([
                'success' => true,
                'message' => 'Betting account funded successfully',
                'data' => [
                    'order_id' => 'BET-ORD-555',
                    'status' => 'successful',
                ],
            ], 200),
        ]);

        $pricing = app(UtilityPricingService::class)->calculateBettingPricing(1000.0);
        $this->assertTrue($pricing['is_enabled']);

        $svc = app(BigiSubService::class);
        $val = $svc->verifyBettingCustomer('sportybet', '08077406889');
        $this->assertTrue($val['success']);
        $this->assertSame('BIGI-VR-XYZ123', $val['validation_reference']);

        $fund = $svc->fundBetting('sportybet', '08077406889', 1000.0, 'UTL-BET-TEST01', $val['validation_reference']);
        $this->assertTrue($fund['success']);
        $this->assertSame('BET-ORD-555', $fund['provider_reference']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.bigisub.ng/api/v2/betting/fund/'
                && ($request['validation_reference'] ?? null) === 'BIGI-VR-XYZ123'
                && ($request['biller_code'] ?? null) === 'biller-sporty-bet';
        });

        // End-to-end test through UtilityService::processBettingFunding()
        $user = \App\Models\User::factory()->create([
            'walletBalance' => 10.0,
            'account_status' => 'active',
        ]);
        $tx = app(\App\Services\UtilityService::class)->processBettingFunding($user, [
            'platform' => 'sportybet',
            'customer_id' => '08077406889',
            'customer_name' => 'ANDY PRECIOUS',
            'validation_reference' => 'BIGI-VR-XYZ123',
            'amount' => 1000,
        ]);

        $this->assertSame('completed', $tx->status);
        $this->assertSame('BET-ORD-555', $tx->provider_reference);
    }
}

