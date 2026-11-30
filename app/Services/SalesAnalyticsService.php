<?php

namespace App\Services;

use App\Models\BoostOrder;
use App\Models\BoostService;
use App\Models\CryptoTransaction;
use App\Models\FundingTransaction;
use App\Models\LogItem;
use App\Models\LogOrder;
use App\Models\ServiceConfiguration;
use App\Models\Setting;
use App\Models\SmsOrder;
use App\Models\SportyBetCode;
use App\Models\UtilityTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SalesAnalyticsService
{
    /**
     * Get configured NGN per USD exchange rate.
     */
    public function getNgnPerUsd(): float
    {
        $rate = (float) (Setting::where('key', 'ngn_per_usd')->value('value') ?? 1500.0);

        return $rate > 0 ? $rate : 1500.0;
    }

    /**
     * Decimal-safe money rounding (to 2 decimal places via integer kobo/cents).
     */
    public function money(float $amount): float
    {
        return round($amount + 1e-9, 2);
    }

    /**
     * Resolve date range filter into [Carbon|null $from, Carbon|null $to, string $label, int $daysInPeriod].
     */
    public function resolveDateRange(string $period, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $now = Carbon::now();
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();

        if ($period === 'custom' && ($dateFrom || $dateTo)) {
            $from = $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : $today->copy()->subDays(29)->startOfDay();
            $to = $dateTo ? Carbon::parse($dateTo)->endOfDay() : $now->copy()->endOfDay();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
            $days = max(1, (int) $from->diffInDays($to) + 1);
            $label = $from->format('M j, Y') . ' – ' . $to->format('M j, Y');

            return [$from, $to, $label, $days];
        }

        return match ($period) {
            'today' => [$today->copy()->startOfDay(), $today->copy()->endOfDay(), 'Today (' . $today->format('M j, Y') . ')', 1],
            'yesterday' => [$yesterday->copy()->startOfDay(), $yesterday->copy()->endOfDay(), 'Yesterday (' . $yesterday->format('M j, Y') . ')', 1],
            '7d' => [$today->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay(), 'Last 7 Days', 7],
            '30d' => [$today->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), 'Last 30 Days', 30],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay(), 'This Month (' . $now->format('F Y') . ')', max(1, $now->day)],
            'last_month' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
                'Last Month (' . $now->copy()->subMonthNoOverflow()->format('F Y') . ')',
                $now->copy()->subMonthNoOverflow()->daysInMonth,
            ],
            'all' => [null, null, 'All Time', 30],
            default => [$today->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), 'Last 30 Days', 30],
        };
    }

    /**
     * Resolve SMS markup percentage for a country and service.
     */
    public function resolveSmsMarkupPercent(string $country = '', string $product = ''): float
    {
        $global = (float) (Setting::where('key', 'sms_markup_percent')->value('value') ?? 20.0);
        $cKey = strtolower(trim($country));
        $pKey = strtolower(trim($product));

        $baseMarkup = $global;
        $countryRaw = (string) (Setting::where('key', 'sms_markup_by_country')->value('value') ?? '');
        if ($countryRaw !== '' && $cKey !== '') {
            $decoded = json_decode($countryRaw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    if (strtolower(trim((string) $k)) === $cKey && is_numeric($v)) {
                        $baseMarkup = (float) $v;
                        break;
                    }
                }
            }
        }

        $serviceMarkup = 0.0;
        $serviceRaw = (string) (Setting::where('key', 'sms_markup_by_service')->value('value') ?? '');
        if ($serviceRaw !== '' && $pKey !== '') {
            $decoded = json_decode($serviceRaw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    if (strtolower(trim((string) $k)) === $pKey && is_numeric($v)) {
                        $serviceMarkup = (float) $v;
                        break;
                    }
                }
            }
        }

        return max(0.0, $baseMarkup + $serviceMarkup);
    }

    /**
     * Build complete financial analytics payload for the requested date range and granularity.
     */
    public function buildDashboardAnalytics(
        string $period = '30d',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        string $granularity = 'daily'
    ): array {
        $ngnPerUsd = $this->getNgnPerUsd();
        [$from, $to, $periodLabel, $daysInPeriod] = $this->resolveDateRange($period, $dateFrom, $dateTo);

        $smsGlobalMarkup = (float) (Setting::where('key', 'sms_markup_percent')->value('value') ?? 20.0);
        $boostGlobalMarkup = (float) (Setting::where('key', 'boost_markup_percent')->value('value') ?? 20.0);
        $logsWholesaleCostPercent = (float) (Setting::where('key', 'logs_wholesale_cost_percent')->value('value') ?? 0.0);

        $hasUtilityTable = Schema::hasTable('utility_transactions');
        $hasCryptoTable = Schema::hasTable('crypto_transactions');
        $hasSportyTable = Schema::hasTable('sporty_bet_code_user');

        $applyRange = function ($query, string $col = 'created_at') use ($from, $to) {
            if ($from !== null) {
                $query->where($col, '>=', $from);
            }
            if ($to !== null) {
                $query->where($col, '<=', $to);
            }

            return $query;
        };

        // =====================================================================
        // 1. VIRTUAL SMS VERIFICATION NUMBERS (HeroSMS, DaisySMS, 5SIM)
        // =====================================================================
        $smsCompletedStatuses = ['RECEIVED', 'COMPLETED', 'FINISHED'];
        $smsRefundedStatuses = ['CANCELED', 'CANCELLED', 'REFUNDED', 'TIMEOUT'];
        $smsPendingStatuses = ['PENDING', 'WAITING', 'pending'];

        $smsCompletedRows = $applyRange(SmsOrder::query()->whereIn('status', $smsCompletedStatuses))->get([
            'id', 'user_id', 'provider', 'product', 'country', 'phone_number', 'price', 'promo_discount_usd', 'status', 'created_at',
        ]);

        $smsSalesNgn = 0.0;
        $smsApiCostNgn = 0.0;
        $smsByProvider = [
            'herosms' => ['orders' => 0, 'sales_ngn' => 0.0, 'cost_ngn' => 0.0, 'refunded_orders' => 0, 'refunded_ngn' => 0.0],
            'daisysms' => ['orders' => 0, 'sales_ngn' => 0.0, 'cost_ngn' => 0.0, 'refunded_orders' => 0, 'refunded_ngn' => 0.0],
            '5sim' => ['orders' => 0, 'sales_ngn' => 0.0, 'cost_ngn' => 0.0, 'refunded_orders' => 0, 'refunded_ngn' => 0.0],
        ];
        $smsByProduct = [];

        foreach ($smsCompletedRows as $row) {
            $prov = strtolower((string) ($row->provider ?: 'herosms'));
            if (! isset($smsByProvider[$prov])) {
                $prov = 'herosms';
            }
            $saleNgn = $this->money(((float) $row->price) * $ngnPerUsd);
            $effMarkup = $this->resolveSmsMarkupPercent((string) $row->country, (string) $row->product);
            $costNgn = $this->money($saleNgn / (1.0 + ($effMarkup / 100.0)));

            $smsSalesNgn = $this->money($smsSalesNgn + $saleNgn);
            $smsApiCostNgn = $this->money($smsApiCostNgn + $costNgn);

            $smsByProvider[$prov]['orders']++;
            $smsByProvider[$prov]['sales_ngn'] = $this->money($smsByProvider[$prov]['sales_ngn'] + $saleNgn);
            $smsByProvider[$prov]['cost_ngn'] = $this->money($smsByProvider[$prov]['cost_ngn'] + $costNgn);

            $prodKey = strtolower(trim((string) ($row->product ?: 'other')));
            if (! isset($smsByProduct[$prodKey])) {
                $smsByProduct[$prodKey] = [
                    'product' => $prodKey,
                    'provider' => strtoupper($prov),
                    'orders' => 0,
                    'sales_ngn' => 0.0,
                    'cost_ngn' => 0.0,
                    'markup_percent' => $effMarkup,
                ];
            }
            $smsByProduct[$prodKey]['orders']++;
            $smsByProduct[$prodKey]['sales_ngn'] = $this->money($smsByProduct[$prodKey]['sales_ngn'] + $saleNgn);
            $smsByProduct[$prodKey]['cost_ngn'] = $this->money($smsByProduct[$prodKey]['cost_ngn'] + $costNgn);
        }

        $smsRefundedQuery = $applyRange(SmsOrder::query()->whereIn('status', $smsRefundedStatuses));
        $smsRefundedCount = (int) (clone $smsRefundedQuery)->count();
        $smsRefundedNgn = $this->money(((float) (clone $smsRefundedQuery)->sum('price')) * $ngnPerUsd);

        $smsPendingQuery = $applyRange(SmsOrder::query()->whereIn('status', $smsPendingStatuses));
        $smsPendingCount = (int) (clone $smsPendingQuery)->count();
        $smsPendingNgn = $this->money(((float) (clone $smsPendingQuery)->sum('price')) * $ngnPerUsd);

        // =====================================================================
        // 2. SOCIAL MEDIA BOOSTING (JustAnotherPanel / JAP SMM API)
        // =====================================================================
        $boostExcludedStatuses = ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed', 'pending', 'Pending'];
        $boostRefundStatuses = ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded'];
        $boostFailedStatuses = ['failed', 'Failed'];
        $boostPendingStatuses = ['pending', 'Pending'];

        $boostCompletedRows = $applyRange(
            BoostOrder::with('service:id,jap_service_id,name,category,rate,price_override,is_active,fail_count')
                ->whereNotIn('status', $boostExcludedStatuses)
        )->get();

        $boostSalesNgn = 0.0;
        $boostApiCostNgn = 0.0;
        $boostByService = [];

        foreach ($boostCompletedRows as $bRow) {
            $saleNgn = $this->money(((float) $bRow->charge) * $ngnPerUsd);
            $svc = $bRow->service;
            if ($svc && (float) $svc->rate > 0 && (int) $bRow->quantity > 0) {
                // Exact wholesale cost from JAP service rate per 1,000
                $wholesaleUsd = ((int) $bRow->quantity / 1000.0) * (float) $svc->rate;
                $costNgn = $this->money($wholesaleUsd * $ngnPerUsd);
            } else {
                $costNgn = $this->money($saleNgn / (1.0 + ($boostGlobalMarkup / 100.0)));
            }

            $boostSalesNgn = $this->money($boostSalesNgn + $saleNgn);
            $boostApiCostNgn = $this->money($boostApiCostNgn + $costNgn);

            $sId = $svc ? (int) $svc->id : 0;
            if (! isset($boostByService[$sId])) {
                $boostByService[$sId] = [
                    'service_id' => $sId,
                    'jap_service_id' => $svc->jap_service_id ?? 0,
                    'name' => $svc ? $svc->name : 'SMM Boost Service',
                    'category' => $svc ? $svc->category : 'Social Boosting',
                    'orders' => 0,
                    'sales_ngn' => 0.0,
                    'cost_ngn' => 0.0,
                    'rate_usd' => $svc ? (float) $svc->rate : 0.0,
                    'price_override_usd' => $svc && $svc->price_override !== null ? (float) $svc->price_override : null,
                    'is_active' => $svc ? (bool) $svc->is_active : true,
                    'fail_count' => $svc ? (int) $svc->fail_count : 0,
                ];
            }
            $boostByService[$sId]['orders']++;
            $boostByService[$sId]['sales_ngn'] = $this->money($boostByService[$sId]['sales_ngn'] + $saleNgn);
            $boostByService[$sId]['cost_ngn'] = $this->money($boostByService[$sId]['cost_ngn'] + $costNgn);
        }

        $boostRefundQuery = $applyRange(BoostOrder::query()->whereIn('status', $boostRefundStatuses));
        $boostRefundedCount = (int) (clone $boostRefundQuery)->count();
        $boostRefundedNgn = $this->money(((float) (clone $boostRefundQuery)->sum('charge')) * $ngnPerUsd);

        $boostFailedQuery = $applyRange(BoostOrder::query()->whereIn('status', $boostFailedStatuses));
        $boostFailedCount = (int) (clone $boostFailedQuery)->count();
        $boostFailedNgn = $this->money(((float) (clone $boostFailedQuery)->sum('charge')) * $ngnPerUsd);

        $boostPendingQuery = $applyRange(BoostOrder::query()->whereIn('status', $boostPendingStatuses));
        $boostPendingCount = (int) (clone $boostPendingQuery)->count();
        $boostPendingNgn = $this->money(((float) (clone $boostPendingQuery)->sum('charge')) * $ngnPerUsd);

        // =====================================================================
        // 3. DIGITAL ACCOUNT LOGS STORE (LogOrder + LogItem)
        // =====================================================================
        $logsCompletedRows = $applyRange(LogOrder::query()->where('status', 'completed'))->get();
        $logsSalesNgn = 0.0;
        $logsApiCostNgn = 0.0;
        foreach ($logsCompletedRows as $lRow) {
            $saleNgn = $this->money(((float) $lRow->total_amount) * $ngnPerUsd);
            $costNgn = $this->money($saleNgn * ($logsWholesaleCostPercent / 100.0));
            $logsSalesNgn = $this->money($logsSalesNgn + $saleNgn);
            $logsApiCostNgn = $this->money($logsApiCostNgn + $costNgn);
        }

        $logsPendingQuery = $applyRange(LogOrder::query()->where('status', 'pending'));
        $logsPendingCount = (int) (clone $logsPendingQuery)->count();
        $logsPendingNgn = $this->money(((float) (clone $logsPendingQuery)->sum('total_amount')) * $ngnPerUsd);

        $logsRefundQuery = $applyRange(LogOrder::query()->whereIn('status', ['canceled', 'cancelled', 'refunded', 'failed']));
        $logsRefundedCount = (int) (clone $logsRefundQuery)->count();
        $logsRefundedNgn = $this->money(((float) (clone $logsRefundQuery)->sum('total_amount')) * $ngnPerUsd);

        // =====================================================================
        // 4. DIGITAL UTILITIES & VTU BILLS (BigiSub: Data, Airtime, Electricity, Betting)
        // =====================================================================
        $utilTypes = [
            'data' => ['label' => 'Data Bundles (BigiSub)', 'orders' => 0, 'sales_ngn' => 0.0, 'cost_ngn' => 0.0, 'profit_ngn' => 0.0, 'refund_count' => 0, 'refund_ngn' => 0.0, 'failed_count' => 0, 'failed_ngn' => 0.0, 'pending_count' => 0, 'pending_ngn' => 0.0],
            'airtime' => ['label' => 'Airtime VTU (BigiSub)', 'orders' => 0, 'sales_ngn' => 0.0, 'cost_ngn' => 0.0, 'profit_ngn' => 0.0, 'refund_count' => 0, 'refund_ngn' => 0.0, 'failed_count' => 0, 'failed_ngn' => 0.0, 'pending_count' => 0, 'pending_ngn' => 0.0],
            'electricity' => ['label' => 'Electricity Bills (BigiSub)', 'orders' => 0, 'sales_ngn' => 0.0, 'cost_ngn' => 0.0, 'profit_ngn' => 0.0, 'refund_count' => 0, 'refund_ngn' => 0.0, 'failed_count' => 0, 'failed_ngn' => 0.0, 'pending_count' => 0, 'pending_ngn' => 0.0],
            'betting' => ['label' => 'Betting Wallet Funding (BigiSub)', 'orders' => 0, 'sales_ngn' => 0.0, 'cost_ngn' => 0.0, 'profit_ngn' => 0.0, 'refund_count' => 0, 'refund_ngn' => 0.0, 'failed_count' => 0, 'failed_ngn' => 0.0, 'pending_count' => 0, 'pending_ngn' => 0.0],
        ];

        $utilityCompletedRows = collect();
        if ($hasUtilityTable) {
            $utilityAllRows = $applyRange(UtilityTransaction::query())->get([
                'id', 'service_type', 'network_or_disco', 'product_name', 'amount_ngn', 'selling_price_ngn', 'fee_ngn', 'discount_ngn',
                'provider_cost_ngn', 'profit_ngn', 'total_charged_usd', 'status', 'refunded_at', 'created_at',
            ]);

            foreach ($utilityAllRows as $uRow) {
                $st = strtolower((string) $uRow->service_type);
                if (! isset($utilTypes[$st])) {
                    $st = 'data';
                }
                $chargedNgn = (float) $uRow->selling_price_ngn > 0
                    ? (float) $uRow->selling_price_ngn
                    : ((float) $uRow->amount_ngn + (float) $uRow->fee_ngn - (float) $uRow->discount_ngn);
                if ($chargedNgn <= 0 && (float) $uRow->total_charged_usd > 0) {
                    $chargedNgn = ((float) $uRow->total_charged_usd) * $ngnPerUsd;
                }
                $chargedNgn = $this->money($chargedNgn);

                $costNgn = (float) $uRow->provider_cost_ngn > 0
                    ? $this->money((float) $uRow->provider_cost_ngn)
                    : $this->money(max(0.0, $chargedNgn - (float) $uRow->profit_ngn));

                if ($uRow->status === 'completed') {
                    $utilTypes[$st]['orders']++;
                    $utilTypes[$st]['sales_ngn'] = $this->money($utilTypes[$st]['sales_ngn'] + $chargedNgn);
                    $utilTypes[$st]['cost_ngn'] = $this->money($utilTypes[$st]['cost_ngn'] + $costNgn);
                    $utilTypes[$st]['profit_ngn'] = $this->money($utilTypes[$st]['profit_ngn'] + ($chargedNgn - $costNgn));
                    $utilityCompletedRows->push($uRow);
                } elseif ($uRow->status === 'refunded' || $uRow->refunded_at !== null) {
                    $utilTypes[$st]['refund_count']++;
                    $utilTypes[$st]['refund_ngn'] = $this->money($utilTypes[$st]['refund_ngn'] + $chargedNgn);
                } elseif ($uRow->status === 'failed') {
                    $utilTypes[$st]['failed_count']++;
                    $utilTypes[$st]['failed_ngn'] = $this->money($utilTypes[$st]['failed_ngn'] + $chargedNgn);
                } else {
                    $utilTypes[$st]['pending_count']++;
                    $utilTypes[$st]['pending_ngn'] = $this->money($utilTypes[$st]['pending_ngn'] + $chargedNgn);
                }
            }
        }

        // =====================================================================
        // 5. CRYPTO OFF-RAMP (Quidax) & SPORTYBET CODES
        // =====================================================================
        $cryptoOrders = 0;
        $cryptoSalesNgn = 0.0;
        $cryptoCostNgn = 0.0;
        $cryptoFailedCount = 0;
        $cryptoPendingCount = 0;
        if ($hasCryptoTable) {
            $cryptoRows = $applyRange(CryptoTransaction::query())->get([
                'id', 'to_amount', 'platform_fee', 'processor_fee', 'stamp_charge', 'status', 'created_at',
            ]);
            foreach ($cryptoRows as $cRow) {
                $volNgn = $this->money((float) $cRow->to_amount + (float) $cRow->platform_fee);
                $feeProfitNgn = $this->money((float) $cRow->platform_fee);
                $costNgn = $this->money(max(0.0, $volNgn - $feeProfitNgn));
                if ($cRow->status === 'completed') {
                    $cryptoOrders++;
                    $cryptoSalesNgn = $this->money($cryptoSalesNgn + $volNgn);
                    $cryptoCostNgn = $this->money($cryptoCostNgn + $costNgn);
                } elseif (in_array($cRow->status, ['failed', 'needs_attention'], true)) {
                    $cryptoFailedCount++;
                } else {
                    $cryptoPendingCount++;
                }
            }
        }

        $sportyOrders = 0;
        $sportySalesNgn = 0.0;
        if ($hasSportyTable) {
            $sportyQuery = $applyRange(DB::table('sporty_bet_code_user'));
            $sportyOrders = (int) (clone $sportyQuery)->count();
            $sportySalesNgn = $this->money(((float) (clone $sportyQuery)->sum('amount_paid')) * $ngnPerUsd);
        }

        // =====================================================================
        // 6. AGGREGATE TOP 5 KPI SUMMARY CARDS (Decimal-Safe)
        // =====================================================================
        $utilitySalesNgn = $this->money(
            $utilTypes['data']['sales_ngn'] +
            $utilTypes['airtime']['sales_ngn'] +
            $utilTypes['electricity']['sales_ngn'] +
            $utilTypes['betting']['sales_ngn']
        );
        $utilityCostNgn = $this->money(
            $utilTypes['data']['cost_ngn'] +
            $utilTypes['airtime']['cost_ngn'] +
            $utilTypes['electricity']['cost_ngn'] +
            $utilTypes['betting']['cost_ngn']
        );
        $utilityOrdersCount = $utilTypes['data']['orders'] + $utilTypes['airtime']['orders'] + $utilTypes['electricity']['orders'] + $utilTypes['betting']['orders'];

        $totalSalesNgn = $this->money($smsSalesNgn + $boostSalesNgn + $logsSalesNgn + $utilitySalesNgn + $cryptoSalesNgn + $sportySalesNgn);
        $totalSalesUsd = $this->money($totalSalesNgn / $ngnPerUsd);

        $totalApiSpendNgn = $this->money($smsApiCostNgn + $boostApiCostNgn + $logsApiCostNgn + $utilityCostNgn + $cryptoCostNgn);
        $totalApiSpendUsd = $this->money($totalApiSpendNgn / $ngnPerUsd);

        $grossProfitNgn = $this->money($totalSalesNgn - $totalApiSpendNgn);
        $applicableExpensesNgn = 0.0; // Direct operational deductions if configured
        $netProfitNgn = $this->money($grossProfitNgn - $applicableExpensesNgn);
        $netProfitUsd = $this->money($netProfitNgn / $ngnPerUsd);

        $profitMarginPercent = $totalSalesNgn > 0
            ? round(($netProfitNgn / $totalSalesNgn) * 100.0, 2)
            : 0.0;
        $apiSpendRatioPercent = $totalSalesNgn > 0
            ? round(($totalApiSpendNgn / $totalSalesNgn) * 100.0, 2)
            : 0.0;

        $totalCompletedOrders = $smsCompletedRows->count()
            + $boostCompletedRows->count()
            + $logsCompletedRows->count()
            + $utilityOrdersCount
            + $cryptoOrders
            + $sportyOrders;

        // Refunds, Failed & Pending (Excluded from Completed Revenue)
        $utilityRefundCount = $utilTypes['data']['refund_count'] + $utilTypes['airtime']['refund_count'] + $utilTypes['electricity']['refund_count'] + $utilTypes['betting']['refund_count'];
        $utilityRefundNgn = $this->money($utilTypes['data']['refund_ngn'] + $utilTypes['airtime']['refund_ngn'] + $utilTypes['electricity']['refund_ngn'] + $utilTypes['betting']['refund_ngn']);

        $utilityFailedCount = $utilTypes['data']['failed_count'] + $utilTypes['airtime']['failed_count'] + $utilTypes['electricity']['failed_count'] + $utilTypes['betting']['failed_count'];
        $utilityFailedNgn = $this->money($utilTypes['data']['failed_ngn'] + $utilTypes['airtime']['failed_ngn'] + $utilTypes['electricity']['failed_ngn'] + $utilTypes['betting']['failed_ngn']);

        $utilityPendingCount = $utilTypes['data']['pending_count'] + $utilTypes['airtime']['pending_count'] + $utilTypes['electricity']['pending_count'] + $utilTypes['betting']['pending_count'];
        $utilityPendingNgn = $this->money($utilTypes['data']['pending_ngn'] + $utilTypes['airtime']['pending_ngn'] + $utilTypes['electricity']['pending_ngn'] + $utilTypes['betting']['pending_ngn']);

        $totalRefundedCount = $smsRefundedCount + $boostRefundedCount + $logsRefundedCount + $utilityRefundCount;
        $totalRefundedNgn = $this->money($smsRefundedNgn + $boostRefundedNgn + $logsRefundedNgn + $utilityRefundNgn);

        $totalFailedCount = $boostFailedCount + $utilityFailedCount + $cryptoFailedCount;
        $totalFailedNgn = $this->money($boostFailedNgn + $utilityFailedNgn);

        $totalPendingCount = $smsPendingCount + $boostPendingCount + $logsPendingCount + $utilityPendingCount + $cryptoPendingCount;
        $totalPendingNgn = $this->money($smsPendingNgn + $boostPendingNgn + $logsPendingNgn + $utilityPendingNgn);

        // Separate Wallet Deposits Reference (Never counted as service revenue)
        $depositsQuery = $applyRange(FundingTransaction::query()->where('status', 'approved'));
        $walletDepositsCount = (int) (clone $depositsQuery)->count();
        $walletDepositsNgn = $this->money(((float) (clone $depositsQuery)->sum('amount_usd')) * $ngnPerUsd);

        // =====================================================================
        // 7. PREDICTED PROFIT (30-DAY PROJECTION ESTIMATE)
        // =====================================================================
        $effectiveDays = max(1, $daysInPeriod);
        $dailySalesRateNgn = $totalSalesNgn / $effectiveDays;
        $dailyCostRateNgn = $totalApiSpendNgn / $effectiveDays;
        $dailyProfitRateNgn = $netProfitNgn / $effectiveDays;

        $projected30dSalesNgn = $this->money($dailySalesRateNgn * 30.0);
        $projected30dApiSpendNgn = $this->money($dailyCostRateNgn * 30.0);
        $projected30dProfitNgn = $this->money($dailyProfitRateNgn * 30.0);

        // Calculate potential profit improvement if any service below 18% margin is optimized to 18%
        $targetOptimalMargin = 0.18;
        $optimized30dProfitNgn = max($projected30dProfitNgn, $this->money($projected30dSalesNgn * $targetOptimalMargin));
        $potentialProfitImprovementNgn = $this->money(max(0.0, $optimized30dProfitNgn - $projected30dProfitNgn));

        // =====================================================================
        // 8. REVENUE SHARE BY SERVICE & SERVICE PROFITABILITY REPORTS
        // =====================================================================
        $rawServices = [
            [
                'key' => 'sms_verification',
                'name' => 'SMS Verification / Numbers',
                'provider' => 'HeroSMS / DaisySMS / 5SIM',
                'color' => '#2563eb',
                'badge_bg' => 'bg-blue-50 text-blue-700 border-blue-200',
                'orders' => $smsCompletedRows->count(),
                'sales_ngn' => $smsSalesNgn,
                'api_cost_ngn' => $smsApiCostNgn,
                'expenses_ngn' => 0.0,
                'refund_count' => $smsRefundedCount,
                'refund_ngn' => $smsRefundedNgn,
                'failed_count' => 0,
                'failed_ngn' => 0.0,
                'pending_count' => $smsPendingCount,
                'pending_ngn' => $smsPendingNgn,
            ],
            [
                'key' => 'social_boosting',
                'name' => 'Social Media Boosting',
                'provider' => 'JustAnotherPanel (JAP)',
                'color' => '#7c3aed',
                'badge_bg' => 'bg-purple-50 text-purple-700 border-purple-200',
                'orders' => $boostCompletedRows->count(),
                'sales_ngn' => $boostSalesNgn,
                'api_cost_ngn' => $boostApiCostNgn,
                'expenses_ngn' => 0.0,
                'refund_count' => $boostRefundedCount,
                'refund_ngn' => $boostRefundedNgn,
                'failed_count' => $boostFailedCount,
                'failed_ngn' => $boostFailedNgn,
                'pending_count' => $boostPendingCount,
                'pending_ngn' => $boostPendingNgn,
            ],
            [
                'key' => 'account_logs',
                'name' => 'Digital Account Logs',
                'provider' => 'MAY22SMS Logs Store',
                'color' => '#0d9488',
                'badge_bg' => 'bg-teal-50 text-teal-700 border-teal-200',
                'orders' => $logsCompletedRows->count(),
                'sales_ngn' => $logsSalesNgn,
                'api_cost_ngn' => $logsApiCostNgn,
                'expenses_ngn' => 0.0,
                'refund_count' => $logsRefundedCount,
                'refund_ngn' => $logsRefundedNgn,
                'failed_count' => 0,
                'failed_ngn' => 0.0,
                'pending_count' => $logsPendingCount,
                'pending_ngn' => $logsPendingNgn,
            ],
            [
                'key' => 'data_bundles',
                'name' => 'Mobile Data & Bundles',
                'provider' => 'BigiSub VTU API',
                'color' => '#10b981',
                'badge_bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'orders' => $utilTypes['data']['orders'],
                'sales_ngn' => $utilTypes['data']['sales_ngn'],
                'api_cost_ngn' => $utilTypes['data']['cost_ngn'],
                'expenses_ngn' => 0.0,
                'refund_count' => $utilTypes['data']['refund_count'],
                'refund_ngn' => $utilTypes['data']['refund_ngn'],
                'failed_count' => $utilTypes['data']['failed_count'],
                'failed_ngn' => $utilTypes['data']['failed_ngn'],
                'pending_count' => $utilTypes['data']['pending_count'],
                'pending_ngn' => $utilTypes['data']['pending_ngn'],
            ],
            [
                'key' => 'airtime_vtu',
                'name' => 'Airtime & Utilities',
                'provider' => 'BigiSub VTU API',
                'color' => '#f59e0b',
                'badge_bg' => 'bg-amber-50 text-amber-700 border-amber-200',
                'orders' => $utilTypes['airtime']['orders'] + $utilTypes['electricity']['orders'],
                'sales_ngn' => $this->money($utilTypes['airtime']['sales_ngn'] + $utilTypes['electricity']['sales_ngn']),
                'api_cost_ngn' => $this->money($utilTypes['airtime']['cost_ngn'] + $utilTypes['electricity']['cost_ngn']),
                'expenses_ngn' => 0.0,
                'refund_count' => $utilTypes['airtime']['refund_count'] + $utilTypes['electricity']['refund_count'],
                'refund_ngn' => $this->money($utilTypes['airtime']['refund_ngn'] + $utilTypes['electricity']['refund_ngn']),
                'failed_count' => $utilTypes['airtime']['failed_count'] + $utilTypes['electricity']['failed_count'],
                'failed_ngn' => $this->money($utilTypes['airtime']['failed_ngn'] + $utilTypes['electricity']['failed_ngn']),
                'pending_count' => $utilTypes['airtime']['pending_count'] + $utilTypes['electricity']['pending_count'],
                'pending_ngn' => $this->money($utilTypes['airtime']['pending_ngn'] + $utilTypes['electricity']['pending_ngn']),
            ],
            [
                'key' => 'other_services',
                'name' => 'Betting, SportyBet & Crypto',
                'provider' => 'BigiSub / Quidax / Internal',
                'color' => '#ec4899',
                'badge_bg' => 'bg-pink-50 text-pink-700 border-pink-200',
                'orders' => $utilTypes['betting']['orders'] + $sportyOrders + $cryptoOrders,
                'sales_ngn' => $this->money($utilTypes['betting']['sales_ngn'] + $sportySalesNgn + $cryptoSalesNgn),
                'api_cost_ngn' => $this->money($utilTypes['betting']['cost_ngn'] + $cryptoCostNgn),
                'expenses_ngn' => 0.0,
                'refund_count' => $utilTypes['betting']['refund_count'],
                'refund_ngn' => $utilTypes['betting']['refund_ngn'],
                'failed_count' => $utilTypes['betting']['failed_count'] + $cryptoFailedCount,
                'failed_ngn' => $utilTypes['betting']['failed_ngn'],
                'pending_count' => $utilTypes['betting']['pending_count'] + $cryptoPendingCount,
                'pending_ngn' => $utilTypes['betting']['pending_ngn'],
            ],
        ];

        $serviceBreakdown = [];
        foreach ($rawServices as $svc) {
            $gross = $this->money($svc['sales_ngn'] - $svc['api_cost_ngn']);
            $net = $this->money($gross - $svc['expenses_ngn']);
            $margin = $svc['sales_ngn'] > 0 ? round(($net / $svc['sales_ngn']) * 100.0, 2) : 0.0;
            $share = $totalSalesNgn > 0 ? round(($svc['sales_ngn'] / $totalSalesNgn) * 100.0, 2) : 0.0;
            $avgOrder = $svc['orders'] > 0 ? $this->money($svc['sales_ngn'] / $svc['orders']) : 0.0;

            $svc['gross_profit_ngn'] = $gross;
            $svc['net_profit_ngn'] = $net;
            $svc['margin_percent'] = $margin;
            $svc['share_percent'] = $share;
            $svc['avg_order_ngn'] = $avgOrder;
            $serviceBreakdown[] = $svc;
        }

        // =====================================================================
        // 9. SALES VS API SPEND & PROFIT TIME-SERIES CHART (Daily/Weekly/Monthly)
        // =====================================================================
        $chartSeries = $this->buildTimeSeries(
            $smsCompletedRows,
            $boostCompletedRows,
            $logsCompletedRows,
            $utilityCompletedRows,
            $from,
            $to,
            $granularity,
            $ngnPerUsd,
            $boostGlobalMarkup,
            $logsWholesaleCostPercent
        );

        // =====================================================================
        // 10. INDIVIDUAL API PROFIT & LOSS CONTROL MATRIX + LOW-MARGIN ALERTS
        // =====================================================================
        [$apiMatrix, $lowMarginAlerts] = $this->buildApiProfitMatrix(
            $smsByProvider,
            $smsByProduct,
            $boostByService,
            $utilTypes,
            $logsCompletedRows->count(),
            $logsSalesNgn,
            $logsApiCostNgn,
            $cryptoOrders,
            $cryptoSalesNgn,
            $cryptoCostNgn,
            $sportyOrders,
            $sportySalesNgn,
            $ngnPerUsd,
            $smsGlobalMarkup,
            $boostGlobalMarkup,
            $logsWholesaleCostPercent,
            $effectiveDays
        );

        return [
            'ngnPerUsd' => $ngnPerUsd,
            'period' => $period,
            'periodLabel' => $periodLabel,
            'daysInPeriod' => $effectiveDays,
            'dateFrom' => $from ? $from->toDateString() : '',
            'dateTo' => $to ? $to->toDateString() : '',
            'granularity' => $granularity,
            'kpis' => [
                'total_sales_ngn' => $totalSalesNgn,
                'total_sales_usd' => $totalSalesUsd,
                'total_completed_orders' => $totalCompletedOrders,
                'api_spend_ngn' => $totalApiSpendNgn,
                'api_spend_usd' => $totalApiSpendUsd,
                'api_spend_ratio_percent' => $apiSpendRatioPercent,
                'gross_profit_ngn' => $grossProfitNgn,
                'net_profit_ngn' => $netProfitNgn,
                'net_profit_usd' => $netProfitUsd,
                'profit_margin_percent' => $profitMarginPercent,
                'projected_30d_profit_ngn' => $projected30dProfitNgn,
                'projected_30d_sales_ngn' => $projected30dSalesNgn,
                'projected_30d_api_spend_ngn' => $projected30dApiSpendNgn,
                'potential_profit_improvement_ngn' => $potentialProfitImprovementNgn,
                'refunded_ngn' => $totalRefundedNgn,
                'refunded_count' => $totalRefundedCount,
                'failed_ngn' => $totalFailedNgn,
                'failed_count' => $totalFailedCount,
                'pending_ngn' => $totalPendingNgn,
                'pending_count' => $totalPendingCount,
                'wallet_deposits_ngn' => $walletDepositsNgn,
                'wallet_deposits_count' => $walletDepositsCount,
            ],
            'chartSeries' => $chartSeries,
            'serviceBreakdown' => $serviceBreakdown,
            'apiMatrix' => $apiMatrix,
            'lowMarginAlerts' => $lowMarginAlerts,
            'pricingHistory' => $this->getPricingAuditHistory(),
        ];
    }

    /**
     * Build time-series buckets (daily, weekly, monthly) for Sales, API Spend, and Net Profit.
     */
    protected function buildTimeSeries(
        $smsRows,
        $boostRows,
        $logsRows,
        $utilityRows,
        ?Carbon $from,
        ?Carbon $to,
        string $granularity,
        float $ngnPerUsd,
        float $boostGlobalMarkup,
        float $logsWholesaleCostPercent
    ): array {
        $start = $from ? $from->copy()->startOfDay() : Carbon::today()->subDays(29)->startOfDay();
        $end = $to ? $to->copy()->endOfDay() : Carbon::now()->endOfDay();

        $buckets = [];
        $cursor = $start->copy();

        if ($granularity === 'monthly') {
            $cursor->startOfMonth();
            while ($cursor->lte($end)) {
                $k = $cursor->format('Y-m');
                $buckets[$k] = [
                    'label' => $cursor->format('M Y'),
                    'sales_ngn' => 0.0,
                    'api_spend_ngn' => 0.0,
                    'net_profit_ngn' => 0.0,
                    'orders' => 0,
                ];
                $cursor->addMonthNoOverflow();
            }
        } elseif ($granularity === 'weekly') {
            $cursor->startOfWeek();
            while ($cursor->lte($end)) {
                $k = $cursor->format('o-\WW');
                $buckets[$k] = [
                    'label' => 'Wk ' . $cursor->format('M j'),
                    'sales_ngn' => 0.0,
                    'api_spend_ngn' => 0.0,
                    'net_profit_ngn' => 0.0,
                    'orders' => 0,
                ];
                $cursor->addWeek();
            }
        } else {
            // Daily buckets (cap at 60 days so chart remains crisp)
            if ($start->diffInDays($end) > 60) {
                $start = $end->copy()->subDays(59)->startOfDay();
                $cursor = $start->copy();
            }
            while ($cursor->lte($end)) {
                $k = $cursor->format('Y-m-d');
                $buckets[$k] = [
                    'label' => $cursor->format('M j'),
                    'sales_ngn' => 0.0,
                    'api_spend_ngn' => 0.0,
                    'net_profit_ngn' => 0.0,
                    'orders' => 0,
                ];
                $cursor->addDay();
            }
        }

        $bucketKeyFor = function ($dt) use ($granularity): string {
            $c = $dt instanceof Carbon ? $dt : Carbon::parse($dt);
            if ($granularity === 'monthly') {
                return $c->format('Y-m');
            }
            if ($granularity === 'weekly') {
                return $c->copy()->startOfWeek()->format('o-\WW');
            }

            return $c->format('Y-m-d');
        };

        $addPoint = function ($dt, float $saleNgn, float $costNgn) use (&$buckets, $bucketKeyFor) {
            if (! $dt) {
                return;
            }
            $k = $bucketKeyFor($dt);
            if (! isset($buckets[$k])) {
                return;
            }
            $buckets[$k]['sales_ngn'] = $this->money($buckets[$k]['sales_ngn'] + $saleNgn);
            $buckets[$k]['api_spend_ngn'] = $this->money($buckets[$k]['api_spend_ngn'] + $costNgn);
            $buckets[$k]['net_profit_ngn'] = $this->money($buckets[$k]['sales_ngn'] - $buckets[$k]['api_spend_ngn']);
            $buckets[$k]['orders']++;
        };

        foreach ($smsRows as $r) {
            $sale = $this->money(((float) $r->price) * $ngnPerUsd);
            $effMarkup = $this->resolveSmsMarkupPercent((string) $r->country, (string) $r->product);
            $cost = $this->money($sale / (1.0 + ($effMarkup / 100.0)));
            $addPoint($r->created_at, $sale, $cost);
        }

        foreach ($boostRows as $r) {
            $sale = $this->money(((float) $r->charge) * $ngnPerUsd);
            $svc = $r->service;
            if ($svc && (float) $svc->rate > 0 && (int) $r->quantity > 0) {
                $cost = $this->money((((int) $r->quantity / 1000.0) * (float) $svc->rate) * $ngnPerUsd);
            } else {
                $cost = $this->money($sale / (1.0 + ($boostGlobalMarkup / 100.0)));
            }
            $addPoint($r->created_at, $sale, $cost);
        }

        foreach ($logsRows as $r) {
            $sale = $this->money(((float) $r->total_amount) * $ngnPerUsd);
            $cost = $this->money($sale * ($logsWholesaleCostPercent / 100.0));
            $addPoint($r->created_at, $sale, $cost);
        }

        foreach ($utilityRows as $r) {
            $sale = (float) $r->selling_price_ngn > 0
                ? (float) $r->selling_price_ngn
                : ((float) $r->amount_ngn + (float) $r->fee_ngn - (float) $r->discount_ngn);
            if ($sale <= 0 && (float) $r->total_charged_usd > 0) {
                $sale = ((float) $r->total_charged_usd) * $ngnPerUsd;
            }
            $sale = $this->money($sale);
            $cost = (float) $r->provider_cost_ngn > 0
                ? $this->money((float) $r->provider_cost_ngn)
                : $this->money(max(0.0, $sale - (float) $r->profit_ngn));
            $addPoint($r->created_at, $sale, $cost);
        }

        return [
            'labels' => array_values(array_map(fn ($b) => $b['label'], $buckets)),
            'sales_ngn' => array_values(array_map(fn ($b) => $b['sales_ngn'], $buckets)),
            'api_spend_ngn' => array_values(array_map(fn ($b) => $b['api_spend_ngn'], $buckets)),
            'net_profit_ngn' => array_values(array_map(fn ($b) => $b['net_profit_ngn'], $buckets)),
            'orders' => array_values(array_map(fn ($b) => $b['orders'], $buckets)),
        ];
    }

    /**
     * Build the Individual API Profit & Loss Control Matrix and detect Low-Margin / Loss-Making APIs.
     */
    protected function buildApiProfitMatrix(
        array $smsByProvider,
        array $smsByProduct,
        array $boostByService,
        array $utilTypes,
        int $logsOrdersCount,
        float $logsSalesNgn,
        float $logsCostNgn,
        int $cryptoOrders,
        float $cryptoSalesNgn,
        float $cryptoCostNgn,
        int $sportyOrders,
        float $sportySalesNgn,
        float $ngnPerUsd,
        float $smsGlobalMarkup,
        float $boostGlobalMarkup,
        float $logsWholesaleCostPercent,
        int $effectiveDays
    ): array {
        $pricingService = app(UtilityPricingService::class);
        $utilSettings = $pricingService->getAllSettings();
        $serviceStatuses = [];
        try {
            $serviceStatuses = app(\App\Services\ServiceManager::class)->getAllStatuses();
            foreach ($serviceStatuses as $k => $v) {
                $serviceStatuses[$k] = is_array($v) ? (bool) ($v['is_enabled'] ?? true) : (bool) $v;
            }
        } catch (\Throwable $e) {
            $serviceStatuses = [];
        }

        $herosmsEnabled = (int) (Setting::where('key', 'sms_provider_herosms_enabled')->value('value') ?? 1) === 1;
        $daisysmsEnabled = (int) (Setting::where('key', 'sms_provider_daisysms_enabled')->value('value') ?? 1) === 1;
        $fivesimEnabled = (int) (Setting::where('key', 'sms_provider_5sim_enabled')->value('value') ?? 1) === 1;

        $dataMode = (string) ($utilSettings['utility_data_pricing_mode'] ?? 'fixed');
        $dataMarkupVal = (float) ($utilSettings['utility_data_markup_value'] ?? 40.0);
        $airtimeDisc = (float) ($utilSettings['utility_airtime_discount_percent'] ?? 0.0);
        $airtimeFeeMode = (string) ($utilSettings['utility_airtime_fee_mode'] ?? 'none');
        $airtimeFeeVal = (float) ($utilSettings['utility_airtime_fee_value'] ?? 0.0);
        $airtimeProvDisc = (float) ($utilSettings['utility_airtime_provider_discount_percent'] ?? 2.0);
        $elecFeeMode = (string) ($utilSettings['utility_electricity_fee_mode'] ?? 'fixed');
        $elecFeeVal = (float) ($utilSettings['utility_electricity_fee_value'] ?? 100.0);
        $betFeeMode = (string) ($utilSettings['utility_betting_fee_mode'] ?? 'percent');
        $betFeeVal = (float) ($utilSettings['utility_betting_fee_value'] ?? 1.5);

        $rows = [];

        // Helper to classify health status and colors
        $classifyHealth = function (bool $available, float $marginPercent, float $netProfitNgn, int $orders, float $configuredMarkupPercent): array {
            if (! $available) {
                return ['status' => 'API Unavailable', 'key' => 'unavailable', 'badge' => 'bg-slate-100 text-slate-700 border-slate-300'];
            }
            $effectiveMetric = $orders > 0 ? $marginPercent : $configuredMarkupPercent;
            if (($orders > 0 && $netProfitNgn < 0) || $effectiveMetric < 0) {
                return ['status' => 'Loss Making', 'key' => 'loss', 'badge' => 'bg-rose-100 text-rose-800 border-rose-300'];
            }
            if (abs($effectiveMetric) < 0.05) {
                return ['status' => 'Zero Margin', 'key' => 'zero', 'badge' => 'bg-amber-100 text-amber-900 border-amber-300'];
            }
            if ($effectiveMetric < 10.0) {
                return ['status' => 'Low Margin', 'key' => 'low', 'badge' => 'bg-orange-100 text-orange-800 border-orange-300'];
            }

            return ['status' => 'Profitable', 'key' => 'profitable', 'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-300'];
        };

        // 1. HeroSMS Global Numbers API
        $heroSales = $smsByProvider['herosms']['sales_ngn'];
        $heroCost = $smsByProvider['herosms']['cost_ngn'];
        $heroProfit = $this->money($heroSales - $heroCost);
        $heroOrders = $smsByProvider['herosms']['orders'];
        $heroMargin = $heroSales > 0 ? round(($heroProfit / $heroSales) * 100.0, 2) : round(($smsGlobalMarkup / (100.0 + $smsGlobalMarkup)) * 100.0, 2);
        $heroUnitCost = $heroOrders > 0 ? $this->money($heroCost / $heroOrders) : 1250.0;
        $heroUnitSell = $heroOrders > 0 ? $this->money($heroSales / $heroOrders) : $this->money($heroUnitCost * (1.0 + $smsGlobalMarkup / 100.0));
        $rows[] = array_merge([
            'id' => 'api_herosms_global',
            'name' => 'HeroSMS Global Verification API (195+ Countries)',
            'provider' => 'HeroSMS',
            'category' => 'numbers',
            'category_label' => 'Numbers',
            'orders' => $heroOrders,
            'monthly_orders_est' => max(10, (int) round(($heroOrders / $effectiveDays) * 30)),
            'sold_ngn' => $heroSales,
            'cost_ngn' => $heroCost,
            'profit_ngn' => $heroProfit,
            'margin_percent' => $heroMargin,
            'current_markup_display' => '+' . number_format($smsGlobalMarkup, 1) . '% Markup (Avg ₦' . number_format($heroUnitSell, 2) . ')',
            'unit_cost_ngn' => $heroUnitCost,
            'unit_sell_ngn' => $heroUnitSell,
            'target_type' => 'setting_percent',
            'target_key' => 'sms_markup_percent',
            'current_config_value' => $smsGlobalMarkup,
            'admin_url' => '/admin/settings',
        ], $classifyHealth($herosmsEnabled && ($serviceStatuses['sms_verify'] ?? true), $heroMargin, $heroProfit, $heroOrders, $smsGlobalMarkup));

        // 2. DaisySMS USA Numbers API
        $daisySales = $smsByProvider['daisysms']['sales_ngn'];
        $daisyCost = $smsByProvider['daisysms']['cost_ngn'];
        $daisyProfit = $this->money($daisySales - $daisyCost);
        $daisyOrders = $smsByProvider['daisysms']['orders'];
        $daisyMargin = $daisySales > 0 ? round(($daisyProfit / $daisySales) * 100.0, 2) : round(($smsGlobalMarkup / (100.0 + $smsGlobalMarkup)) * 100.0, 2);
        $daisyUnitCost = $daisyOrders > 0 ? $this->money($daisyCost / $daisyOrders) : 1350.0;
        $daisyUnitSell = $daisyOrders > 0 ? $this->money($daisySales / $daisyOrders) : $this->money($daisyUnitCost * (1.0 + $smsGlobalMarkup / 100.0));
        $rows[] = array_merge([
            'id' => 'api_daisysms_usa',
            'name' => 'DaisySMS Dedicated USA Non-VoIP Numbers API',
            'provider' => 'DaisySMS',
            'category' => 'numbers',
            'category_label' => 'Numbers',
            'orders' => $daisyOrders,
            'monthly_orders_est' => max(5, (int) round(($daisyOrders / $effectiveDays) * 30)),
            'sold_ngn' => $daisySales,
            'cost_ngn' => $daisyCost,
            'profit_ngn' => $daisyProfit,
            'margin_percent' => $daisyMargin,
            'current_markup_display' => '+' . number_format($smsGlobalMarkup, 1) . '% Markup (Avg ₦' . number_format($daisyUnitSell, 2) . ')',
            'unit_cost_ngn' => $daisyUnitCost,
            'unit_sell_ngn' => $daisyUnitSell,
            'target_type' => 'sms_country_percent',
            'target_key' => 'usa',
            'current_config_value' => $this->resolveSmsMarkupPercent('usa', ''),
            'admin_url' => '/admin/settings',
        ], $classifyHealth($daisysmsEnabled && ($serviceStatuses['sms_verify'] ?? true), $daisyMargin, $daisyProfit, $daisyOrders, $smsGlobalMarkup));

        // 3. 5SIM Global Multi-Operator API
        $fiveSales = $smsByProvider['5sim']['sales_ngn'];
        $fiveCost = $smsByProvider['5sim']['cost_ngn'];
        $fiveProfit = $this->money($fiveSales - $fiveCost);
        $fiveOrders = $smsByProvider['5sim']['orders'];
        $fiveMargin = $fiveSales > 0 ? round(($fiveProfit / $fiveSales) * 100.0, 2) : round(($smsGlobalMarkup / (100.0 + $smsGlobalMarkup)) * 100.0, 2);
        $fiveUnitCost = $fiveOrders > 0 ? $this->money($fiveCost / $fiveOrders) : 1200.0;
        $fiveUnitSell = $fiveOrders > 0 ? $this->money($fiveSales / $fiveOrders) : $this->money($fiveUnitCost * (1.0 + $smsGlobalMarkup / 100.0));
        $rows[] = array_merge([
            'id' => 'api_5sim_global',
            'name' => '5SIM Global Multi-Operator Numbers API',
            'provider' => '5SIM',
            'category' => 'numbers',
            'category_label' => 'Numbers',
            'orders' => $fiveOrders,
            'monthly_orders_est' => max(5, (int) round(($fiveOrders / $effectiveDays) * 30)),
            'sold_ngn' => $fiveSales,
            'cost_ngn' => $fiveCost,
            'profit_ngn' => $fiveProfit,
            'margin_percent' => $fiveMargin,
            'current_markup_display' => '+' . number_format($smsGlobalMarkup, 1) . '% Markup',
            'unit_cost_ngn' => $fiveUnitCost,
            'unit_sell_ngn' => $fiveUnitSell,
            'target_type' => 'setting_percent',
            'target_key' => 'sms_markup_percent',
            'current_config_value' => $smsGlobalMarkup,
            'admin_url' => '/admin/settings',
        ], $classifyHealth($fivesimEnabled && ($serviceStatuses['sms_verify'] ?? true), $fiveMargin, $fiveProfit, $fiveOrders, $smsGlobalMarkup));

        // 4. Individual SMS App Products from Actual Orders (WhatsApp, Telegram, Google, etc.)
        uasort($smsByProduct, fn ($a, $b) => $b['sales_ngn'] <=> $a['sales_ngn']);
        foreach (array_slice($smsByProduct, 0, 6, true) as $prodKey => $pStat) {
            $pSales = $pStat['sales_ngn'];
            $pCost = $pStat['cost_ngn'];
            $pProfit = $this->money($pSales - $pCost);
            $pOrders = $pStat['orders'];
            $pMargin = $pSales > 0 ? round(($pProfit / $pSales) * 100.0, 2) : 0.0;
            $uCost = $pOrders > 0 ? $this->money($pCost / $pOrders) : 1250.0;
            $uSell = $pOrders > 0 ? $this->money($pSales / $pOrders) : 1500.0;

            $rows[] = array_merge([
                'id' => 'sms_prod_' . $prodKey,
                'name' => 'SMS Verification • ' . ucfirst($prodKey) . ' OTP',
                'provider' => $pStat['provider'],
                'category' => 'numbers',
                'category_label' => 'Numbers',
                'orders' => $pOrders,
                'monthly_orders_est' => max(5, (int) round(($pOrders / $effectiveDays) * 30)),
                'sold_ngn' => $pSales,
                'cost_ngn' => $pCost,
                'profit_ngn' => $pProfit,
                'margin_percent' => $pMargin,
                'current_markup_display' => '+' . number_format($pStat['markup_percent'], 1) . '% (Avg ₦' . number_format($uSell, 2) . ')',
                'unit_cost_ngn' => $uCost,
                'unit_sell_ngn' => $uSell,
                'target_type' => 'sms_service_percent',
                'target_key' => $prodKey,
                'current_config_value' => $pStat['markup_percent'],
                'admin_url' => '/admin/settings',
            ], $classifyHealth((bool) ($serviceStatuses['sms_verify'] ?? true), $pMargin, $pProfit, $pOrders, $pStat['markup_percent']));
        }

        // 5. BigiSub Mobile Data Bundles API
        $dStat = $utilTypes['data'];
        $dProfit = $this->money($dStat['sales_ngn'] - $dStat['cost_ngn']);
        $dOrders = $dStat['orders'];
        $dUnitCost = $dOrders > 0 ? $this->money($dStat['cost_ngn'] / $dOrders) : 500.0;
        $dUnitSell = $dOrders > 0
            ? $this->money($dStat['sales_ngn'] / $dOrders)
            : ($dataMode === 'percent' ? $this->money($dUnitCost * (1.0 + $dataMarkupVal / 100.0)) : $this->money($dUnitCost + $dataMarkupVal));
        $dConfigMargin = $dUnitSell > 0 ? round((($dUnitSell - $dUnitCost) / $dUnitSell) * 100.0, 2) : 0.0;
        $dMargin = $dStat['sales_ngn'] > 0 ? round(($dProfit / $dStat['sales_ngn']) * 100.0, 2) : $dConfigMargin;

        $rows[] = array_merge([
            'id' => 'api_bigisub_data',
            'name' => 'BigiSub Mobile Data Bundles API (MTN, Airtel, Glo, 9mobile)',
            'provider' => 'BigiSub VTU',
            'category' => 'data_bills',
            'category_label' => 'Data & Bills',
            'orders' => $dOrders,
            'monthly_orders_est' => max(15, (int) round(($dOrders / $effectiveDays) * 30)),
            'sold_ngn' => $dStat['sales_ngn'],
            'cost_ngn' => $dStat['cost_ngn'],
            'profit_ngn' => $dProfit,
            'margin_percent' => $dMargin,
            'current_markup_display' => $dataMode === 'percent'
                ? ('+' . number_format($dataMarkupVal, 1) . '% per bundle')
                : ('+₦' . number_format($dataMarkupVal, 2) . ' fixed markup / plan'),
            'unit_cost_ngn' => $dUnitCost,
            'unit_sell_ngn' => $dUnitSell,
            'target_type' => 'utility_data_markup',
            'target_key' => 'utility_data_markup_value',
            'current_config_value' => $dataMarkupVal,
            'admin_url' => '/admin/utilities',
        ], $classifyHealth(((int) ($utilSettings['utility_data_enabled'] ?? 1) === 1) && ($serviceStatuses['data'] ?? true), $dMargin, $dProfit, $dOrders, $dConfigMargin));

        // 6. BigiSub Airtime VTU API
        $aStat = $utilTypes['airtime'];
        $aProfit = $this->money($aStat['sales_ngn'] - $aStat['cost_ngn']);
        $aOrders = $aStat['orders'];
        $aUnitFace = $aOrders > 0 ? $this->money($aStat['sales_ngn'] / $aOrders) : 1000.0;
        $aUnitCost = $aOrders > 0 ? $this->money($aStat['cost_ngn'] / $aOrders) : $this->money($aUnitFace * (1.0 - $airtimeProvDisc / 100.0));
        $aUnitFee = $airtimeFeeMode === 'percent' ? ($aUnitFace * ($airtimeFeeVal / 100.0)) : ($airtimeFeeMode === 'fixed' ? $airtimeFeeVal : 0.0);
        $aUnitDisc = $aUnitFace * ($airtimeDisc / 100.0);
        $aUnitSell = $aOrders > 0 ? $this->money($aStat['sales_ngn'] / $aOrders) : $this->money($aUnitFace + $aUnitFee - $aUnitDisc);
        $aConfigMargin = $aUnitSell > 0 ? round((($aUnitSell - $aUnitCost) / $aUnitSell) * 100.0, 2) : 0.0;
        $aMargin = $aStat['sales_ngn'] > 0 ? round(($aProfit / $aStat['sales_ngn']) * 100.0, 2) : $aConfigMargin;

        $rows[] = array_merge([
            'id' => 'api_bigisub_airtime',
            'name' => 'BigiSub Airtime Top-Up VTU API (All Nigerian Networks)',
            'provider' => 'BigiSub VTU',
            'category' => 'data_bills',
            'category_label' => 'Data & Bills',
            'orders' => $aOrders,
            'monthly_orders_est' => max(15, (int) round(($aOrders / $effectiveDays) * 30)),
            'sold_ngn' => $aStat['sales_ngn'],
            'cost_ngn' => $aStat['cost_ngn'],
            'profit_ngn' => $aProfit,
            'margin_percent' => $aMargin,
            'current_markup_display' => "Provider Disc: {$airtimeProvDisc}% • User Disc: {$airtimeDisc}% • Fee: ₦" . number_format($airtimeFeeVal, 2),
            'unit_cost_ngn' => $aUnitCost,
            'unit_sell_ngn' => $aUnitSell,
            'target_type' => 'utility_airtime_fee',
            'target_key' => 'utility_airtime_fee_value',
            'current_config_value' => $airtimeFeeVal,
            'admin_url' => '/admin/utilities',
        ], $classifyHealth(((int) ($utilSettings['utility_airtime_enabled'] ?? 1) === 1) && ($serviceStatuses['airtime'] ?? true), $aMargin, $aProfit, $aOrders, $aConfigMargin));

        // 7. BigiSub Electricity Bills API
        $eStat = $utilTypes['electricity'];
        $eProfit = $this->money($eStat['sales_ngn'] - $eStat['cost_ngn']);
        $eOrders = $eStat['orders'];
        $eUnitCost = $eOrders > 0 ? $this->money($eStat['cost_ngn'] / $eOrders) : 5000.0;
        $eUnitSell = $eOrders > 0
            ? $this->money($eStat['sales_ngn'] / $eOrders)
            : ($elecFeeMode === 'percent' ? $this->money($eUnitCost * (1.0 + $elecFeeVal / 100.0)) : $this->money($eUnitCost + $elecFeeVal));
        $eConfigMargin = $eUnitSell > 0 ? round((($eUnitSell - $eUnitCost) / $eUnitSell) * 100.0, 2) : 0.0;
        $eMargin = $eStat['sales_ngn'] > 0 ? round(($eProfit / $eStat['sales_ngn']) * 100.0, 2) : $eConfigMargin;

        $rows[] = array_merge([
            'id' => 'api_bigisub_electricity',
            'name' => 'BigiSub Electricity Token & Meter Bills API (DISCOs)',
            'provider' => 'BigiSub VTU',
            'category' => 'data_bills',
            'category_label' => 'Data & Bills',
            'orders' => $eOrders,
            'monthly_orders_est' => max(10, (int) round(($eOrders / $effectiveDays) * 30)),
            'sold_ngn' => $eStat['sales_ngn'],
            'cost_ngn' => $eStat['cost_ngn'],
            'profit_ngn' => $eProfit,
            'margin_percent' => $eMargin,
            'current_markup_display' => $elecFeeMode === 'percent'
                ? ('+' . number_format($elecFeeVal, 1) . '% Fee')
                : ('+₦' . number_format($elecFeeVal, 2) . ' Convenience Fee'),
            'unit_cost_ngn' => $eUnitCost,
            'unit_sell_ngn' => $eUnitSell,
            'target_type' => 'utility_electricity_fee',
            'target_key' => 'utility_electricity_fee_value',
            'current_config_value' => $elecFeeVal,
            'admin_url' => '/admin/utilities',
        ], $classifyHealth(((int) ($utilSettings['utility_electricity_enabled'] ?? 1) === 1) && ($serviceStatuses['electricity'] ?? true), $eMargin, $eProfit, $eOrders, $eConfigMargin));

        // 8. BigiSub Betting Wallet Funding API
        $bStat = $utilTypes['betting'];
        $bProfit = $this->money($bStat['sales_ngn'] - $bStat['cost_ngn']);
        $bOrders = $bStat['orders'];
        $bUnitCost = $bOrders > 0 ? $this->money($bStat['cost_ngn'] / $bOrders) : 2000.0;
        $bUnitSell = $bOrders > 0
            ? $this->money($bStat['sales_ngn'] / $bOrders)
            : ($betFeeMode === 'percent' ? $this->money($bUnitCost * (1.0 + $betFeeVal / 100.0)) : $this->money($bUnitCost + $betFeeVal));
        $bConfigMargin = $bUnitSell > 0 ? round((($bUnitSell - $bUnitCost) / $bUnitSell) * 100.0, 2) : 0.0;
        $bMargin = $bStat['sales_ngn'] > 0 ? round(($bProfit / $bStat['sales_ngn']) * 100.0, 2) : $bConfigMargin;

        $rows[] = array_merge([
            'id' => 'api_bigisub_betting',
            'name' => 'BigiSub Betting Wallet Funding API (SportyBet, Bet9ja, 1xBet)',
            'provider' => 'BigiSub VTU',
            'category' => 'data_bills',
            'category_label' => 'Data & Bills',
            'orders' => $bOrders,
            'monthly_orders_est' => max(10, (int) round(($bOrders / $effectiveDays) * 30)),
            'sold_ngn' => $bStat['sales_ngn'],
            'cost_ngn' => $bStat['cost_ngn'],
            'profit_ngn' => $bProfit,
            'margin_percent' => $bMargin,
            'current_markup_display' => $betFeeMode === 'percent'
                ? ('+' . number_format($betFeeVal, 2) . '% Fee')
                : ('+₦' . number_format($betFeeVal, 2) . ' Fee'),
            'unit_cost_ngn' => $bUnitCost,
            'unit_sell_ngn' => $bUnitSell,
            'target_type' => 'utility_betting_fee',
            'target_key' => 'utility_betting_fee_value',
            'current_config_value' => $betFeeVal,
            'admin_url' => '/admin/utilities',
        ], $classifyHealth(((int) ($utilSettings['utility_betting_enabled'] ?? 1) === 1) && ($serviceStatuses['betting'] ?? true), $bMargin, $bProfit, $bOrders, $bConfigMargin));

        // 9. JustAnotherPanel (JAP) Social Media Boosting Master API
        $japTotalSales = array_sum(array_column($boostByService, 'sales_ngn'));
        $japTotalCost = array_sum(array_column($boostByService, 'cost_ngn'));
        $japTotalOrders = array_sum(array_column($boostByService, 'orders'));
        $japProfit = $this->money($japTotalSales - $japTotalCost);
        $japMargin = $japTotalSales > 0 ? round(($japProfit / $japTotalSales) * 100.0, 2) : round(($boostGlobalMarkup / (100.0 + $boostGlobalMarkup)) * 100.0, 2);
        $japUnitCost = $japTotalOrders > 0 ? $this->money($japTotalCost / $japTotalOrders) : 1000.0;
        $japUnitSell = $japTotalOrders > 0 ? $this->money($japTotalSales / $japTotalOrders) : $this->money($japUnitCost * (1.0 + $boostGlobalMarkup / 100.0));

        $rows[] = array_merge([
            'id' => 'api_jap_master',
            'name' => 'JustAnotherPanel (JAP) SMM Master API',
            'provider' => 'JustAnotherPanel',
            'category' => 'boosting',
            'category_label' => 'Boosting',
            'orders' => $japTotalOrders,
            'monthly_orders_est' => max(10, (int) round(($japTotalOrders / $effectiveDays) * 30)),
            'sold_ngn' => $this->money($japTotalSales),
            'cost_ngn' => $this->money($japTotalCost),
            'profit_ngn' => $japProfit,
            'margin_percent' => $japMargin,
            'current_markup_display' => '+' . number_format($boostGlobalMarkup, 1) . '% Global Markup',
            'unit_cost_ngn' => $japUnitCost,
            'unit_sell_ngn' => $japUnitSell,
            'target_type' => 'setting_percent',
            'target_key' => 'boost_markup_percent',
            'current_config_value' => $boostGlobalMarkup,
            'admin_url' => '/admin/boosting',
        ], $classifyHealth((bool) ($serviceStatuses['boosting'] ?? true), $japMargin, $japProfit, $japTotalOrders, $boostGlobalMarkup));

        // 10. Individual Boost Services from Orders or Catalog (including any low-margin or failing ones!)
        uasort($boostByService, fn ($a, $b) => $b['sales_ngn'] <=> $a['sales_ngn']);
        foreach (array_slice($boostByService, 0, 5, true) as $sId => $bSvc) {
            if ($sId <= 0) {
                continue;
            }
            $bsProfit = $this->money($bSvc['sales_ngn'] - $bSvc['cost_ngn']);
            $bsMargin = $bSvc['sales_ngn'] > 0 ? round(($bsProfit / $bSvc['sales_ngn']) * 100.0, 2) : 0.0;
            $rateCostNgn = $this->money(max(0.01, $bSvc['rate_usd']) * $ngnPerUsd);
            $rateSellUsd = $bSvc['price_override_usd'] !== null
                ? $bSvc['price_override_usd']
                : ($bSvc['rate_usd'] * (1.0 + $boostGlobalMarkup / 100.0));
            $rateSellNgn = $this->money(max(0.01, $rateSellUsd) * $ngnPerUsd);

            $rows[] = array_merge([
                'id' => 'boost_svc_' . $sId,
                'name' => 'Boost #' . $bSvc['jap_service_id'] . ' • ' . $bSvc['name'],
                'provider' => 'JAP SMM',
                'category' => 'boosting',
                'category_label' => 'Boosting',
                'orders' => $bSvc['orders'],
                'monthly_orders_est' => max(5, (int) round(($bSvc['orders'] / $effectiveDays) * 30)),
                'sold_ngn' => $bSvc['sales_ngn'],
                'cost_ngn' => $bSvc['cost_ngn'],
                'profit_ngn' => $bsProfit,
                'margin_percent' => $bsMargin,
                'current_markup_display' => '₦' . number_format($rateSellNgn, 2) . ' / 1k (Cost: ₦' . number_format($rateCostNgn, 2) . ')',
                'unit_cost_ngn' => $rateCostNgn,
                'unit_sell_ngn' => $rateSellNgn,
                'target_type' => 'boost_service_override_ngn',
                'target_key' => (string) $sId,
                'current_config_value' => $rateSellNgn,
                'admin_url' => '/admin/boosting?q=' . urlencode((string) $bSvc['jap_service_id']),
            ], $classifyHealth($bSvc['is_active'] && $bSvc['fail_count'] < 3, $bsMargin, $bsProfit, $bSvc['orders'], $bsMargin));
        }

        // Also scan catalog BoostServices that have price_override <= rate (Zero or Negative margin in catalog!)
        if (Schema::hasTable('boost_services')) {
            $unprofitableCatalogBoosts = BoostService::whereNotNull('price_override')
                ->whereColumn('price_override', '<=', 'rate')
                ->limit(5)
                ->get();
            foreach ($unprofitableCatalogBoosts as $uBoost) {
                $alreadyListed = collect($rows)->contains('id', 'boost_svc_' . $uBoost->id);
                if ($alreadyListed) {
                    continue;
                }
                $uCostNgn = $this->money(((float) $uBoost->rate) * $ngnPerUsd);
                $uSellNgn = $this->money(((float) $uBoost->price_override) * $ngnPerUsd);
                $uProfitNgn = $this->money($uSellNgn - $uCostNgn);
                $uMargin = $uSellNgn > 0 ? round(($uProfitNgn / $uSellNgn) * 100.0, 2) : -100.0;

                $rows[] = array_merge([
                    'id' => 'boost_svc_' . $uBoost->id,
                    'name' => 'Boost #' . $uBoost->jap_service_id . ' • ' . $uBoost->name,
                    'provider' => 'JAP SMM',
                    'category' => 'boosting',
                    'category_label' => 'Boosting',
                    'orders' => 0,
                    'monthly_orders_est' => 10,
                    'sold_ngn' => 0.0,
                    'cost_ngn' => 0.0,
                    'profit_ngn' => $uProfitNgn,
                    'margin_percent' => $uMargin,
                    'current_markup_display' => 'Override: ₦' . number_format($uSellNgn, 2) . ' / 1k (Cost: ₦' . number_format($uCostNgn, 2) . ')',
                    'unit_cost_ngn' => $uCostNgn,
                    'unit_sell_ngn' => $uSellNgn,
                    'target_type' => 'boost_service_override_ngn',
                    'target_key' => (string) $uBoost->id,
                    'current_config_value' => $uSellNgn,
                    'admin_url' => '/admin/boosting?q=' . urlencode((string) $uBoost->jap_service_id),
                ], $classifyHealth((bool) $uBoost->is_active, $uMargin, $uProfitNgn, 0, $uMargin));
            }
        }

        // 11. MAY22SMS Digital Logs Marketplace
        $logsProfit = $this->money($logsSalesNgn - $logsCostNgn);
        $logsMargin = $logsSalesNgn > 0 ? round(($logsProfit / $logsSalesNgn) * 100.0, 2) : round(100.0 - $logsWholesaleCostPercent, 2);
        $logsUnitSell = $logsOrdersCount > 0 ? $this->money($logsSalesNgn / $logsOrdersCount) : 2500.0;
        $logsUnitCost = $this->money($logsUnitSell * ($logsWholesaleCostPercent / 100.0));

        $rows[] = array_merge([
            'id' => 'api_logs_store',
            'name' => 'MAY22SMS Digital Account Logs Store',
            'provider' => 'Internal Inventory',
            'category' => 'marketplace',
            'category_label' => 'Marketplace',
            'orders' => $logsOrdersCount,
            'monthly_orders_est' => max(10, (int) round(($logsOrdersCount / $effectiveDays) * 30)),
            'sold_ngn' => $logsSalesNgn,
            'cost_ngn' => $logsCostNgn,
            'profit_ngn' => $logsProfit,
            'margin_percent' => $logsMargin,
            'current_markup_display' => 'Avg ₦' . number_format($logsUnitSell, 2) . ' / order (' . number_format(100 - $logsWholesaleCostPercent, 0) . '% net)',
            'unit_cost_ngn' => $logsUnitCost,
            'unit_sell_ngn' => $logsUnitSell,
            'target_type' => 'logs_wholesale_cost_percent',
            'target_key' => 'logs_wholesale_cost_percent',
            'current_config_value' => $logsWholesaleCostPercent,
            'admin_url' => '/admin/logs',
        ], $classifyHealth((bool) ($serviceStatuses['digital_logs'] ?? true), $logsMargin, $logsProfit, $logsOrdersCount, $logsMargin));

        // 12. Top Active Log Items in Marketplace
        if (Schema::hasTable('log_items')) {
            $topLogItems = LogItem::where('is_active', true)->take(4)->get();
            foreach ($topLogItems as $lItem) {
                $liSellNgn = $this->money(((float) $lItem->price) * $ngnPerUsd);
                $liCostNgn = $this->money($liSellNgn * ($logsWholesaleCostPercent / 100.0));
                $liProfitNgn = $this->money($liSellNgn - $liCostNgn);
                $liMargin = $liSellNgn > 0 ? round(($liProfitNgn / $liSellNgn) * 100.0, 2) : 100.0;
                $soldCredsCount = Schema::hasTable('log_credentials')
                    ? (int) DB::table('log_credentials')->where('log_item_id', $lItem->id)->where('is_sold', true)->count()
                    : 0;

                $rows[] = array_merge([
                    'id' => 'log_item_' . $lItem->id,
                    'name' => 'Account Log • ' . $lItem->title . ' (' . ucfirst((string) $lItem->platform) . ')',
                    'provider' => 'Logs Inventory',
                    'category' => 'marketplace',
                    'category_label' => 'Marketplace',
                    'orders' => $soldCredsCount,
                    'monthly_orders_est' => max(5, $soldCredsCount),
                    'sold_ngn' => $this->money($soldCredsCount * $liSellNgn),
                    'cost_ngn' => $this->money($soldCredsCount * $liCostNgn),
                    'profit_ngn' => $this->money($soldCredsCount * $liProfitNgn),
                    'margin_percent' => $liMargin,
                    'current_markup_display' => '₦' . number_format($liSellNgn, 2) . ' per account',
                    'unit_cost_ngn' => $liCostNgn,
                    'unit_sell_ngn' => $liSellNgn,
                    'target_type' => 'log_item_price_ngn',
                    'target_key' => (string) $lItem->id,
                    'current_config_value' => $liSellNgn,
                    'admin_url' => '/admin/logs',
                ], $classifyHealth((bool) $lItem->is_active && ! (bool) $lItem->is_out_of_stock, $liMargin, $liProfitNgn, $soldCredsCount, $liMargin));
            }
        }

        // 13. Quidax Crypto Off-Ramp API
        $cProfit = $this->money($cryptoSalesNgn - $cryptoCostNgn);
        $cMargin = $cryptoSalesNgn > 0 ? round(($cProfit / $cryptoSalesNgn) * 100.0, 2) : 1.5;
        $rows[] = array_merge([
            'id' => 'api_quidax_crypto',
            'name' => 'Quidax Crypto-to-Naira Off-Ramp API',
            'provider' => 'Quidax',
            'category' => 'other',
            'category_label' => 'Other',
            'orders' => $cryptoOrders,
            'monthly_orders_est' => max(5, (int) round(($cryptoOrders / $effectiveDays) * 30)),
            'sold_ngn' => $cryptoSalesNgn,
            'cost_ngn' => $cryptoCostNgn,
            'profit_ngn' => $cProfit,
            'margin_percent' => $cMargin,
            'current_markup_display' => 'Platform Spread / Fee',
            'unit_cost_ngn' => $cryptoOrders > 0 ? $this->money($cryptoCostNgn / $cryptoOrders) : 14750.0,
            'unit_sell_ngn' => $cryptoOrders > 0 ? $this->money($cryptoSalesNgn / $cryptoOrders) : 15000.0,
            'target_type' => 'setting_percent',
            'target_key' => 'payment_method_crypto_charge_percent',
            'current_config_value' => (float) (Setting::where('key', 'payment_method_crypto_charge_percent')->value('value') ?? 1.5),
            'admin_url' => '/admin/crypto',
        ], $classifyHealth((bool) ($serviceStatuses['crypto_to_naira'] ?? true), $cMargin, $cProfit, $cryptoOrders, $cMargin));

        // Build Low-Margin & Loss-Making API Alerts
        $alerts = [];
        foreach ($rows as $r) {
            if (in_array($r['key'], ['loss', 'zero', 'low', 'unavailable'], true)) {
                $reason = match ($r['key']) {
                    'loss' => "Operating at a negative margin ({$r['margin_percent']}%). Provider cost exceeds current selling price.",
                    'zero' => "Operating at 0% gross profit margin. Selling price matches wholesale provider cost.",
                    'low' => "Operating at a thin margin ({$r['margin_percent']}% < 10% threshold). Consider optimizing markup.",
                    'unavailable' => 'API service is currently paused or auto-deactivated due to provider errors.',
                    default => 'Needs pricing review.',
                };
                $alerts[] = [
                    'api_id' => $r['id'],
                    'name' => $r['name'],
                    'provider' => $r['provider'],
                    'status' => $r['status'],
                    'severity' => $r['key'],
                    'margin_percent' => $r['margin_percent'],
                    'profit_ngn' => $r['profit_ngn'],
                    'unit_cost_ngn' => $r['unit_cost_ngn'],
                    'unit_sell_ngn' => $r['unit_sell_ngn'],
                    'reason' => $reason,
                ];
            }
        }

        return [$rows, $alerts];
    }

    /**
     * Get combined pricing change audit log history.
     */
    public function getPricingAuditHistory(): array
    {
        $history = [];

        $rawJson = (string) (Setting::where('key', 'sales_pricing_audit_history')->value('value') ?? '');
        if ($rawJson !== '') {
            $decoded = json_decode($rawJson, true);
            if (is_array($decoded)) {
                $history = $decoded;
            }
        }

        if (Schema::hasTable('utility_pricing_audit_logs')) {
            $utilLogs = DB::table('utility_pricing_audit_logs')->orderByDesc('id')->limit(15)->get();
            foreach ($utilLogs as $ul) {
                $history[] = [
                    'admin_id' => $ul->admin_id,
                    'admin_name' => $ul->admin_name ?: 'Admin',
                    'service' => 'Utility (' . strtoupper((string) $ul->service_type) . ' • ' . $ul->setting_key . ')',
                    'old_price' => (string) $ul->previous_value,
                    'new_price' => (string) $ul->new_value,
                    'reason' => 'Updated via Utility Pricing Configuration',
                    'created_at' => (string) $ul->created_at,
                ];
            }
        }

        usort($history, fn ($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return array_slice($history, 0, 25);
    }

    /**
     * Apply a live pricing update from the Predictive Sales & Profit Simulator and record an audit log entry.
     */
    public function applySimulatorPriceUpdate(
        string $targetType,
        string $targetKey,
        float $newSellingPriceNgn,
        float $unitCostNgn,
        float $targetMarginPercent,
        string $serviceName,
        string $reason,
        $adminUser,
        ?string $ip = null,
        ?string $userAgent = null
    ): array {
        $ngnPerUsd = $this->getNgnPerUsd();
        $oldDisplay = '';
        $newDisplay = '';

        // Calculate markup % over cost: ((Sell - Cost) / Cost) * 100
        $markupOverCostPercent = $unitCostNgn > 0
            ? round((($newSellingPriceNgn - $unitCostNgn) / $unitCostNgn) * 100.0, 2)
            : max(0.0, round($targetMarginPercent, 2));

        if ($markupOverCostPercent < 0) {
            $markupOverCostPercent = 0.0;
        }

        if ($targetType === 'setting_percent') {
            $oldVal = (string) (Setting::where('key', $targetKey)->value('value') ?? '20');
            Setting::updateOrCreate(['key' => $targetKey], ['value' => (string) $markupOverCostPercent]);
            $oldDisplay = '+' . $oldVal . '% Markup';
            $newDisplay = '+' . $markupOverCostPercent . '% Markup (₦' . number_format($newSellingPriceNgn, 2) . ')';
        } elseif ($targetType === 'sms_service_percent') {
            $global = (float) (Setting::where('key', 'sms_markup_percent')->value('value') ?? 20.0);
            $raw = (string) (Setting::where('key', 'sms_markup_by_service')->value('value') ?? '');
            $map = $raw !== '' ? (json_decode($raw, true) ?: []) : [];
            $oldAddon = (float) ($map[$targetKey] ?? 0.0);
            $newAddon = round($markupOverCostPercent - $global, 2);
            $map[$targetKey] = $newAddon;
            Setting::updateOrCreate(['key' => 'sms_markup_by_service'], ['value' => json_encode($map)]);
            $oldDisplay = '+' . ($global + $oldAddon) . '% Total Markup';
            $newDisplay = '+' . $markupOverCostPercent . '% Total Markup (₦' . number_format($newSellingPriceNgn, 2) . ')';
        } elseif ($targetType === 'sms_country_percent') {
            $raw = (string) (Setting::where('key', 'sms_markup_by_country')->value('value') ?? '');
            $map = $raw !== '' ? (json_decode($raw, true) ?: []) : [];
            $oldVal = (float) ($map[$targetKey] ?? (Setting::where('key', 'sms_markup_percent')->value('value') ?? 20.0));
            $map[$targetKey] = $markupOverCostPercent;
            Setting::updateOrCreate(['key' => 'sms_markup_by_country'], ['value' => json_encode($map)]);
            $oldDisplay = '+' . $oldVal . '% Country Markup';
            $newDisplay = '+' . $markupOverCostPercent . '% Country Markup (₦' . number_format($newSellingPriceNgn, 2) . ')';
        } elseif (in_array($targetType, ['utility_data_markup', 'utility_airtime_fee', 'utility_electricity_fee', 'utility_betting_fee'], true)) {
            $pricingService = app(UtilityPricingService::class);
            $current = $pricingService->getAllSettings();
            $oldVal = (string) ($current[$targetKey] ?? '0');

            // Determine whether this utility uses fixed NGN fee or percent
            $modeKey = match ($targetType) {
                'utility_data_markup' => 'utility_data_pricing_mode',
                'utility_airtime_fee' => 'utility_airtime_fee_mode',
                'utility_electricity_fee' => 'utility_electricity_fee_mode',
                'utility_betting_fee' => 'utility_betting_fee_mode',
            };
            $mode = (string) ($current[$modeKey] ?? 'fixed');
            $feeOrMarkupNgn = max(0.0, round($newSellingPriceNgn - $unitCostNgn, 2));

            $inputs = [];
            if ($mode === 'percent') {
                $inputs[$targetKey] = (string) $markupOverCostPercent;
                $newDisplay = '+' . $markupOverCostPercent . '% (' . '₦' . number_format($newSellingPriceNgn, 2) . ')';
            } else {
                if ($mode === 'none') {
                    $inputs[$modeKey] = 'fixed';
                }
                $inputs[$targetKey] = (string) $feeOrMarkupNgn;
                $newDisplay = '+₦' . number_format($feeOrMarkupNgn, 2) . ' Fee/Markup (Sell: ₦' . number_format($newSellingPriceNgn, 2) . ')';
            }
            $oldDisplay = 'Old Setting: ' . $oldVal;

            $pricingService->updateSettings(
                $inputs,
                $adminUser?->id,
                $adminUser?->name,
                $adminUser?->email,
                $ip,
                $userAgent
            );
        } elseif ($targetType === 'boost_service_override_ngn') {
            $svc = BoostService::findOrFail((int) $targetKey);
            $oldUsd = $svc->price_override !== null ? (float) $svc->price_override : (float) $svc->rate;
            $oldDisplay = '₦' . number_format($oldUsd * $ngnPerUsd, 2) . ' / 1k';
            $newUsd = round($newSellingPriceNgn / $ngnPerUsd, 4);
            $svc->price_override = $newUsd;
            $svc->save();
            $newDisplay = '₦' . number_format($newSellingPriceNgn, 2) . ' / 1k ($' . number_format($newUsd, 4) . ')';
        } elseif ($targetType === 'log_item_price_ngn') {
            $item = LogItem::findOrFail((int) $targetKey);
            $oldUsd = (float) $item->price;
            $oldDisplay = '₦' . number_format($oldUsd * $ngnPerUsd, 2);
            $newUsd = round($newSellingPriceNgn / $ngnPerUsd, 2);
            $item->price = $newUsd;
            $item->save();
            $newDisplay = '₦' . number_format($newSellingPriceNgn, 2) . ' ($' . number_format($newUsd, 2) . ')';
        } elseif ($targetType === 'logs_wholesale_cost_percent') {
            $oldVal = (string) (Setting::where('key', 'logs_wholesale_cost_percent')->value('value') ?? '0');
            $newCostRatio = $newSellingPriceNgn > 0 ? max(0.0, min(95.0, round(($unitCostNgn / $newSellingPriceNgn) * 100.0, 2))) : 0.0;
            Setting::updateOrCreate(['key' => 'logs_wholesale_cost_percent'], ['value' => (string) $newCostRatio]);
            $oldDisplay = $oldVal . '% Wholesale Cost Ratio';
            $newDisplay = $newCostRatio . '% Wholesale Cost Ratio';
        } else {
            $oldVal = (string) (Setting::where('key', $targetKey)->value('value') ?? '');
            Setting::updateOrCreate(['key' => $targetKey], ['value' => (string) $markupOverCostPercent]);
            $oldDisplay = $oldVal;
            $newDisplay = (string) $markupOverCostPercent;
        }

        // Append to persistent audit history in settings
        $rawHistory = (string) (Setting::where('key', 'sales_pricing_audit_history')->value('value') ?? '');
        $history = $rawHistory !== '' ? (json_decode($rawHistory, true) ?: []) : [];
        array_unshift($history, [
            'admin_id' => $adminUser?->id,
            'admin_name' => $adminUser?->name ?: 'Administrator',
            'admin_email' => $adminUser?->email ?: '',
            'service' => $serviceName,
            'target_type' => $targetType,
            'target_key' => $targetKey,
            'old_price' => $oldDisplay,
            'new_price' => $newDisplay,
            'reason' => $reason ?: 'Optimized margin via Predictive Sales & Profit Simulator',
            'ip_address' => $ip,
            'created_at' => now()->toDateTimeString(),
        ]);
        $history = array_slice($history, 0, 50);
        Setting::updateOrCreate(['key' => 'sales_pricing_audit_history'], ['value' => json_encode($history)]);

        return [
            'old_display' => $oldDisplay,
            'new_display' => $newDisplay,
            'service_name' => $serviceName,
        ];
    }
}
