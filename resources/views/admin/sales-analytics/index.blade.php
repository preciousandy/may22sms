@extends('layouts.admin')

@section('admin_content')
@push('header_title')
    Sales, Revenue &amp; Profit Analytics
@endpush

@php
    $kpis = $kpis ?? [];
    $chartSeries = $chartSeries ?? ['labels' => [], 'sales_ngn' => [], 'api_spend_ngn' => [], 'net_profit_ngn' => [], 'orders' => []];
    $serviceBreakdown = $serviceBreakdown ?? [];
    $apiMatrix = $apiMatrix ?? [];
    $lowMarginAlerts = $lowMarginAlerts ?? [];
    $pricingHistory = $pricingHistory ?? [];
@endphp

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<style>
    .sa-kpi-grid { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); gap: 1rem; }
    .sa-chart-grid { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); gap: 1.5rem; }
    .sa-split-grid { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); gap: 1.5rem; }
    @media (min-width: 640px) {
        .sa-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .sa-split-grid { grid-template-columns: 5fr 7fr; }
        .sa-report-grid { display: grid; grid-template-columns: 7fr 5fr; gap: 1.5rem; }
    }
    @media (min-width: 1280px) {
        .sa-kpi-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); }
        .sa-chart-grid { grid-template-columns: 2fr 1fr; }
    }
</style>

