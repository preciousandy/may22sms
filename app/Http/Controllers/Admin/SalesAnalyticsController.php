<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SalesAnalyticsService;
use Illuminate\Http\Request;

class SalesAnalyticsController extends Controller
{
    protected SalesAnalyticsService $analytics;

    public function __construct(SalesAnalyticsService $analytics)
    {
        $this->analytics = $analytics;
    }

    /**
     * Render the Sales, Revenue & Profit Analytics Dashboard.
     */
    public function index(Request $request)
    {
        $period = (string) $request->query('period', '30d');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $granularity = (string) $request->query('granularity', 'daily');
        if (! in_array($granularity, ['daily', 'weekly', 'monthly'], true)) {
            $granularity = 'daily';
        }

        $data = $this->analytics->buildDashboardAnalytics($period, $dateFrom, $dateTo, $granularity);

        if ($request->filled('export')) {
            return $this->exportReport($request->query('export'), $data);
        }

        return view('admin.sales-analytics.index', $data);
    }

    /**
     * Handle "Launch This Price to Database" from the Predictive Sales & Interactive Profit Simulator.
     */
    public function launchPrice(Request $request)
    {
        $validated = $request->validate([
            'target_type' => 'required|string|max:80',
            'target_key' => 'required|string|max:120',
            'service_name' => 'required|string|max:200',
            'unit_cost_ngn' => 'required|numeric|min:0',
            'new_selling_price_ngn' => 'required|numeric|min:0.01',
            'target_margin_percent' => 'required|numeric|min:-100|max:5000',
            'reason' => 'nullable|string|max:500',
        ]);

        $res = $this->analytics->applySimulatorPriceUpdate(
            $validated['target_type'],
            $validated['target_key'],
            (float) $validated['new_selling_price_ngn'],
            (float) $validated['unit_cost_ngn'],
            (float) $validated['target_margin_percent'],
            $validated['service_name'],
            (string) ($validated['reason'] ?? 'Optimized margin via Predictive Sales & Profit Simulator'),
            $request->user(),
            $request->ip(),
            $request->userAgent()
        );

        return back()->with(
            'success',
            "✅ Pricing Launched to Database for {$res['service_name']}: Updated from [{$res['old_display']}] to [{$res['new_display']}]. Audit log saved."
        );
    }

