<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BoostOrder;
use App\Models\BoostService;
use App\Models\FundingTransaction;
use App\Models\LogCart;
use App\Models\LogOrder;
use App\Models\Setting;
use App\Models\SmsOrder;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UtilityTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();
        $start = $today->copy()->subDays(6)->startOfDay();
        $start30d = $today->copy()->subDays(29)->startOfDay();

        $ngnPerUsd = (float) (Setting::where('key', 'ngn_per_usd')->value('value') ?? 1500);
        if ($ngnPerUsd <= 0) {
            $ngnPerUsd = 1500.0;
        }

        $totalUsers = User::count();
        $todayUsers = User::whereDate('created_at', $today)->count();
        $newUsers7d = User::where('created_at', '>=', $start)->count();
        $todayLogins = User::whereDate('last_login_at', $today)->count();

        // Active Users in Last 15 Minutes
        $fifteenMinsAgo = now()->subMinutes(15);
        $activeUsers15m = 0;
        try {
            if (Schema::hasTable('sessions')) {
                $activeUsers15m = (int) DB::table('sessions')
                    ->whereNotNull('user_id')
                    ->where('last_activity', '>=', $fifteenMinsAgo->getTimestamp())
                    ->distinct('user_id')
                    ->count('user_id');
            }
            if ($activeUsers15m === 0) {
                $activeUsers15m = (int) User::where('last_login_at', '>=', $fifteenMinsAgo)
                    ->orWhere('updated_at', '>=', $fifteenMinsAgo)
                    ->count();
            }
        } catch (\Throwable $e) {
            $activeUsers15m = (int) User::where('last_login_at', '>=', $fifteenMinsAgo)->count();
        }

        $verifiedUsers = User::where('account_status', 'active')->count();
        $pendingUsers = User::where('account_status', 'pending')->count();
        $blockedUsers = User::where('account_status', 'blocked')->count();

        $openTickets = SupportTicket::where('status', 'open')->count();
        $todayTickets = SupportTicket::whereDate('created_at', $today)->count();

        // Verified Successful Orders Today
        $todayLogsCount = LogOrder::where('status', 'completed')->whereDate('created_at', $today)->count();
        $todayLogsItems = (int) LogOrder::where('status', 'completed')->whereDate('created_at', $today)->sum('total_items');
        $todayLogsUsd = (float) LogOrder::where('status', 'completed')->whereDate('created_at', $today)->sum('total_amount');

        $todaySmsSuccessCount = SmsOrder::whereIn('status', ['RECEIVED', 'FINISHED', 'COMPLETED'])->whereDate('created_at', $today)->count();
        $todaySmsSuccessUsd = (float) SmsOrder::whereIn('status', ['RECEIVED', 'FINISHED', 'COMPLETED'])->whereDate('created_at', $today)->sum('price');
        $todaySmsCount = SmsOrder::whereDate('created_at', $today)->count();
        $todaySmsUsd = $todaySmsSuccessUsd;

        $todayBoostSuccessCount = BoostOrder::whereNotIn('status', ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed'])->whereDate('created_at', $today)->count();
        $todayBoostSuccessUsd = (float) BoostOrder::whereNotIn('status', ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed'])->whereDate('created_at', $today)->sum('charge');
        $todayBoostCount = BoostOrder::whereDate('created_at', $today)->count();
        $todayBoostUsd = $todayBoostSuccessUsd;

        $todayFundingCount = FundingTransaction::where('status', 'approved')->where(function ($q) use ($today) {
            $q->whereDate('approved_at', $today)->orWhere(function ($q2) use ($today) {
                $q2->whereNull('approved_at')->whereDate('created_at', $today);
            });
        })->count();
        $todayFundingUsd = (float) FundingTransaction::where('status', 'approved')->where(function ($q) use ($today) {
            $q->whereDate('approved_at', $today)->orWhere(function ($q2) use ($today) {
                $q2->whereNull('approved_at')->whereDate('created_at', $today);
            });
        })->sum('amount_usd');
        $pendingFundingCount = FundingTransaction::whereNull('approved_at')->whereNull('rejected_at')->count();

        // Utilities (Airtime, Data, Electricity, Betting)
        $hasUtilityTable = Schema::hasTable('utility_transactions');
        $todayUtilityCount = $hasUtilityTable ? UtilityTransaction::where('status', 'completed')->whereDate('created_at', $today)->count() : 0;
        $todayUtilityUsd = $hasUtilityTable ? (float) UtilityTransaction::where('status', 'completed')->whereDate('created_at', $today)->sum('total_charged_usd') : 0.0;
        $allTimeUtilityCount = $hasUtilityTable ? UtilityTransaction::where('status', 'completed')->count() : 0;
        $allTimeUtilityUsd = $hasUtilityTable ? (float) UtilityTransaction::where('status', 'completed')->sum('total_charged_usd') : 0.0;

        // 7-Day Verified Net Spend & Orders
        $weekLogsCount = LogOrder::where('status', 'completed')->where('created_at', '>=', $start)->count();
        $weekLogsUsd = (float) LogOrder::where('status', 'completed')->where('created_at', '>=', $start)->sum('total_amount');
        $weekSmsCount = SmsOrder::whereIn('status', ['RECEIVED', 'FINISHED', 'COMPLETED'])->where('created_at', '>=', $start)->count();
        $weekSmsUsd = (float) SmsOrder::whereIn('status', ['RECEIVED', 'FINISHED', 'COMPLETED'])->where('created_at', '>=', $start)->sum('price');
        $weekBoostCount = BoostOrder::whereNotIn('status', ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed'])->where('created_at', '>=', $start)->count();
        $weekBoostUsd = (float) BoostOrder::whereNotIn('status', ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed'])->where('created_at', '>=', $start)->sum('charge');
        $weekUtilityCount = $hasUtilityTable ? UtilityTransaction::where('status', 'completed')->where('created_at', '>=', $start)->count() : 0;
        $weekUtilityUsd = $hasUtilityTable ? (float) UtilityTransaction::where('status', 'completed')->where('created_at', '>=', $start)->sum('total_charged_usd') : 0.0;

        $weekNetSpendUsd = round($weekLogsUsd + $weekSmsUsd + $weekBoostUsd + $weekUtilityUsd, 2);
        $weekNetSpendNgn = round($weekNetSpendUsd * $ngnPerUsd, 2);
        $weekSuccessfulOrdersCount = $weekLogsCount + $weekSmsCount + $weekBoostCount + $weekUtilityCount;

        $weekDepositsUsd = (float) FundingTransaction::where('status', 'approved')->where('created_at', '>=', $start)->sum('amount_usd');
        $weekDepositsNgn = round($weekDepositsUsd * $ngnPerUsd, 2);
        $weekDepositsCount = (int) FundingTransaction::where('status', 'approved')->where('created_at', '>=', $start)->count();

        // Today Net Spend (NGN) & Today Successful Orders
        $todaySpentUsd = round($todaySmsSuccessUsd + $todayBoostSuccessUsd + $todayLogsUsd + $todayUtilityUsd, 2);
        $todayNetSpendNgn = round($todaySpentUsd * $ngnPerUsd, 2);
        $todaySuccessfulOrdersCount = $todaySmsSuccessCount + $todayBoostSuccessCount + $todayLogsCount + $todayUtilityCount;

        // Boost Catalog Services Count & All-time totals for Quick Stats
        $boostCatalogCount = Schema::hasTable('boost_services') ? (int) BoostService::count() : 0;
        $allTimeSmsTotalCount = (int) SmsOrder::count();
        $allTimeBoostTotalCount = (int) BoostOrder::count();

        // Buy Logs Analytics (Today's Unique Visitors, Highest Day, Total Opens)
        $buyLogsAnalyticsRaw = (string) (Setting::where('key', 'buy_logs_analytics_daily')->value('value') ?? '');
        $buyLogsDaily = $buyLogsAnalyticsRaw !== '' ? (json_decode($buyLogsAnalyticsRaw, true) ?: []) : [];
        $todayKey = $today->toDateString();
        $todayBuyLogUsers = isset($buyLogsDaily[$todayKey]['users']) && is_array($buyLogsDaily[$todayKey]['users'])
            ? array_map('intval', $buyLogsDaily[$todayKey]['users'])
            : [];
        // Merge users who bought or added logs to cart today
        $todayOrderLogUsers = LogOrder::whereDate('created_at', $today)->pluck('user_id')->map(fn ($id) => (int) $id)->toArray();
        $todayCartLogUsers = Schema::hasTable('log_carts')
            ? LogCart::whereDate('updated_at', $today)->pluck('user_id')->map(fn ($id) => (int) $id)->toArray()
            : [];
        $todayUniqueBuyLogsUsers = array_values(array_unique(array_merge($todayBuyLogUsers, $todayOrderLogUsers, $todayCartLogUsers)));
        $buyLogsUsersToday = count($todayUniqueBuyLogsUsers);
        $buyLogsOpensToday = max($buyLogsUsersToday, (int) ($buyLogsDaily[$todayKey]['opens'] ?? 0));

        $buyLogsHighestDayCount = $buyLogsUsersToday;
        $buyLogsHighestDayDate = $todayKey;
        $buyLogsTotalOpens = 0;
        foreach ($buyLogsDaily as $dKey => $dInfo) {
            $uCount = isset($dInfo['users']) && is_array($dInfo['users']) ? count($dInfo['users']) : 0;
            $oCount = max($uCount, (int) ($dInfo['opens'] ?? 0));
            $buyLogsTotalOpens += $oCount;
            if ($uCount >= $buyLogsHighestDayCount) {
                $buyLogsHighestDayCount = $uCount;
                $buyLogsHighestDayDate = (string) $dKey;
            }
        }
        $buyLogsTotalOpens = max($buyLogsTotalOpens, $buyLogsOpensToday, (int) LogOrder::count());

        // Services availability stats
        $servicesTotal = \App\Models\ServiceConfiguration::count();
        $servicesEnabled = \App\Models\ServiceConfiguration::where('is_enabled', true)->count();
        $servicesDisabled = max(0, $servicesTotal - $servicesEnabled);
        $serviceStatuses = app(\App\Services\ServiceManager::class)->getAllStatuses();

        $totalRevenueUsd = $todayFundingUsd;

        // Admin Net Gain / Profit Breakdown
        $smsMarkup = (float) (Setting::where('key', 'sms_markup_percent')->value('value') ?? 20);
        $boostMarkup = (float) (Setting::where('key', 'boost_markup_percent')->value('value') ?? 20);

        $smsMultiplier = $smsMarkup / (100 + $smsMarkup);
        $boostMultiplier = $boostMarkup / (100 + $boostMarkup);

        $todaySmsGain = round($todaySmsUsd * $smsMultiplier, 2);
        $todayBoostGain = round($todayBoostUsd * $boostMultiplier, 2);
        $todayLogsGain = round($todayLogsUsd, 2);
        $todayTotalGain = round($todaySmsGain + $todayBoostGain + $todayLogsGain, 2);

        $allTimeSmsUsd = (float) SmsOrder::whereIn('status', ['RECEIVED', 'FINISHED', 'COMPLETED'])->sum('price');
        $allTimeBoostUsd = (float) BoostOrder::whereNotIn('status', ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed'])->sum('charge');
        $allTimeLogsUsd = (float) LogOrder::where('status', 'completed')->sum('total_amount');

        $totalSmsGain = round($allTimeSmsUsd * $smsMultiplier, 2);
        $totalBoostGain = round($allTimeBoostUsd * $boostMultiplier, 2);
        $totalLogsGain = round($allTimeLogsUsd, 2);
        $totalAllTimeGain = round($totalSmsGain + $totalBoostGain + $totalLogsGain, 2);

        // Comprehensive Total Spent metrics (SMS + Logs + Boosting + Utilities)
        $allTimeSpentUsd = round($allTimeSmsUsd + $allTimeBoostUsd + $allTimeLogsUsd + $allTimeUtilityUsd, 2);
        $allTimeNetSpendNgn = round($allTimeSpentUsd * $ngnPerUsd, 2);

        // All-Time Funding Confirmed
        $allTimeFundingUsd = (float) FundingTransaction::where('status', 'approved')->sum('amount_usd');
        $allTimeFundingCount = (int) FundingTransaction::where('status', 'approved')->count();
        $allTimeDepositsNgn = round($allTimeFundingUsd * $ngnPerUsd, 2);
        $todayDepositsNgn = round($todayFundingUsd * $ngnPerUsd, 2);

        // Order Volumes
        $allTimeSmsCount = (int) SmsOrder::whereIn('status', ['RECEIVED', 'FINISHED', 'COMPLETED'])->count();
        $allTimeBoostCount = (int) BoostOrder::whereNotIn('status', ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed'])->count();
        $allTimeLogsCount = (int) LogOrder::where('status', 'completed')->count();
        $allTimeOrdersCount = $allTimeSmsCount + $allTimeBoostCount + $allTimeLogsCount + $allTimeUtilityCount;
        $todayOrdersCount = $todaySuccessfulOrdersCount;

        // Profit Margins %
        $allTimeProfitMargin = $allTimeSpentUsd > 0 ? round(($totalAllTimeGain / $allTimeSpentUsd) * 100, 1) : 0;
        $todayProfitMargin = $todaySpentUsd > 0 ? round(($todayTotalGain / $todaySpentUsd) * 100, 1) : 0;

        // Quick Alert Counters
        $pendingOrdersCount = (int) LogOrder::where('status', 'pending')->count()
                            + (int) SmsOrder::whereIn('status', ['PENDING', 'WAITING', 'pending'])->count()
                            + (int) BoostOrder::whereIn('status', ['pending', 'processing'])->count();
        $pendingReportsCount = (int) \App\Models\OrderReport::where('status', 'pending')->count();

        // =========================================================================
        // DAILY SPEND & CUSTOMER ACTIVITY FEED (Filtered by Period, Type, Category, Search)
        // =========================================================================
        $feedPeriod = (string) $request->query('feed_period', '7d');
        if (! in_array($feedPeriod, ['today', 'yesterday', '7d', '30d', 'all'], true)) {
            $feedPeriod = '7d';
        }
        $feedType = (string) $request->query('feed_type', 'all');
        if (! in_array($feedType, ['all', 'purchase', 'deposit', 'refund'], true)) {
            $feedType = 'all';
        }
        $feedCategory = (string) $request->query('feed_category', 'all');
        $feedSearch = trim((string) $request->query('feed_q', ''));

        $periodStart = null;
        $periodEnd = null;
        $periodLabel = 'Past 7 Days';
        if ($feedPeriod === 'today') {
            $periodStart = $today->copy()->startOfDay();
            $periodEnd = $today->copy()->endOfDay();
            $periodLabel = 'Today';
        } elseif ($feedPeriod === 'yesterday') {
            $periodStart = $yesterday->copy()->startOfDay();
            $periodEnd = $yesterday->copy()->endOfDay();
            $periodLabel = 'Yesterday';
        } elseif ($feedPeriod === '7d') {
            $periodStart = $start;
            $periodLabel = 'Past 7 Days';
        } elseif ($feedPeriod === '30d') {
            $periodStart = $start30d;
            $periodLabel = 'Past 30 Days';
        } else {
            $periodLabel = 'All Time';
        }

        // Build unified feed subquery across Deposits, Log Orders, SMS Orders, Boost Orders, Utilities, and Refunds
        // 1. Confirmed Wallet Deposits
        $feedDeposits = DB::table('funding_transactions')
            ->join('users', 'users.id', '=', 'funding_transactions.user_id')
            ->where('funding_transactions.status', 'approved')
            ->selectRaw("'deposit' as activity_type")
            ->selectRaw("'Wallet Funding' as category_label")
            ->selectRaw("'funding' as category_key")
            ->selectRaw("CONCAT('Wallet Deposit via ', UPPER(COALESCE(NULLIF(funding_transactions.payment_method, ''), NULLIF(funding_transactions.provider, ''), 'WALLET'))) as item_title")
            ->addSelect([
                'funding_transactions.id as record_id',
                'users.name as user_name',
                'users.email as user_email',
                'funding_transactions.amount_usd as amount_usd',
                DB::raw("'Success' as status_label"),
                'funding_transactions.created_at as created_at',
                DB::raw("COALESCE(funding_transactions.reference, CONCAT('FUND-', funding_transactions.id)) as reference"),
            ]);

        // 2. Completed Account Log Purchases (with actual LogItem title e.g. "Buy Logs order: Active Following")
        $logItemTitlesSub = DB::table('log_credentials')
            ->join('log_items', 'log_items.id', '=', 'log_credentials.log_item_id')
            ->whereNotNull('log_credentials.log_order_id')
            ->selectRaw('log_credentials.log_order_id, MIN(log_items.title) as first_item_title')
            ->groupBy('log_credentials.log_order_id');

        $feedLogs = DB::table('log_orders')
            ->join('users', 'users.id', '=', 'log_orders.user_id')
            ->leftJoinSub($logItemTitlesSub, 'li', 'li.log_order_id', '=', 'log_orders.id')
            ->where('log_orders.status', 'completed')
            ->selectRaw("'purchase' as activity_type")
            ->selectRaw("'Account Log' as category_label")
            ->selectRaw("'logs' as category_key")
            ->selectRaw("CONCAT('Buy Logs order: ', COALESCE(li.first_item_title, CONCAT(COALESCE(log_orders.total_items, 1), ' Account Log(s)'))) as item_title")
            ->addSelect([
                'log_orders.id as record_id',
                'users.name as user_name',
                'users.email as user_email',
                'log_orders.total_amount as amount_usd',
                DB::raw("'Completed' as status_label"),
                'log_orders.created_at as created_at',
                DB::raw("CONCAT('buylogs-blog-', log_orders.id) as reference"),
            ]);

        // 3. Successful Virtual SMS Purchases
        $feedSms = DB::table('sms_orders')
            ->join('users', 'users.id', '=', 'sms_orders.user_id')
            ->whereIn('sms_orders.status', ['RECEIVED', 'COMPLETED', 'FINISHED'])
            ->selectRaw("'purchase' as activity_type")
            ->selectRaw("'Virtual SMS' as category_label")
            ->selectRaw("'sms' as category_key")
            ->selectRaw("CONCAT('Virtual SMS: ', UPPER(COALESCE(sms_orders.product, 'OTP')), ' (', UPPER(COALESCE(sms_orders.country, 'USA')), ') • ', COALESCE(sms_orders.phone_number, '')) as item_title")
            ->addSelect([
                'sms_orders.id as record_id',
                'users.name as user_name',
                'users.email as user_email',
                'sms_orders.price as amount_usd',
                DB::raw("'Completed' as status_label"),
                'sms_orders.created_at as created_at',
                DB::raw("CONCAT('SMSORDER-', sms_orders.id) as reference"),
            ]);

        // 4. Social Boost Purchases
        $feedBoost = DB::table('boost_orders')
            ->join('users', 'users.id', '=', 'boost_orders.user_id')
            ->leftJoin('boost_services', 'boost_services.id', '=', 'boost_orders.boost_service_id')
            ->whereNotIn('boost_orders.status', ['canceled', 'cancelled', 'Canceled', 'Cancelled', 'refunded', 'Refunded', 'failed', 'Failed'])
            ->selectRaw("'purchase' as activity_type")
            ->selectRaw("'Social Boost' as category_label")
            ->selectRaw("'boost' as category_key")
            ->selectRaw("CONCAT('Social Boost: ', COALESCE(boost_services.name, 'SMM Engagement'), ' (Qty: ', COALESCE(boost_orders.quantity, 0), ')') as item_title")
            ->addSelect([
                'boost_orders.id as record_id',
                'users.name as user_name',
                'users.email as user_email',
                'boost_orders.charge as amount_usd',
                DB::raw("'Completed' as status_label"),
                'boost_orders.created_at as created_at',
                DB::raw("CONCAT('BOOST-', boost_orders.id) as reference"),
            ]);

        // 5. Refunds & Reversals (SMS refunds + Wallet refunds)
        $feedSmsRefunds = DB::table('sms_orders')
            ->join('users', 'users.id', '=', 'sms_orders.user_id')
            ->whereIn('sms_orders.status', ['CANCELED', 'CANCELLED', 'REFUNDED', 'TIMEOUT'])
            ->where('sms_orders.price', '>', 0)
            ->selectRaw("'refund' as activity_type")
            ->selectRaw("'Refund / Reversal' as category_label")
            ->selectRaw("'refund' as category_key")
            ->selectRaw("CONCAT('Refund: Virtual SMS • ', UPPER(COALESCE(sms_orders.product, 'OTP')), ' (', UPPER(COALESCE(sms_orders.country, 'USA')), ') to ', COALESCE(sms_orders.phone_number, '')) as item_title")
            ->addSelect([
                'sms_orders.id as record_id',
                'users.name as user_name',
                'users.email as user_email',
                'sms_orders.price as amount_usd',
                DB::raw("'Refunded' as status_label"),
                'sms_orders.updated_at as created_at',
                DB::raw("CONCAT('sms-refund-', sms_orders.id) as reference"),
            ]);

        $feedUnion = $feedDeposits
            ->unionAll($feedLogs)
            ->unionAll($feedSms)
            ->unionAll($feedBoost)
            ->unionAll($feedSmsRefunds);

        // 6. Add Digital Utilities (Completed purchases + Refunded reversals e.g. "Refund: Data • MTN 5GB SME to 0906...")
        if ($hasUtilityTable) {
            $feedUtilitiesCompleted = DB::table('utility_transactions')
                ->join('users', 'users.id', '=', 'utility_transactions.user_id')
                ->where('utility_transactions.status', 'completed')
                ->selectRaw("'purchase' as activity_type")
                ->selectRaw("'Utilities & VTU' as category_label")
                ->selectRaw("'utility' as category_key")
                ->selectRaw("CONCAT(UPPER(COALESCE(utility_transactions.service_type, 'VTU')), ' • ', COALESCE(utility_transactions.product_name, utility_transactions.network_or_disco, ''), ' to ', COALESCE(utility_transactions.customer_target, '')) as item_title")
                ->addSelect([
                    'utility_transactions.id as record_id',
                    'users.name as user_name',
                    'users.email as user_email',
                    'utility_transactions.total_charged_usd as amount_usd',
                    DB::raw("'Completed' as status_label"),
                    'utility_transactions.created_at as created_at',
                    DB::raw("COALESCE(utility_transactions.reference, CONCAT('UTL-', utility_transactions.id)) as reference"),
                ]);

            $feedUtilitiesRefunded = DB::table('utility_transactions')
                ->join('users', 'users.id', '=', 'utility_transactions.user_id')
                ->whereIn('utility_transactions.status', ['refunded', 'failed'])
                ->whereNotNull('utility_transactions.refunded_at')
                ->selectRaw("'refund' as activity_type")
                ->selectRaw("'Refund / Reversal' as category_label")
                ->selectRaw("'refund' as category_key")
                ->selectRaw("CONCAT('Refund: ', UPPER(COALESCE(utility_transactions.service_type, 'Data')), ' • ', COALESCE(utility_transactions.product_name, utility_transactions.network_or_disco, ''), ' to ', COALESCE(utility_transactions.customer_target, '')) as item_title")
                ->addSelect([
                    'utility_transactions.id as record_id',
                    'users.name as user_name',
                    'users.email as user_email',
                    'utility_transactions.total_charged_usd as amount_usd',
                    DB::raw("'Refunded' as status_label"),
                    'utility_transactions.refunded_at as created_at',
                    DB::raw("CONCAT('utility-refund-', COALESCE(utility_transactions.reference, utility_transactions.id)) as reference"),
                ]);

            $feedUnion = $feedUnion
                ->unionAll($feedUtilitiesCompleted)
                ->unionAll($feedUtilitiesRefunded);
        }

        // Compute Period Summary KPIs (Net Spend, Deposits, Refunds, Net Cashflow)
        $summaryBaseQuery = DB::query()->fromSub($feedUnion, 'f');
        if ($periodStart !== null) {
            $summaryBaseQuery->where('created_at', '>=', $periodStart);
        }
        if ($periodEnd !== null) {
            $summaryBaseQuery->where('created_at', '<=', $periodEnd);
        }

        $periodStatsRows = (clone $summaryBaseQuery)
            ->selectRaw('activity_type, COUNT(*) as cnt, COALESCE(SUM(amount_usd), 0) as sum_usd')
            ->groupBy('activity_type')
            ->get()
            ->keyBy('activity_type');

        $periodPurchasesCount = (int) ($periodStatsRows['purchase']->cnt ?? 0);
        $periodNetSpendUsd = (float) ($periodStatsRows['purchase']->sum_usd ?? 0);
        $periodNetSpendNgn = round($periodNetSpendUsd * $ngnPerUsd, 2);

        $periodDepositsCount = (int) ($periodStatsRows['deposit']->cnt ?? 0);
        $periodDepositsUsd = (float) ($periodStatsRows['deposit']->sum_usd ?? 0);
        $periodDepositsNgn = round($periodDepositsUsd * $ngnPerUsd, 2);

        $periodRefundsCount = (int) ($periodStatsRows['refund']->cnt ?? 0);
        $periodRefundsUsd = (float) ($periodStatsRows['refund']->sum_usd ?? 0);
        $periodRefundsNgn = round($periodRefundsUsd * $ngnPerUsd, 2);

        // Apply Type, Category & Search filters to the Feed table query
        $filteredFeedQuery = clone $summaryBaseQuery;
        if ($feedType !== 'all') {
            $filteredFeedQuery->where('activity_type', $feedType);
        }
        if ($feedCategory !== 'all') {
            $filteredFeedQuery->where('category_key', $feedCategory);
        }
        if ($feedSearch !== '') {
            $like = '%' . $feedSearch . '%';
            $filteredFeedQuery->where(function ($sub) use ($like) {
                $sub->where('user_email', 'like', $like)
                    ->orWhere('user_name', 'like', $like)
                    ->orWhere('item_title', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhere('category_label', 'like', $like);
            });
        }

        // CSV Export support for Daily Spend & Customer Activity Feed
        if ($request->query('export_feed') === 'csv') {
            $exportRows = (clone $filteredFeedQuery)->orderByDesc('created_at')->limit(3000)->get();
            $filename = 'may22sms-activity-feed-' . $feedPeriod . '-' . now()->format('Ymd-His') . '.csv';

            return response()->streamDownload(function () use ($exportRows, $ngnPerUsd) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Customer Email', 'Customer Name', 'Type', 'Item / Service / Channel', 'Category', 'Amount (NGN)', 'Status', 'Date & Time', 'Reference']);
                foreach ($exportRows as $r) {
                    $amtNgn = round(((float) $r->amount_usd) * $ngnPerUsd, 2);
                    fputcsv($out, [
                        $r->user_email,
                        $r->user_name,
                        ucfirst((string) $r->activity_type),
                        $r->item_title,
                        $r->category_label,
                        number_format($amtNgn, 2, '.', ''),
                        $r->status_label,
                        $r->created_at,
                        $r->reference,
                    ]);
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv']);
        }

        $dailySpendFeed = $filteredFeedQuery
            ->orderByDesc('created_at')
            ->paginate(25, ['*'], 'feed_page');
        $dailySpendFeed->appends($request->query());

        $seriesDates = collect(range(6, 0))->map(fn ($i) => $today->copy()->subDays($i)->toDateString());

        $registrationsByDay = User::selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->where('created_at', '>=', $start)
            ->groupBy('d')
            ->pluck('c', 'd');

        $logSalesByDay = LogOrder::selectRaw('DATE(created_at) as d, SUM(total_amount) as a, SUM(total_items) as i')
            ->where('status', 'completed')
            ->where('created_at', '>=', $start)
            ->groupBy('d')
            ->get()
            ->keyBy('d');

        $smsSalesByDay = SmsOrder::selectRaw('DATE(created_at) as d, SUM(price) as a')
            ->where('created_at', '>=', $start)
            ->groupBy('d')
            ->pluck('a', 'd');

        $boostSalesByDay = BoostOrder::selectRaw('DATE(created_at) as d, SUM(charge) as a')
            ->where('created_at', '>=', $start)
            ->groupBy('d')
            ->pluck('a', 'd');

        $fundingByDay = FundingTransaction::selectRaw('DATE(approved_at) as d, SUM(amount_usd) as a')
            ->where('status', 'approved')
            ->whereNotNull('approved_at')
            ->where('approved_at', '>=', $start)
            ->groupBy('d')
            ->pluck('a', 'd');

        $series = $seriesDates->map(function ($d) use ($registrationsByDay, $logSalesByDay, $smsSalesByDay, $boostSalesByDay, $fundingByDay) {
            $logsRow = $logSalesByDay->get($d);

            $logsUsd = (float) ($logsRow->a ?? 0);
            $smsUsd = (float) ($smsSalesByDay[$d] ?? 0);
            $boostUsd = (float) ($boostSalesByDay[$d] ?? 0);

            return [
                'date' => $d,
                'registrations' => (int) ($registrationsByDay[$d] ?? 0),
                'logs_usd' => $logsUsd,
                'logs_items' => (int) ($logsRow->i ?? 0),
                'sms_usd' => $smsUsd,
                'boost_usd' => $boostUsd,
                'funding_usd' => (float) ($fundingByDay[$d] ?? 0),
                'sales_usd' => $logsUsd + $smsUsd + $boostUsd,
            ];
        })->values();

        $latestUsers = User::query()
            ->latest()
            ->paginate(10, ['id', 'name', 'email', 'account_status', 'created_at', 'last_login_at'], 'users_page');
        $latestUsers->appends($request->query());

        $funding = DB::table('funding_transactions')
            ->join('users', 'users.id', '=', 'funding_transactions.user_id')
            ->selectRaw("'funding' as type")
            ->addSelect([
                'funding_transactions.id as id',
                'funding_transactions.user_id as user_id',
                'users.name as user_name',
                'users.email as user_email',
                'funding_transactions.amount_usd as amount_usd',
                'funding_transactions.status as status',
                'funding_transactions.created_at as created_at',
            ])
            ->selectRaw('NULL as meta');

        $logs = DB::table('log_orders')
            ->join('users', 'users.id', '=', 'log_orders.user_id')
            ->selectRaw("'logs' as type")
            ->addSelect([
                'log_orders.id as id',
                'log_orders.user_id as user_id',
                'users.name as user_name',
                'users.email as user_email',
                'log_orders.total_amount as amount_usd',
                'log_orders.status as status',
                'log_orders.created_at as created_at',
            ])
            ->selectRaw("CONCAT(COALESCE(log_orders.total_items, 0), ' items') as meta");

        $sms = DB::table('sms_orders')
            ->join('users', 'users.id', '=', 'sms_orders.user_id')
            ->selectRaw("'sms' as type")
            ->addSelect([
                'sms_orders.id as id',
                'sms_orders.user_id as user_id',
                'users.name as user_name',
                'users.email as user_email',
                'sms_orders.price as amount_usd',
                'sms_orders.status as status',
                'sms_orders.created_at as created_at',
            ])
            ->selectRaw('sms_orders.phone_number as meta');

        $boost = DB::table('boost_orders')
            ->join('users', 'users.id', '=', 'boost_orders.user_id')
            ->leftJoin('boost_services', 'boost_services.id', '=', 'boost_orders.boost_service_id')
            ->selectRaw("'boost' as type")
            ->addSelect([
                'boost_orders.id as id',
                'boost_orders.user_id as user_id',
                'users.name as user_name',
                'users.email as user_email',
                'boost_orders.charge as amount_usd',
                'boost_orders.status as status',
                'boost_orders.created_at as created_at',
            ])
            ->selectRaw('boost_services.name as meta');

        $activityUnion = $funding
            ->unionAll($logs)
            ->unionAll($sms)
            ->unionAll($boost);

        if ($hasUtilityTable) {
            $utilities = DB::table('utility_transactions')
                ->join('users', 'users.id', '=', 'utility_transactions.user_id')
                ->selectRaw("'utility' as type")
                ->addSelect([
                    'utility_transactions.id as id',
                    'utility_transactions.user_id as user_id',
                    'users.name as user_name',
                    'users.email as user_email',
                    'utility_transactions.total_charged_usd as amount_usd',
                    'utility_transactions.status as status',
                    'utility_transactions.created_at as created_at',
                ])
                ->selectRaw('utility_transactions.product_name as meta');

            $activityUnion = $activityUnion->unionAll($utilities);
        }

        $latestActivity = DB::query()
            ->fromSub($activityUnion, 'a')
            ->orderByDesc('created_at')
            ->paginate(12, ['*'], 'activity_page');
        $latestActivity->appends($request->query());

        return view('admin.dashboard', compact(
            'totalUsers',
            'todayUsers',
            'newUsers7d',
            'todayLogins',
            'verifiedUsers',
            'pendingUsers',
            'blockedUsers',
            'openTickets',
            'todayTickets',
            'todayLogsCount',
            'todayLogsItems',
            'todayLogsUsd',
            'todaySmsCount',
            'todaySmsUsd',
            'todayBoostCount',
            'todayBoostUsd',
            'todayFundingCount',
            'todayFundingUsd',
            'pendingFundingCount',
            'totalRevenueUsd',
            'todaySmsGain',
            'todayBoostGain',
            'todayLogsGain',
            'todayTotalGain',
            'totalSmsGain',
            'totalBoostGain',
            'totalLogsGain',
            'totalAllTimeGain',
            'allTimeSpentUsd',
            'todaySpentUsd',
            'allTimeFundingUsd',
            'allTimeFundingCount',
            'allTimeSmsCount',
            'allTimeBoostCount',
            'allTimeLogsCount',
            'allTimeOrdersCount',
            'todayOrdersCount',
            'allTimeProfitMargin',
            'todayProfitMargin',
            'pendingOrdersCount',
            'pendingReportsCount',
            'allTimeSmsUsd',
            'allTimeBoostUsd',
            'allTimeLogsUsd',
            'series',
            'latestUsers',
            'latestActivity',
            'todayUtilityCount',
            'todayUtilityUsd',
            'allTimeUtilityCount',
            'allTimeUtilityUsd',
            'servicesTotal',
            'servicesEnabled',
            'servicesDisabled',
            'serviceStatuses',
            'ngnPerUsd',
            'activeUsers15m',
            'todayNetSpendNgn',
            'todaySuccessfulOrdersCount',
            'weekNetSpendNgn',
            'weekSuccessfulOrdersCount',
            'weekDepositsNgn',
            'weekDepositsCount',
            'allTimeNetSpendNgn',
            'allTimeDepositsNgn',
            'todayDepositsNgn',
            'boostCatalogCount',
            'allTimeSmsTotalCount',
            'allTimeBoostTotalCount',
            'buyLogsUsersToday',
            'buyLogsOpensToday',
            'buyLogsHighestDayCount',
            'buyLogsHighestDayDate',
            'buyLogsTotalOpens',
            'feedPeriod',
            'feedType',
            'feedCategory',
            'feedSearch',
            'periodLabel',
            'periodPurchasesCount',
            'periodNetSpendNgn',
            'periodDepositsCount',
            'periodDepositsNgn',
            'periodRefundsCount',
            'periodRefundsNgn',
            'dailySpendFeed'
        ));
    }
}
