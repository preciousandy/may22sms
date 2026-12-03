<?php

use App\Models\Setting;
use App\Models\UtilityTransaction;
use App\Services\BigiSubService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure betting utility pricing toggle is enabled so users can fund betting wallets
        if (Schema::hasTable('settings')) {
            Setting::updateOrCreate(
                ['key' => 'utility_betting_enabled'],
                ['value' => '1']
            );
        }

        // Backfill missing tokens, units & provider references on existing electricity receipts from saved response_payload
        if (Schema::hasTable('utility_transactions')) {
            $svc = app(BigiSubService::class);
            UtilityTransaction::where('service_type', 'electricity')
                ->whereNotNull('response_payload')
                ->chunkById(100, function ($rows) use ($svc) {
                    foreach ($rows as $tx) {
                        if (!is_array($tx->response_payload)) {
                            continue;
                        }
                        $meta = $svc->extractElectricityMetadata($tx->response_payload);
                        $dirty = false;
                        if (empty($tx->token) && !empty($meta['token'])) {
                            $tx->token = $meta['token'];
                            $dirty = true;
                        }
                        if (empty($tx->units) && !empty($meta['units'])) {
                            $tx->units = $meta['units'];
                            $dirty = true;
                        }
                        if (empty($tx->provider_reference) && !empty($meta['provider_reference'])) {
                            $tx->provider_reference = $meta['provider_reference'];
                            $dirty = true;
                        }
                        if ($dirty) {
                            $tx->save();
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // Non-destructive data migration
    }
};