<div x-data="salesProfitAnalyticsApp({
        chartSeries: @js($chartSeries),
        services: @js($serviceBreakdown),
        apis: @js($apiMatrix),
        alerts: @js($lowMarginAlerts),
        ngnPerUsd: {{ (float) ($ngnPerUsd ?? 1500) }}
     })"
     x-init="initAnalytics()"
     class="space-y-7 pb-14">

    <!-- Flash Feedback -->
    @if(session('success'))
        <div class="rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-4 text-xs sm:text-sm font-black flex items-center justify-between shadow-xs">
            <div class="flex items-center gap-2.5">
                <span class="text-lg">✅</span>
                <span>{{ session('success') }}</span>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 px-5 py-4 text-xs font-bold">
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- =====================================================================
         TOP HEADER, GLOBAL DATE FILTERS & REPORT EXPORTS (Excel, CSV, PDF)
         ===================================================================== -->
    <div class="bg-white rounded-3xl p-5 sm:p-7 border border-gray-200/90 shadow-sm space-y-5">
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 pb-5 border-b border-gray-100">
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <span class="px-2.5 py-1 rounded-lg bg-teal-50 text-[#0d9488] border border-teal-200 text-[10px] font-black uppercase tracking-wider">
                        MAY22SMS Financial Intelligence
                    </span>
                    <span class="text-xs font-bold text-gray-400">
                        Active Period: <strong class="text-gray-800">{{ $periodLabel }}</strong> ({{ $daysInPeriod }} {{ Str::plural('day', $daysInPeriod) }})
                    </span>
                    <span class="text-xs font-bold text-gray-400">
                        &bull; FX Rate: <strong class="text-[#0d9488]">₦{{ number_format((float) $ngnPerUsd, 2) }} / $1</strong>
                    </span>
                </div>
                <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight mt-1.5">
                    Sales, API Spend &amp; Net Profit Control Center
                </h1>
                <p class="text-xs font-semibold text-gray-500 mt-0.5">
                    Real-time verified customer revenue, wholesale API provider expenses, individual API P&amp;L matrix, and interactive price optimization simulator.
                </p>
            </div>

            <!-- Export & Navigation Buttons -->
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="/admin/dashboard" class="px-3.5 py-2 rounded-xl border border-gray-200 bg-gray-50 hover:bg-gray-100 text-gray-700 font-bold text-xs transition flex items-center gap-1.5">
                    <span>&larr;</span> <span>Executive Overview</span>
                </a>
                <a href="{{ request()->fullUrlWithQuery(['export' => 'excel']) }}"
                   class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs shadow-xs transition flex items-center gap-1.5">
                    <span>📊</span> <span>Export Excel (.xls)</span>
                </a>
                <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"
                   class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-black text-xs shadow-xs transition flex items-center gap-1.5">
                    <span>⬇</span> <span>Export CSV</span>
                </a>
                <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" target="_blank"
                   class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-black text-xs shadow-xs transition flex items-center gap-1.5">
                    <span>🖨️</span> <span>Export PDF</span>
                </a>
            </div>
        </div>

        <!-- Global Date Range & Granularity Filter Bar -->
        <form method="GET" action="{{ route('admin.sales-analytics.index') }}" class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 text-xs">
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach([
                    'today' => 'Today',
                    'yesterday' => 'Yesterday',
                    '7d' => 'Last 7 Days',
                    '30d' => 'Last 30 Days',
                    'this_month' => 'This Month',
                    'last_month' => 'Last Month',
                    'all' => 'All Time',
                ] as $pKey => $pLabel)
                    <a href="{{ route('admin.sales-analytics.index', ['period' => $pKey, 'granularity' => $granularity]) }}"
                       class="px-3 py-2 rounded-xl font-black text-xs transition {{ $period === $pKey ? 'bg-[#0d9488] text-white shadow-xs' : 'bg-gray-100 hover:bg-gray-200 text-gray-700' }}">
                        {{ $pLabel }}
                    </a>
                @endforeach
            </div>

            <div class="flex flex-wrap items-end gap-2.5">
                <input type="hidden" name="period" value="custom">
                <div>
                    <label class="block text-[10px] font-black uppercase text-gray-400 mb-1">From Date</label>
                    <input type="date" name="date_from" value="{{ $dateFrom }}" class="rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold text-gray-800 bg-white">
                </div>
                <div>
                    <label class="block text-[10px] font-black uppercase text-gray-400 mb-1">To Date</label>
                    <input type="date" name="date_to" value="{{ $dateTo }}" class="rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold text-gray-800 bg-white">
                </div>
                <div>
                    <label class="block text-[10px] font-black uppercase text-gray-400 mb-1">Trend Grouping</label>
                    <select name="granularity" class="rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold text-gray-800 bg-white">
                        <option value="daily" {{ $granularity === 'daily' ? 'selected' : '' }}>Daily Trend</option>
                        <option value="weekly" {{ $granularity === 'weekly' ? 'selected' : '' }}>Weekly Trend</option>
                        <option value="monthly" {{ $granularity === 'monthly' ? 'selected' : '' }}>Monthly Trend</option>
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 hover:bg-gray-800 text-white font-black text-xs transition cursor-pointer">
                    Apply Filter
                </button>
            </div>
        </form>
    </div>

    <!-- =====================================================================
         SECTION 1: LOW-MARGIN & LOSS-MAKING API ALERTS BANNER
         ===================================================================== -->
    @if(count($lowMarginAlerts) > 0)
        <div class="rounded-3xl border-2 border-amber-300/90 bg-gradient-to-r from-amber-50 via-orange-50/70 to-rose-50/60 p-5 sm:p-6 shadow-xs">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="flex items-start gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-amber-500 text-white flex items-center justify-center text-xl font-black shrink-0 shadow-sm">
                        ⚠️
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-rose-600 text-white">
                                Margin Protection Alert
                            </span>
                            <h3 class="text-sm sm:text-base font-black text-gray-900">
                                {{ count($lowMarginAlerts) }} MAY22SMS {{ Str::plural('service', count($lowMarginAlerts)) }} currently require pricing or status attention
                            </h3>
                        </div>
                        <p class="text-xs font-semibold text-gray-600 mt-1">
                            Click any flagged API below to load it directly into the <strong>Predictive Sales &amp; Profit Simulator</strong> or filter the P&amp;L Matrix to review and adjust selling prices.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="button"
                            @click="matrixFilter = 'losing'; document.getElementById('api-profit-matrix').scrollIntoView({behavior: 'smooth'})"
                            class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-black text-xs shadow-sm transition cursor-pointer">
                        🔍 View Affected APIs ({{ count($lowMarginAlerts) }})
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 mt-4 pt-4 border-t border-amber-200/70">
                @foreach(array_slice($lowMarginAlerts, 0, 6) as $alert)
                    <div class="bg-white/95 rounded-2xl p-3.5 border border-amber-200 flex items-center justify-between gap-3 shadow-2xs">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase {{ $alert['severity'] === 'loss' ? 'bg-rose-100 text-rose-800' : ($alert['severity'] === 'zero' ? 'bg-amber-100 text-amber-900' : 'bg-orange-100 text-orange-800') }}">
                                    {{ $alert['status'] }} ({{ $alert['margin_percent'] }}%)
                                </span>
                                <span class="text-[10px] font-bold text-gray-400">{{ $alert['provider'] }}</span>
                            </div>
                            <div class="font-black text-xs text-gray-900 truncate mt-1" title="{{ $alert['name'] }}">{{ $alert['name'] }}</div>
                            <div class="text-[11px] font-semibold text-gray-500 mt-0.5">
                                Cost: ₦{{ number_format($alert['unit_cost_ngn'], 2) }} &rarr; Sell: ₦{{ number_format($alert['unit_sell_ngn'], 2) }}
                            </div>
                        </div>
                        <button type="button"
                                @click="loadApiIntoSimulator('{{ $alert['api_id'] }}')"
                                class="px-3 py-1.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-[11px] shrink-0 transition cursor-pointer">
                            ⚡ Fix Price
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @else
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 px-5 py-3.5 flex items-center justify-between text-xs">
            <div class="flex items-center gap-2.5 font-bold text-emerald-900">
                <span class="text-base">🛡️</span>
                <span><strong>All Active APIs Are Profitable:</strong> Every active MAY22SMS service is currently operating above the minimum positive profit margin threshold.</span>
            </div>
            <span class="px-2.5 py-0.5 rounded-full bg-emerald-200/80 text-emerald-900 font-black text-[10px] uppercase">Healthy Margins</span>
        </div>
    @endif

    <!-- =====================================================================
         SECTION 2: FIVE EXECUTIVE FINANCIAL SUMMARY KPI CARDS
         ===================================================================== -->
    <div class="sa-kpi-grid">
        <!-- Card 1: Total Sales -->
        <div class="bg-white rounded-3xl p-5 border border-gray-200/90 border-t-4 border-t-blue-600 shadow-xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-blue-600">1. Total Sales</span>
                    <span class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-black text-sm">₦</span>
                </div>
                <div class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight mt-2">
                    ₦{{ number_format((float) ($kpis['total_sales_ngn'] ?? 0), 2) }}
                </div>
                <div class="text-[11px] font-bold text-gray-400 mt-0.5">
                    ${{ number_format((float) ($kpis['total_sales_usd'] ?? 0), 2) }} USD equivalent
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 space-y-1 text-[11px]">
                <div class="flex items-center justify-between font-bold text-gray-600">
                    <span>Completed Orders:</span>
                    <span class="font-black text-gray-900">{{ number_format((int) ($kpis['total_completed_orders'] ?? 0)) }}</span>
                </div>
                <div class="flex items-center justify-between text-gray-400 font-semibold" title="Wallet funding deposits are tracked separately from service revenue">
                    <span>Wallet Deposits (Sep.):</span>
                    <span class="text-blue-600 font-bold">₦{{ number_format((float) ($kpis['wallet_deposits_ngn'] ?? 0), 0) }}</span>
                </div>
            </div>
        </div>

        <!-- Card 2: API Spend (Cost) -->
        <div class="bg-white rounded-3xl p-5 border border-gray-200/90 border-t-4 border-t-purple-600 shadow-xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-purple-600">2. API Spend (Cost)</span>
                    <span class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-black text-sm">⚡</span>
                </div>
                <div class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight mt-2">
                    ₦{{ number_format((float) ($kpis['api_spend_ngn'] ?? 0), 2) }}
                </div>
                <div class="text-[11px] font-bold text-gray-400 mt-0.5">
                    ${{ number_format((float) ($kpis['api_spend_usd'] ?? 0), 2) }} wholesale provider cost
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 space-y-1 text-[11px]">
                <div class="flex items-center justify-between font-bold text-gray-600">
                    <span>Cost-to-Sales Ratio:</span>
                    <span class="px-2 py-0.2 rounded bg-purple-50 text-purple-700 font-black">{{ number_format((float) ($kpis['api_spend_ratio_percent'] ?? 0), 1) }}%</span>
                </div>
                <div class="text-[10px] text-gray-400 font-semibold">
                    Verified wholesale expense for completed orders
                </div>
            </div>
        </div>

        <!-- Card 3: Net Profit -->
        <div class="bg-white rounded-3xl p-5 border border-gray-200/90 border-t-4 border-t-emerald-500 shadow-xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-emerald-600">3. Net Profit</span>
                    <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-black text-sm">💹</span>
                </div>
                <div class="text-2xl sm:text-3xl font-black {{ ($kpis['net_profit_ngn'] ?? 0) >= 0 ? 'text-emerald-600' : 'text-rose-600' }} tracking-tight mt-2">
                    {{ ($kpis['net_profit_ngn'] ?? 0) >= 0 ? '+' : '' }}₦{{ number_format((float) ($kpis['net_profit_ngn'] ?? 0), 2) }}
                </div>
                <div class="text-[11px] font-bold text-gray-400 mt-0.5">
                    ${{ number_format((float) ($kpis['net_profit_usd'] ?? 0), 2) }} net earnings
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 space-y-1 text-[11px]">
                <div class="flex items-center justify-between font-bold text-gray-600">
                    <span>Net Profit Margin:</span>
                    <span class="px-2 py-0.5 rounded-full {{ ($kpis['profit_margin_percent'] ?? 0) >= 10 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }} font-black">
                        {{ number_format((float) ($kpis['profit_margin_percent'] ?? 0), 2) }}%
                    </span>
                </div>
                <div class="text-[10px] text-gray-400 font-semibold">
                    Total Sales &minus; API Spend &minus; Expenses
                </div>
            </div>
        </div>

        <!-- Card 4: Predicted Profit (30-Day Estimate) -->
        <div class="bg-white rounded-3xl p-5 border border-gray-200/90 border-t-4 border-t-amber-500 shadow-xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-amber-600">4. Predicted Profit</span>
                    <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase bg-amber-100 text-amber-900">30d Estimate</span>
                </div>
                <div class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight mt-2">
                    ₦{{ number_format((float) ($kpis['projected_30d_profit_ngn'] ?? 0), 2) }}
                </div>
                <div class="text-[11px] font-bold text-amber-700 mt-0.5">
                    +₦{{ number_format((float) ($kpis['potential_profit_improvement_ngn'] ?? 0), 2) }} optimization upside
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 space-y-1 text-[11px]">
                <div class="flex items-center justify-between text-gray-600 font-semibold">
                    <span>Est. 30d Sales:</span>
                    <span class="font-black text-gray-900">₦{{ number_format((float) ($kpis['projected_30d_sales_ngn'] ?? 0), 0) }}</span>
                </div>
                <div class="flex items-center justify-between text-gray-500 font-semibold">
                    <span>Est. 30d API Cost:</span>
                    <span class="font-bold text-gray-700">₦{{ number_format((float) ($kpis['projected_30d_api_spend_ngn'] ?? 0), 0) }}</span>
                </div>
            </div>
        </div>

        <!-- Card 5: Refunded / Excluded Transactions -->
        <div class="bg-white rounded-3xl p-5 border border-gray-200/90 border-t-4 border-t-rose-500 shadow-xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase tracking-wider text-rose-600">5. Refunded / Excluded</span>
                    <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center font-black text-sm">↩</span>
                </div>
                <div class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight mt-2">
                    ₦{{ number_format((float) ($kpis['refunded_ngn'] ?? 0), 2) }}
                </div>
                <div class="text-[11px] font-bold text-rose-600 mt-0.5">
                    {{ number_format((int) ($kpis['refunded_count'] ?? 0)) }} refunded orders (excluded)
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 space-y-1 text-[11px]">
                <div class="flex items-center justify-between text-gray-600 font-semibold">
                    <span>Failed Excluded:</span>
                    <span class="font-bold text-gray-800">{{ number_format((int) ($kpis['failed_count'] ?? 0)) }} (₦{{ number_format((float) ($kpis['failed_ngn'] ?? 0), 0) }})</span>
                </div>
                <div class="flex items-center justify-between text-gray-500 font-semibold">
                    <span>Pending Excluded:</span>
                    <span class="font-bold text-gray-700">{{ number_format((int) ($kpis['pending_count'] ?? 0)) }} (₦{{ number_format((float) ($kpis['pending_ngn'] ?? 0), 0) }})</span>
                </div>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         SECTION 3: SALES VS API SPEND & PROFIT CHART + REVENUE SHARE DONUT
         ===================================================================== -->
    <div class="sa-chart-grid">
        <!-- Left (2 Cols): Interactive Sales vs API Spend & Profit Chart -->
        <div class="bg-white rounded-3xl p-5 sm:p-7 border border-gray-200/90 shadow-sm flex flex-col justify-between">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-gray-100">
                <div>
                    <h2 class="text-base sm:text-lg font-black text-gray-900 tracking-tight">
                        Sales vs. API Spend &amp; Net Profit Analytics
                    </h2>
                    <p class="text-xs font-semibold text-gray-500 mt-0.5">
                        Compare customer revenue against wholesale API provider costs and net profit across {{ strtolower($periodLabel) }}
                    </p>
                </div>

                <!-- Chart Mode Switcher: Grouped Bar, Area Trend, Stacked, Profit/Loss -->
                <div class="inline-flex items-center gap-1 bg-gray-100 p-1 rounded-xl text-[11px] font-black self-start sm:self-auto">
                    <button type="button" @click="switchMainChartMode('grouped_bar')"
                            :class="mainChartMode === 'grouped_bar' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                            class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">
                        Grouped Bar
                    </button>
                    <button type="button" @click="switchMainChartMode('area_trend')"
                            :class="mainChartMode === 'area_trend' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                            class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">
                        Area Trend
                    </button>
                    <button type="button" @click="switchMainChartMode('stacked')"
                            :class="mainChartMode === 'stacked' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                            class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">
                        Stacked
                    </button>
                    <button type="button" @click="switchMainChartMode('profit_loss')"
                            :class="mainChartMode === 'profit_loss' ? 'bg-white text-emerald-700 shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                            class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">
                        Profit / Loss
                    </button>
                </div>
            </div>

            <!-- Legend Pills -->
            <div class="flex flex-wrap items-center gap-4 my-3 text-xs font-bold">
                <span class="inline-flex items-center gap-1.5 text-blue-600">
                    <span class="w-3 h-3 rounded-sm bg-blue-600 inline-block"></span>
                    <span>Sales to Users (₦{{ number_format((float) ($kpis['total_sales_ngn'] ?? 0), 2) }})</span>
                </span>
                <span class="inline-flex items-center gap-1.5 text-purple-600">
                    <span class="w-3 h-3 rounded-sm bg-purple-600 inline-block"></span>
                    <span>API Spend (₦{{ number_format((float) ($kpis['api_spend_ngn'] ?? 0), 2) }})</span>
                </span>
                <span class="inline-flex items-center gap-1.5 text-emerald-600">
                    <span class="w-3 h-3 rounded-sm bg-emerald-500 inline-block"></span>
                    <span>Net Profit (₦{{ number_format((float) ($kpis['net_profit_ngn'] ?? 0), 2) }})</span>
                </span>
            </div>

            <div class="relative h-80 w-full">
                <canvas id="salesVsSpendChartCanvas"></canvas>
            </div>
        </div>

        <!-- Right (1 Col): Revenue Share by Service Donut Chart -->
        <div class="bg-white rounded-3xl p-5 sm:p-7 border border-gray-200/90 shadow-sm flex flex-col justify-between">
            <div class="pb-4 border-b border-gray-100">
                <h2 class="text-base sm:text-lg font-black text-gray-900 tracking-tight">
                    Revenue Share by Service
                </h2>
                <p class="text-xs font-semibold text-gray-500 mt-0.5">
                    Click any service slice or row below to inspect its APIs &amp; transactions
                </p>
            </div>

            <div class="relative h-52 w-full my-3 flex items-center justify-center">
                <canvas id="revenueShareDonutCanvas"></canvas>
            </div>

            <!-- Interactive Service Breakdown List -->
            <div class="space-y-2 max-h-64 overflow-y-auto pr-1">
                @foreach($serviceBreakdown as $svc)
                    <div @click="filterByServiceKey('{{ $svc['key'] }}')"
                         class="p-2.5 rounded-2xl border border-gray-100 hover:border-teal-400 hover:bg-teal-50/20 transition cursor-pointer flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="w-3 h-3 rounded-full shrink-0" style="background: {{ $svc['color'] }};"></span>
                            <div class="min-w-0">
                                <div class="font-black text-gray-900 truncate">{{ $svc['name'] }}</div>
                                <div class="text-[10px] font-semibold text-gray-400">
                                    {{ number_format($svc['orders']) }} orders &bull; Cost: ₦{{ number_format($svc['api_cost_ngn'], 0) }}
                                </div>
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="font-black text-gray-900">₦{{ number_format($svc['sales_ngn'], 2) }}</div>
                            <div class="text-[10px] font-black text-emerald-600">
                                {{ $svc['share_percent'] }}% &bull; +₦{{ number_format($svc['net_profit_ngn'], 0) }} profit
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- =====================================================================
         SECTION 4: PREDICTIVE SALES & INTERACTIVE PROFIT SIMULATOR
         ===================================================================== -->
    <div id="profit-simulator-section" class="bg-white rounded-3xl p-6 sm:p-8 border-2 border-teal-500/30 shadow-sm space-y-6">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 pb-4 border-b border-gray-100">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-teal-100 text-teal-900">
                        Interactive Pricing Engine
                    </span>
                    <span class="text-xs font-bold text-gray-400">Preserves historical transaction records &amp; provider costs</span>
                </div>
                <h2 class="text-lg sm:text-xl font-black text-gray-900 mt-1">
                    🎛️ Predictive Sales &amp; Interactive Profit Simulator
                </h2>
                <p class="text-xs font-semibold text-gray-500 mt-0.5">
                    Select any MAY22SMS API or service, test a new target profit percentage or selling price, compare monthly projected earnings, and launch the new price to the database with full audit logging.
                </p>
            </div>
        </div>

        <div class="sa-split-grid items-start">
            <!-- Left Col: Service Selector & Target Inputs -->
            <div class="space-y-4 bg-slate-50/80 p-5 rounded-2xl border border-slate-200/80 min-w-0">
                <div>
                    <label class="block text-xs font-black uppercase text-gray-600 mb-1.5">1. Select API or Service to Simulate</label>
                    <select x-model="sim.selectedApiId" @change="onSimulatorApiSelect()"
                            class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-xs font-black text-gray-900 bg-white">
                        <template x-for="api in apis" :key="api.id">
                            <option :value="api.id" x-text="api.name + ' (' + api.provider + ' • Margin: ' + api.margin_percent + '%)'"></option>
                        </template>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="bg-white p-3.5 rounded-xl border border-gray-200">
                        <span class="text-[10px] font-black uppercase text-gray-400 block">Actual Provider Cost</span>
                        <span class="text-base font-black text-purple-700 mt-0.5 block" x-text="'₦' + formatMoney(sim.unitCostNgn)"></span>
                        <span class="text-[10px] font-semibold text-gray-400">Per transaction / unit</span>
                    </div>
                    <div class="bg-white p-3.5 rounded-xl border border-gray-200">
                        <span class="text-[10px] font-black uppercase text-gray-400 block">Current Selling Price</span>
                        <span class="text-base font-black text-blue-700 mt-0.5 block" x-text="'₦' + formatMoney(sim.currentSellNgn)"></span>
                        <span class="text-[10px] font-semibold text-gray-400" x-text="'Profit: ₦' + formatMoney(sim.currentSellNgn - sim.unitCostNgn)"></span>
                    </div>
                </div>

                <!-- Target Profit Markup % Slider & Input -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-xs font-black uppercase text-gray-600">2. Target Markup Over Cost (%)</label>
                        <span class="px-2 py-0.5 rounded bg-teal-100 text-teal-900 font-black text-xs" x-text="sim.targetMarkupPercent + '%'"></span>
                    </div>
                    <input type="range" min="0" max="150" step="1" x-model.number="sim.targetMarkupPercent" @input="recalcFromMarkup()"
                           class="w-full accent-[#0d9488] cursor-pointer">
                    <div class="flex justify-between text-[10px] font-bold text-gray-400 mt-0.5">
                        <span>0% (Zero Margin)</span>
                        <span>15%</span>
                        <span>30%</span>
                        <span>50%</span>
                        <span>100%+</span>
                    </div>
                </div>

                <!-- Or Direct Proposed Selling Price Input (₦) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">3. Proposed Selling Price (₦)</label>
                        <input type="number" step="0.01" min="0" x-model.number="sim.proposedSellNgn" @input="recalcFromProposedPrice()"
                               class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm font-black text-gray-900 bg-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Est. Monthly Orders</label>
                        <input type="number" step="1" min="1" x-model.number="sim.monthlyOrdersEst"
                               class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm font-black text-gray-900 bg-white">
                    </div>
                </div>
            </div>

            <!-- Right Col: Side-by-Side Comparison & "Launch This Price to Database" -->
            <div class="space-y-5 min-w-0">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <!-- Current Profit Card -->
                    <div class="rounded-2xl border border-gray-200 p-4 bg-white">
                        <span class="text-[10px] font-black uppercase text-gray-400 block">Current Unit Profit</span>
                        <div class="text-xl font-black mt-1"
                             :class="(sim.currentSellNgn - sim.unitCostNgn) > 0 ? 'text-gray-900' : 'text-rose-600'"
                             x-text="'₦' + formatMoney(sim.currentSellNgn - sim.unitCostNgn)"></div>
                        <div class="text-[11px] font-bold text-gray-500 mt-1">
                            Gross Margin: <strong x-text="currentGrossMargin() + '%'"></strong>
                        </div>
                        <div class="text-[11px] font-semibold text-gray-400 mt-1">
                            Monthly Profit: <strong x-text="'₦' + formatMoney((sim.currentSellNgn - sim.unitCostNgn) * sim.monthlyOrdersEst)"></strong>
                        </div>
                    </div>

                    <!-- Proposed Profit Card -->
                    <div class="rounded-2xl border-2 border-teal-500 p-4 bg-teal-50/30">
                        <span class="text-[10px] font-black uppercase text-[#0d9488] block">Proposed Unit Profit</span>
                        <div class="text-xl font-black mt-1"
                             :class="proposedUnitProfit() >= 0 ? 'text-emerald-700' : 'text-rose-600'"
                             x-text="(proposedUnitProfit() >= 0 ? '+' : '') + '₦' + formatMoney(proposedUnitProfit())"></div>
                        <div class="text-[11px] font-bold text-teal-900 mt-1">
                            New Gross Margin: <strong x-text="proposedGrossMargin() + '%'"></strong>
                        </div>
                        <div class="text-[11px] font-semibold text-teal-800 mt-1">
                            Est. Monthly Profit: <strong x-text="'₦' + formatMoney(proposedMonthlyProfit())"></strong>
                        </div>
                    </div>

                    <!-- Monthly Projected Difference -->
                    <div class="rounded-2xl border border-emerald-200 p-4 bg-emerald-50/50">
                        <span class="text-[10px] font-black uppercase text-emerald-700 block">30-Day Profit Impact</span>
                        <div class="text-xl font-black mt-1"
                             :class="monthlyProfitDiff() >= 0 ? 'text-emerald-700' : 'text-rose-600'"
                             x-text="(monthlyProfitDiff() >= 0 ? '+' : '') + '₦' + formatMoney(monthlyProfitDiff())"></div>
                        <div class="text-[11px] font-bold text-emerald-800 mt-1">
                            Projected Monthly Difference
                        </div>
                        <div class="text-[10px] font-semibold text-gray-500 mt-1">
                            Based on <span x-text="sim.monthlyOrdersEst"></span> orders/mo
                        </div>
                    </div>
                </div>

                <!-- Summary Comparison Table -->
                <div class="rounded-2xl border border-gray-200 overflow-hidden text-xs">
                    <table class="min-w-full divide-y divide-gray-100">
                        <thead class="bg-gray-50 text-[10px] font-black uppercase text-gray-500">
                            <tr>
                                <th class="text-left px-4 py-2.5">Metric</th>
                                <th class="text-left px-4 py-2.5">Current Configuration</th>
                                <th class="text-left px-4 py-2.5">Proposed Simulation</th>
                                <th class="text-left px-4 py-2.5">Net Change</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-semibold">
                            <tr>
                                <td class="px-4 py-2.5 text-gray-600">API Provider Cost (Wholesale)</td>
                                <td class="px-4 py-2.5 font-bold text-gray-900" x-text="'₦' + formatMoney(sim.unitCostNgn)"></td>
                                <td class="px-4 py-2.5 font-bold text-gray-900" x-text="'₦' + formatMoney(sim.unitCostNgn) + ' (Unchanged)'"></td>
                                <td class="px-4 py-2.5 text-gray-400">₦0.00</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-2.5 text-gray-600">Customer Selling Price</td>
                                <td class="px-4 py-2.5 font-bold text-gray-900" x-text="'₦' + formatMoney(sim.currentSellNgn)"></td>
                                <td class="px-4 py-2.5 font-black text-blue-600" x-text="'₦' + formatMoney(sim.proposedSellNgn)"></td>
                                <td class="px-4 py-2.5 font-black"
                                    :class="(sim.proposedSellNgn - sim.currentSellNgn) >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                                    x-text="((sim.proposedSellNgn - sim.currentSellNgn) >= 0 ? '+' : '') + '₦' + formatMoney(sim.proposedSellNgn - sim.currentSellNgn)"></td>
                            </tr>
                            <tr>
                                <td class="px-4 py-2.5 text-gray-600">Projected 30-Day Net Profit</td>
                                <td class="px-4 py-2.5 font-bold text-gray-900" x-text="'₦' + formatMoney((sim.currentSellNgn - sim.unitCostNgn) * sim.monthlyOrdersEst)"></td>
                                <td class="px-4 py-2.5 font-black text-emerald-600" x-text="'₦' + formatMoney(proposedMonthlyProfit())"></td>
                                <td class="px-4 py-2.5 font-black"
                                    :class="monthlyProfitDiff() >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                                    x-text="(monthlyProfitDiff() >= 0 ? '+' : '') + '₦' + formatMoney(monthlyProfitDiff()) + ' / mo'"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Launch This Price to Database Action Bar -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-1">
                    <div class="text-[11px] font-semibold text-gray-500">
                        Target Config: <strong class="text-gray-800" x-text="sim.activeApi ? sim.activeApi.current_markup_display : ''"></strong>
                    </div>
                    <button type="button"
                            @click="showLaunchConfirmModal = true"
                            class="px-6 py-3 rounded-2xl bg-gradient-to-r from-[#0d9488] to-emerald-600 hover:from-teal-700 hover:to-emerald-700 text-white font-black text-xs sm:text-sm shadow-lg shadow-teal-900/20 transition cursor-pointer flex items-center justify-center gap-2">
                        <span>🚀</span>
                        <span>Launch This Price to Database</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         SECTION 5: INDIVIDUAL API PROFIT & LOSS CONTROL MATRIX
         ===================================================================== -->
    <div id="api-profit-matrix" class="bg-white rounded-3xl border border-gray-200/90 shadow-sm overflow-hidden">
        <div class="p-5 sm:p-7 border-b border-gray-100 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-base sm:text-lg font-black text-gray-900 tracking-tight">
                        Individual API Profit &amp; Loss Control Matrix
                    </h2>
                    <p class="text-xs font-semibold text-gray-500 mt-0.5">
                        Granular profitability of every API integration, service provider, and active catalog product for {{ strtolower($periodLabel) }}
                    </p>
                </div>

                <!-- Search & Sort Controls -->
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <input type="text" x-model="matrixSearch" @input="matrixPage = 1" placeholder="Search API, service, provider..."
                           class="rounded-xl border border-gray-200 px-3.5 py-2 text-xs font-semibold text-gray-800 bg-white w-52">

                    <select x-model="matrixSort" @change="matrixPage = 1" class="rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold text-gray-800 bg-white">
                        <option value="profit_desc">Sort: Highest Profit</option>
                        <option value="profit_asc">Sort: Lowest Profit</option>
                        <option value="sales_desc">Sort: Highest Sales</option>
                        <option value="orders_desc">Sort: Most Orders</option>
                        <option value="margin_asc">Sort: Lowest Margin %</option>
                    </select>
                </div>
            </div>

            <!-- Category & Health Filter Pills -->
            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                @foreach([
                    'all' => 'All APIs',
                    'profitable' => '✅ Profitable',
                    'losing' => '⚠️ Losing / Low Margin',
                    'numbers' => '📱 Numbers (SMS)',
                    'boosting' => '🚀 Boosting (SMM)',
                    'data_bills' => '⚡ Data & Bills (VTU)',
                    'marketplace' => '📦 Marketplace (Logs)',
                    'other' => '🪙 Other Services',
                ] as $fKey => $fLabel)
                    <button type="button"
                            @click="matrixFilter = '{{ $fKey }}'; matrixPage = 1"
                            :class="matrixFilter === '{{ $fKey }}' ? 'bg-gray-900 text-white shadow-xs' : 'bg-gray-100 hover:bg-gray-200 text-gray-700'"
                            class="px-3 py-1.5 rounded-xl font-black text-[11px] transition cursor-pointer">
                        {{ $fLabel }}
                    </button>
                @endforeach
            </div>
        </div>

        <!-- 10-Column API P&L Table -->
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-gray-50 border-b border-gray-200 text-[10px] font-black uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="text-left px-5 py-3.5">1. Service / API Name</th>
                        <th class="text-left px-4 py-3.5">2. Provider</th>
                        <th class="text-left px-4 py-3.5">3. Health Status</th>
                        <th class="text-right px-4 py-3.5">4. Total Orders</th>
                        <th class="text-right px-4 py-3.5">5. Sold to Users</th>
                        <th class="text-right px-4 py-3.5">6. API Cost</th>
                        <th class="text-right px-4 py-3.5">7. Net Profit / Loss</th>
                        <th class="text-right px-4 py-3.5">8. Profit Margin</th>
                        <th class="text-left px-4 py-3.5">9. Current Markup / Selling Price</th>
                        <th class="text-right px-5 py-3.5">10. Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-for="row in paginatedMatrixRows()" :key="row.id">
                        <tr class="hover:bg-slate-50/80 transition">
                            <!-- 1. Service / API Name -->
                            <td class="px-5 py-3.5">
                                <div class="font-black text-gray-900" x-text="row.name"></div>
                                <div class="text-[10px] font-bold text-gray-400 uppercase" x-text="row.category_label"></div>
                            </td>

                            <!-- 2. Provider -->
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-lg bg-gray-100 text-gray-800 font-extrabold text-[11px]" x-text="row.provider"></span>
                            </td>

                            <!-- 3. Health Status -->
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full border text-[10px] font-black uppercase tracking-wider"
                                      :class="row.badge"
                                      x-text="row.status"></span>
                            </td>

                            <!-- 4. Total Orders -->
                            <td class="px-4 py-3.5 text-right whitespace-nowrap font-black text-gray-900" x-text="Number(row.orders).toLocaleString()"></td>

                            <!-- 5. Sold to Users -->
                            <td class="px-4 py-3.5 text-right whitespace-nowrap font-black text-blue-600" x-text="'₦' + formatMoney(row.sold_ngn)"></td>

                            <!-- 6. API Cost -->
                            <td class="px-4 py-3.5 text-right whitespace-nowrap font-bold text-purple-700" x-text="'₦' + formatMoney(row.cost_ngn)"></td>

                            <!-- 7. Net Profit / Loss -->
                            <td class="px-4 py-3.5 text-right whitespace-nowrap font-black"
                                :class="row.profit_ngn > 0 ? 'text-emerald-600' : (row.profit_ngn < 0 ? 'text-rose-600' : 'text-amber-600')"
                                x-text="(row.profit_ngn > 0 ? '+' : '') + '₦' + formatMoney(row.profit_ngn)"></td>

                            <!-- 8. Profit Margin -->
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <span class="font-black"
                                      :class="row.margin_percent >= 10 ? 'text-emerald-700' : (row.margin_percent > 0 ? 'text-orange-600' : 'text-rose-600')"
                                      x-text="row.margin_percent + '%'"></span>
                            </td>

                            <!-- 9. Current Markup / Selling Price -->
                            <td class="px-4 py-3.5 whitespace-nowrap font-semibold text-gray-700" x-text="row.current_markup_display"></td>

                            <!-- 10. Actions -->
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                            @click="loadApiIntoSimulator(row.id)"
                                            class="px-3 py-1.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-[#0d9488] border border-teal-200 font-black text-[11px] transition cursor-pointer">
                                        ⚡ Simulate / Price
                                    </button>
                                    <a :href="row.admin_url"
                                       class="px-2.5 py-1.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-[11px] transition">
                                        Config &rarr;
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- 20-Per-Page Matrix Pagination Bar -->
        <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/70 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
            <div class="font-bold text-gray-600">
                Showing
                <strong class="text-gray-900" x-text="filteredMatrixRows().length === 0 ? 0 : ((matrixPage - 1) * matrixPerPage) + 1"></strong>
                to
                <strong class="text-gray-900" x-text="Math.min(matrixPage * matrixPerPage, filteredMatrixRows().length)"></strong>
                of
                <strong class="text-gray-900" x-text="filteredMatrixRows().length"></strong>
                APIs <span class="text-gray-400">(20 per page)</span>
            </div>

            <div class="flex items-center gap-1.5" x-show="matrixTotalPages() > 1">
                <button type="button"
                        @click="if (matrixPage > 1) matrixPage--"
                        :disabled="matrixPage <= 1"
                        class="px-3 py-1.5 rounded-lg border border-gray-200 bg-white hover:bg-gray-100 disabled:opacity-40 font-black text-gray-700 cursor-pointer">
                    &laquo; Prev
                </button>
                <template x-for="p in matrixTotalPages()" :key="p">
                    <button type="button"
                            @click="matrixPage = p"
                            :class="matrixPage === p ? 'bg-[#0d9488] text-white border-[#0d9488]' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-100'"
                            class="px-3 py-1.5 rounded-lg border font-black cursor-pointer"
                            x-text="p"></button>
                </template>
                <button type="button"
                        @click="if (matrixPage < matrixTotalPages()) matrixPage++"
                        :disabled="matrixPage >= matrixTotalPages()"
                        class="px-3 py-1.5 rounded-lg border border-gray-200 bg-white hover:bg-gray-100 disabled:opacity-40 font-black text-gray-700 cursor-pointer">
                    Next &raquo;
                </button>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         SECTION 6: SERVICE PROFITABILITY REPORTS & PRICING CHANGE AUDIT LOGS
         ===================================================================== -->
    <div class="sa-report-grid space-y-6 lg:space-y-0">
        <!-- Left Col: Detailed Service Profitability Report Table -->
        <div class="bg-white rounded-3xl border border-gray-200/90 shadow-sm overflow-hidden min-w-0">
            <div class="p-5 sm:p-6 border-b border-gray-100 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-gray-900">Detailed Service Profitability Reports</h3>
                    <p class="text-xs font-semibold text-gray-500 mt-0.5">Complete vertical breakdown including refunds, failed exclusions, and average order value</p>
                </div>
                <a href="/admin/orders" class="text-xs font-black text-[#0d9488] hover:underline">Drill Down Orders &rarr;</a>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[10px] font-black uppercase text-gray-500">
                        <tr>
                            <th class="text-left px-4 py-3">Service Vertical</th>
                            <th class="text-right px-3 py-3">Orders</th>
                            <th class="text-right px-3 py-3">Total Sales</th>
                            <th class="text-right px-3 py-3">Provider Cost</th>
                            <th class="text-right px-3 py-3">Net Profit</th>
                            <th class="text-right px-3 py-3">Margin</th>
                            <th class="text-right px-3 py-3">Refunds</th>
                            <th class="text-right px-4 py-3">Avg Order</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($serviceBreakdown as $s)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3">
                                    <div class="font-black text-gray-900">{{ $s['name'] }}</div>
                                    <div class="text-[10px] font-semibold text-gray-400">{{ $s['provider'] }}</div>
                                </td>
                                <td class="px-3 py-3 text-right font-black text-gray-900">{{ number_format($s['orders']) }}</td>
                                <td class="px-3 py-3 text-right font-black text-blue-600">₦{{ number_format($s['sales_ngn'], 2) }}</td>
                                <td class="px-3 py-3 text-right font-bold text-purple-700">₦{{ number_format($s['api_cost_ngn'], 2) }}</td>
                                <td class="px-3 py-3 text-right font-black text-emerald-600">+₦{{ number_format($s['net_profit_ngn'], 2) }}</td>
                                <td class="px-3 py-3 text-right font-black text-gray-800">{{ $s['margin_percent'] }}%</td>
                                <td class="px-3 py-3 text-right font-semibold text-rose-600">
                                    ₦{{ number_format($s['refund_ngn'], 0) }} ({{ $s['refund_count'] }})
                                </td>
                                <td class="px-4 py-3 text-right font-bold text-gray-700">₦{{ number_format($s['avg_order_ngn'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Right Col: Pricing Change Audit Log History -->
        <div class="bg-white rounded-3xl border border-gray-200/90 shadow-sm overflow-hidden flex flex-col min-w-0">
            <div class="p-5 sm:p-6 border-b border-gray-100">
                <h3 class="text-base font-black text-gray-900">📜 Pricing &amp; Markup Change Audit Trail</h3>
                <p class="text-xs font-semibold text-gray-500 mt-0.5">Permanent log of administrator price &amp; markup updates</p>
            </div>

            <div class="divide-y divide-gray-100 max-h-96 overflow-y-auto flex-1">
                @forelse($pricingHistory as $log)
                    <div class="p-4 text-xs space-y-1 hover:bg-slate-50/70">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-gray-900">{{ $log['service'] ?? 'Service Pricing' }}</span>
                            <span class="text-[10px] font-mono text-gray-400">{{ $log['created_at'] ?? '' }}</span>
                        </div>
                        <div class="text-[11px] font-bold">
                            <span class="text-rose-600 line-through">{{ $log['old_price'] ?? '' }}</span>
                            <span class="mx-1 text-gray-400">&rarr;</span>
                            <span class="text-emerald-700 font-black">{{ $log['new_price'] ?? '' }}</span>
                        </div>
                        <div class="text-[11px] text-gray-500 flex items-center justify-between">
                            <span>By: <strong>{{ $log['admin_name'] ?? 'Admin' }}</strong> (ID: {{ $log['admin_id'] ?? '1' }})</span>
                            <span class="italic truncate max-w-[200px]" title="{{ $log['reason'] ?? '' }}">{{ $log['reason'] ?? '' }}</span>
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-xs font-bold text-gray-400">
                        No pricing modifications logged yet. Use the Predictive Profit Simulator above to test and launch price updates.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- =====================================================================
         CONFIRMATION MODAL: LAUNCH THIS PRICE TO DATABASE
         ===================================================================== -->
    <div x-show="showLaunchConfirmModal" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs">
        <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-gray-200 space-y-5"
             @click.away="showLaunchConfirmModal = false">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-100 text-amber-900">
                        Confirm Database Pricing Update
                    </span>
                    <h3 class="text-base sm:text-lg font-black text-gray-900 mt-1">
                        Launch New Price to Live Database?
                    </h3>
                </div>
                <button type="button" @click="showLaunchConfirmModal = false" class="text-gray-400 hover:text-gray-700 text-xl font-bold cursor-pointer">&times;</button>
            </div>

            <form method="POST" action="{{ route('admin.sales-analytics.launch-price') }}" class="space-y-4 text-xs">
                @csrf
                <input type="hidden" name="target_type" :value="sim.activeApi ? sim.activeApi.target_type : ''">
                <input type="hidden" name="target_key" :value="sim.activeApi ? sim.activeApi.target_key : ''">
                <input type="hidden" name="service_name" :value="sim.activeApi ? sim.activeApi.name : ''">
                <input type="hidden" name="unit_cost_ngn" :value="sim.unitCostNgn">
                <input type="hidden" name="new_selling_price_ngn" :value="sim.proposedSellNgn">
                <input type="hidden" name="target_margin_percent" :value="sim.targetMarkupPercent">

                <div class="rounded-2xl bg-slate-50 p-4 border border-slate-200 space-y-2.5">
                    <div class="flex justify-between">
                        <span class="font-bold text-gray-500">Affected Service / API:</span>
                        <span class="font-black text-gray-900 text-right" x-text="sim.activeApi ? sim.activeApi.name : ''"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-bold text-gray-500">Provider Wholesale Cost:</span>
                        <span class="font-bold text-purple-700" x-text="'₦' + formatMoney(sim.unitCostNgn) + ' (Not modified)'"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-bold text-gray-500">Previous Selling Price:</span>
                        <span class="font-bold text-rose-600 line-through" x-text="'₦' + formatMoney(sim.currentSellNgn)"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-bold text-gray-500">New Selling Price:</span>
                        <span class="font-black text-emerald-700 text-sm" x-text="'₦' + formatMoney(sim.proposedSellNgn) + ' (+' + sim.targetMarkupPercent + '% markup)'"></span>
                    </div>
                    <div class="flex justify-between pt-2 border-t border-slate-200">
                        <span class="font-bold text-gray-600">Expected 30-Day Profit Impact:</span>
                        <span class="font-black text-emerald-600"
                              x-text="(monthlyProfitDiff() >= 0 ? '+' : '') + '₦' + formatMoney(monthlyProfitDiff()) + ' / month'"></span>
                    </div>
                </div>

                <div>
                    <label class="block font-black text-gray-700 mb-1">Reason for Pricing Change (Audit Log) *</label>
                    <input type="text" name="reason" required
                           value="Optimized service margin via Sales & Profit Simulator"
                           class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-xs font-semibold text-gray-900">
                </div>

                <p class="text-[11px] font-semibold text-gray-500">
                    ℹ️ Historical transactions and past order records will remain untouched. This change applies only to future customer orders and records an admin audit entry.
                </p>

                <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-gray-100">
                    <button type="button" @click="showLaunchConfirmModal = false"
                            class="px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-teal-700 text-white font-black text-xs shadow-md cursor-pointer">
                        ✅ Confirm &amp; Launch to Database
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
    function salesProfitAnalyticsApp(cfg) {
        return {
            mainChartMode: 'grouped_bar',
            matrixFilter: 'all',
            matrixSearch: '',
            matrixSort: 'profit_desc',
            matrixPage: 1,
            matrixPerPage: 20,
            showLaunchConfirmModal: false,
            apis: cfg.apis || [],
            services: cfg.services || [],
            chartSeries: cfg.chartSeries || { labels: [], sales_ngn: [], api_spend_ngn: [], net_profit_ngn: [] },
            mainChartInstance: null,
            donutChartInstance: null,

            sim: {
                selectedApiId: (cfg.apis && cfg.apis.length > 0) ? cfg.apis[0].id : '',
                activeApi: (cfg.apis && cfg.apis.length > 0) ? cfg.apis[0] : null,
                unitCostNgn: 1000,
                currentSellNgn: 1200,
                targetMarkupPercent: 20,
                proposedSellNgn: 1200,
                monthlyOrdersEst: 50,
            },

            initAnalytics() {
                if (this.apis.length > 0) {
                    this.onSimulatorApiSelect();
                }
                this.$nextTick(() => {
                    this.renderMainChart();
                    this.renderDonutChart();
                });
            },

            formatMoney(val) {
                var num = Number(val || 0);
                return num.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },

            onSimulatorApiSelect() {
                var found = this.apis.find(a => a.id === this.sim.selectedApiId) || this.apis[0];
                if (!found) return;
                this.sim.activeApi = found;
                this.sim.unitCostNgn = Math.max(1, Number(found.unit_cost_ngn || 500));
                this.sim.currentSellNgn = Math.max(0.01, Number(found.unit_sell_ngn || 600));
                this.sim.monthlyOrdersEst = Math.max(1, Number(found.monthly_orders_est || 30));

                var currMarkup = this.sim.unitCostNgn > 0
                    ? Math.round(((this.sim.currentSellNgn - this.sim.unitCostNgn) / this.sim.unitCostNgn) * 100)
                    : 20;
                // Default proposed markup to at least 20% if currently zero or negative
                this.sim.targetMarkupPercent = currMarkup <= 5 ? 20 : currMarkup;
                this.recalcFromMarkup();
            },

            recalcFromMarkup() {
                var mult = 1 + (Number(this.sim.targetMarkupPercent || 0) / 100);
                this.sim.proposedSellNgn = Math.round((this.sim.unitCostNgn * mult) * 100) / 100;
            },

            recalcFromProposedPrice() {
                if (this.sim.unitCostNgn > 0) {
                    var pct = ((Number(this.sim.proposedSellNgn || 0) - this.sim.unitCostNgn) / this.sim.unitCostNgn) * 100;
                    this.sim.targetMarkupPercent = Math.round(pct * 10) / 10;
                }
            },

            currentGrossMargin() {
                if (this.sim.currentSellNgn <= 0) return '0.0';
                return (((this.sim.currentSellNgn - this.sim.unitCostNgn) / this.sim.currentSellNgn) * 100).toFixed(1);
            },

            proposedUnitProfit() {
                return Math.round((Number(this.sim.proposedSellNgn || 0) - Number(this.sim.unitCostNgn || 0)) * 100) / 100;
            },

            proposedGrossMargin() {
                var sell = Number(this.sim.proposedSellNgn || 0);
                if (sell <= 0) return '0.0';
                return ((this.proposedUnitProfit() / sell) * 100).toFixed(1);
            },

            proposedMonthlyProfit() {
                return Math.round((this.proposedUnitProfit() * Number(this.sim.monthlyOrdersEst || 0)) * 100) / 100;
            },

            monthlyProfitDiff() {
                var currMonthly = (this.sim.currentSellNgn - this.sim.unitCostNgn) * Number(this.sim.monthlyOrdersEst || 0);
                return Math.round((this.proposedMonthlyProfit() - currMonthly) * 100) / 100;
            },

            loadApiIntoSimulator(apiId) {
                this.sim.selectedApiId = apiId;
                this.onSimulatorApiSelect();
                var el = document.getElementById('profit-simulator-section');
                if (el) el.scrollIntoView({ behavior: 'smooth' });
            },

            filterByServiceKey(serviceKey) {
                var map = {
                    'sms_verification': 'numbers',
                    'social_boosting': 'boosting',
                    'account_logs': 'marketplace',
                    'data_bundles': 'data_bills',
                    'airtime_vtu': 'data_bills',
                    'other_services': 'other',
                };
                this.matrixFilter = map[serviceKey] || 'all';
                this.matrixPage = 1;
                var el = document.getElementById('api-profit-matrix');
                if (el) el.scrollIntoView({ behavior: 'smooth' });
            },

            matrixTotalPages() {
                return Math.max(1, Math.ceil(this.filteredMatrixRows().length / this.matrixPerPage));
            },

            paginatedMatrixRows() {
                var all = this.filteredMatrixRows();
                var maxPage = Math.max(1, Math.ceil(all.length / this.matrixPerPage));
                if (this.matrixPage > maxPage) this.matrixPage = 1;
                var start = (this.matrixPage - 1) * this.matrixPerPage;
                return all.slice(start, start + this.matrixPerPage);
            },

            filteredMatrixRows() {
                var q = (this.matrixSearch || '').toLowerCase().trim();
                var f = this.matrixFilter;

                var list = this.apis.filter(r => {
                    if (f === 'profitable' && r.key !== 'profitable') return false;
                    if (f === 'losing' && !['loss', 'zero', 'low', 'unavailable'].includes(r.key)) return false;
                    if (['numbers', 'boosting', 'data_bills', 'marketplace', 'other'].includes(f) && r.category !== f) return false;

                    if (q !== '') {
                        var hay = (r.name + ' ' + r.provider + ' ' + r.category_label + ' ' + r.status).toLowerCase();
                        if (!hay.includes(q)) return false;
                    }
                    return true;
                });

                var sort = this.matrixSort;
                list.sort((a, b) => {
                    if (sort === 'profit_desc') return b.profit_ngn - a.profit_ngn;
                    if (sort === 'profit_asc') return a.profit_ngn - b.profit_ngn;
                    if (sort === 'sales_desc') return b.sold_ngn - a.sold_ngn;
                    if (sort === 'orders_desc') return b.orders - a.orders;
                    if (sort === 'margin_asc') return a.margin_percent - b.margin_percent;
                    return 0;
                });

                return list;
            },

            switchMainChartMode(mode) {
                this.mainChartMode = mode;
                this.renderMainChart();
            },

            renderMainChart() {
                var canvas = document.getElementById('salesVsSpendChartCanvas');
                if (!canvas || typeof Chart === 'undefined') return;
                if (this.mainChartInstance) {
                    this.mainChartInstance.destroy();
                }

                var mode = this.mainChartMode;
                var isArea = (mode === 'area_trend');
                var isStacked = (mode === 'stacked');
                var isProfitOnly = (mode === 'profit_loss');

                var datasets = [];
                if (isProfitOnly) {
                    datasets = [
                        {
                            label: 'Net Profit / Loss (₦)',
                            data: this.chartSeries.net_profit_ngn,
                            backgroundColor: this.chartSeries.net_profit_ngn.map(v => v >= 0 ? 'rgba(16, 185, 129, 0.85)' : 'rgba(225, 29, 72, 0.85)'),
                            borderColor: '#10b981',
                            borderWidth: 2,
                            borderRadius: 6,
                        }
                    ];
                } else {
                    datasets = [
                        {
                            label: 'Sales to Users (₦)',
                            data: this.chartSeries.sales_ngn,
                            backgroundColor: isArea ? 'rgba(37, 99, 235, 0.16)' : 'rgba(37, 99, 235, 0.85)',
                            borderColor: '#2563eb',
                            borderWidth: 2,
                            fill: isArea,
                            tension: 0.35,
                            borderRadius: isArea ? 0 : 5,
                        },
                        {
                            label: 'API Spend (₦)',
                            data: this.chartSeries.api_spend_ngn,
                            backgroundColor: isArea ? 'rgba(124, 58, 237, 0.16)' : 'rgba(124, 58, 237, 0.85)',
                            borderColor: '#7c3aed',
                            borderWidth: 2,
                            fill: isArea,
                            tension: 0.35,
                            borderRadius: isArea ? 0 : 5,
                        },
                        {
                            label: 'Net Profit (₦)',
                            data: this.chartSeries.net_profit_ngn,
                            backgroundColor: isArea ? 'rgba(16, 185, 129, 0.20)' : 'rgba(16, 185, 129, 0.90)',
                            borderColor: '#10b981',
                            borderWidth: 2,
                            fill: isArea,
                            tension: 0.35,
                            borderRadius: isArea ? 0 : 5,
                        }
                    ];
                }

                this.mainChartInstance = new Chart(canvas, {
                    type: isArea ? 'line' : 'bar',
                    data: {
                        labels: this.chartSeries.labels,
                        datasets: datasets,
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        var val = Number(ctx.parsed.y || 0);
                                        return ctx.dataset.label + ': ₦' + val.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                stacked: isStacked,
                                grid: { display: false }
                            },
                            y: {
                                stacked: isStacked,
                                beginAtZero: true,
                                ticks: {
                                    callback: function(value) {
                                        return '₦' + Number(value).toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            },

            renderDonutChart() {
                var canvas = document.getElementById('revenueShareDonutCanvas');
                if (!canvas || typeof Chart === 'undefined') return;
                if (this.donutChartInstance) {
                    this.donutChartInstance.destroy();
                }

                var labels = this.services.map(s => s.name);
                var values = this.services.map(s => Number(s.sales_ngn || 0));
                var colors = this.services.map(s => s.color);

                // If all values are 0, render equal placeholder slices so donut is still visible
                var totalVal = values.reduce((a, b) => a + b, 0);
                var displayValues = totalVal > 0 ? values : this.services.map(() => 1);

                var self = this;
                this.donutChartInstance = new Chart(canvas, {
                    type: 'doughnut',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: displayValues,
                            backgroundColor: colors,
                            borderWidth: 2,
                            borderColor: '#ffffff',
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        onClick: function(evt, elements) {
                            if (elements && elements.length > 0) {
                                var idx = elements[0].index;
                                var svc = self.services[idx];
                                if (svc) self.filterByServiceKey(svc.key);
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        var s = self.services[ctx.dataIndex];
                                        if (!s) return '';
                                        return s.name + ': ₦' + Number(s.sales_ngn).toLocaleString('en-NG', { minimumFractionDigits: 2 }) + ' (' + s.share_percent + '%)';
                                    }
                                }
                            }
                        }
                    }
                });
            }
        };
    }
</script>
@endsection