    /**
     * Export complete Financial Report as CSV, Excel (.xls), or Printable PDF view.
     */
    protected function exportReport(string $format, array $data)
    {
        $format = strtolower(trim($format));
        $kpis = $data['kpis'];
        $periodLabel = $data['periodLabel'];
        $services = $data['serviceBreakdown'];
        $matrix = $data['apiMatrix'];
        $stamp = now()->format('Ymd-His');

        if ($format === 'pdf') {
            return view('admin.sales-analytics.print-pdf', $data);
        }

        if ($format === 'excel' || $format === 'xls') {
            $filename = "may22sms-sales-profit-report-{$stamp}.xls";

            return response()->streamDownload(function () use ($kpis, $periodLabel, $services, $matrix) {
                echo "<html><head><meta charset='UTF-8'></head><body>";
                echo "<h2>MAY22SMS Sales, Revenue &amp; Profit Analytics Report</h2>";
                echo "<p><strong>Reporting Period:</strong> " . e($periodLabel) . " | <strong>Generated:</strong> " . now()->toDateTimeString() . "</p>";

                echo "<h3>1. Executive Financial Summary</h3>";
                echo "<table border='1' cellpadding='6' cellspacing='0'>";
                echo "<tr><th>Metric</th><th>Amount (NGN)</th><th>Details / Count</th></tr>";
                echo "<tr><td>Total Sales (Completed Revenue)</td><td>" . number_format($kpis['total_sales_ngn'], 2) . "</td><td>" . number_format($kpis['total_completed_orders']) . " completed orders</td></tr>";
                echo "<tr><td>API Spend (Wholesale Provider Cost)</td><td>" . number_format($kpis['api_spend_ngn'], 2) . "</td><td>" . $kpis['api_spend_ratio_percent'] . "% of sales</td></tr>";
                echo "<tr><td>Net Profit</td><td>" . number_format($kpis['net_profit_ngn'], 2) . "</td><td>" . $kpis['profit_margin_percent'] . "% profit margin</td></tr>";
                echo "<tr><td>Predicted 30-Day Profit (Estimate)</td><td>" . number_format($kpis['projected_30d_profit_ngn'], 2) . "</td><td>Est. Monthly Sales: " . number_format($kpis['projected_30d_sales_ngn'], 2) . "</td></tr>";
                echo "<tr><td>Refunded Transactions (Excluded)</td><td>" . number_format($kpis['refunded_ngn'], 2) . "</td><td>" . number_format($kpis['refunded_count']) . " refunded</td></tr>";
                echo "<tr><td>Failed / Pending (Excluded)</td><td>" . number_format($kpis['failed_ngn'] + $kpis['pending_ngn'], 2) . "</td><td>" . number_format($kpis['failed_count']) . " failed, " . number_format($kpis['pending_count']) . " pending</td></tr>";
                echo "</table><br>";

                echo "<h3>2. Service Profitability Breakdown</h3>";
                echo "<table border='1' cellpadding='6' cellspacing='0'>";
                echo "<tr><th>Service Vertical</th><th>Provider</th><th>Completed Orders</th><th>Total Sales (NGN)</th><th>Share %</th><th>API Cost (NGN)</th><th>Net Profit (NGN)</th><th>Margin %</th><th>Refunds (NGN)</th><th>Avg Order (NGN)</th></tr>";
                foreach ($services as $s) {
                    echo "<tr>";
                    echo "<td>" . e($s['name']) . "</td>";
                    echo "<td>" . e($s['provider']) . "</td>";
                    echo "<td>" . number_format($s['orders']) . "</td>";
                    echo "<td>" . number_format($s['sales_ngn'], 2) . "</td>";
                    echo "<td>" . $s['share_percent'] . "%</td>";
                    echo "<td>" . number_format($s['api_cost_ngn'], 2) . "</td>";
                    echo "<td>" . number_format($s['net_profit_ngn'], 2) . "</td>";
                    echo "<td>" . $s['margin_percent'] . "%</td>";
                    echo "<td>" . number_format($s['refund_ngn'], 2) . " (" . $s['refund_count'] . ")</td>";
                    echo "<td>" . number_format($s['avg_order_ngn'], 2) . "</td>";
                    echo "</tr>";
                }
                echo "</table><br>";

                echo "<h3>3. Individual API Profit &amp; Loss Control Matrix</h3>";
                echo "<table border='1' cellpadding='6' cellspacing='0'>";
                echo "<tr><th>Service / API Name</th><th>Provider</th><th>Category</th><th>Health Status</th><th>Orders</th><th>Sold to Users (NGN)</th><th>API Cost (NGN)</th><th>Net Profit / Loss (NGN)</th><th>Margin %</th><th>Current Markup / Selling Price</th></tr>";
                foreach ($matrix as $m) {
                    echo "<tr>";
                    echo "<td>" . e($m['name']) . "</td>";
                    echo "<td>" . e($m['provider']) . "</td>";
                    echo "<td>" . e($m['category_label']) . "</td>";
                    echo "<td>" . e($m['status']) . "</td>";
                    echo "<td>" . number_format($m['orders']) . "</td>";
                    echo "<td>" . number_format($m['sold_ngn'], 2) . "</td>";
                    echo "<td>" . number_format($m['cost_ngn'], 2) . "</td>";
                    echo "<td>" . number_format($m['profit_ngn'], 2) . "</td>";
                    echo "<td>" . $m['margin_percent'] . "%</td>";
                    echo "<td>" . e($m['current_markup_display']) . "</td>";
                    echo "</tr>";
                }
                echo "</table></body></html>";
            }, $filename, ['Content-Type' => 'application/vnd.ms-excel']);
        }

        // Default: CSV Export
        $filename = "may22sms-sales-profit-report-{$stamp}.csv";

        return response()->streamDownload(function () use ($kpis, $periodLabel, $services, $matrix) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['MAY22SMS SALES, REVENUE & PROFIT ANALYTICS REPORT']);
            fputcsv($out, ['Reporting Period', $periodLabel, 'Generated At', now()->toDateTimeString()]);
            fputcsv($out, []);

            fputcsv($out, ['--- 1. EXECUTIVE KPI SUMMARY ---']);
            fputcsv($out, ['Metric', 'Amount (NGN)', 'Count / Notes']);
            fputcsv($out, ['Total Sales (Completed Orders)', number_format($kpis['total_sales_ngn'], 2, '.', ''), $kpis['total_completed_orders'] . ' orders']);
            fputcsv($out, ['API Spend (Provider Costs)', number_format($kpis['api_spend_ngn'], 2, '.', ''), $kpis['api_spend_ratio_percent'] . '% of sales']);
            fputcsv($out, ['Net Profit', number_format($kpis['net_profit_ngn'], 2, '.', ''), $kpis['profit_margin_percent'] . '% margin']);
            fputcsv($out, ['Predicted 30-Day Profit (Estimate)', number_format($kpis['projected_30d_profit_ngn'], 2, '.', ''), 'Est. Monthly Sales: ' . number_format($kpis['projected_30d_sales_ngn'], 2, '.', '')]);
            fputcsv($out, ['Refunded Transactions (Excluded)', number_format($kpis['refunded_ngn'], 2, '.', ''), $kpis['refunded_count'] . ' refunded']);
            fputcsv($out, ['Failed Transactions (Excluded)', number_format($kpis['failed_ngn'], 2, '.', ''), $kpis['failed_count'] . ' failed']);
            fputcsv($out, ['Pending Transactions (Excluded)', number_format($kpis['pending_ngn'], 2, '.', ''), $kpis['pending_count'] . ' pending']);
            fputcsv($out, []);

            fputcsv($out, ['--- 2. SERVICE PROFITABILITY BREAKDOWN ---']);
            fputcsv($out, ['Service Name', 'Provider', 'Completed Orders', 'Total Sales (NGN)', 'Share %', 'API Cost (NGN)', 'Net Profit (NGN)', 'Margin %', 'Refunds (NGN)', 'Avg Transaction (NGN)']);
            foreach ($services as $s) {
                fputcsv($out, [
                    $s['name'],
                    $s['provider'],
                    $s['orders'],
                    number_format($s['sales_ngn'], 2, '.', ''),
                    $s['share_percent'] . '%',
                    number_format($s['api_cost_ngn'], 2, '.', ''),
                    number_format($s['net_profit_ngn'], 2, '.', ''),
                    $s['margin_percent'] . '%',
                    number_format($s['refund_ngn'], 2, '.', ''),
                    number_format($s['avg_order_ngn'], 2, '.', ''),
                ]);
            }
            fputcsv($out, []);

            fputcsv($out, ['--- 3. INDIVIDUAL API PROFIT & LOSS CONTROL MATRIX ---']);
            fputcsv($out, ['Service / API Name', 'Provider', 'Category', 'Health Status', 'Orders', 'Sold to Users (NGN)', 'API Cost (NGN)', 'Net Profit / Loss (NGN)', 'Margin %', 'Current Markup / Selling Price']);
            foreach ($matrix as $m) {
                fputcsv($out, [
                    $m['name'],
                    $m['provider'],
                    $m['category_label'],
                    $m['status'],
                    $m['orders'],
                    number_format($m['sold_ngn'], 2, '.', ''),
                    number_format($m['cost_ngn'], 2, '.', ''),
                    number_format($m['profit_ngn'], 2, '.', ''),
                    $m['margin_percent'] . '%',
                    $m['current_markup_display'],
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}

