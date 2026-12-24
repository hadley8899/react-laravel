<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    /**
     * Every figure here goes through this, so a business only ever sees its own.
     *
     * @param  class-string<Model>  $model
     */
    private function ours(string $model): Builder
    {
        return $model::query()->where('company_id', Auth::user()->company_id);
    }

    /**
     * The four headline numbers, and how each compares with last month.
     */
    public function overview(): JsonResponse
    {
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $prevStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $prevStart->copy()->endOfMonth();

        /* ─────── current figures ─────── */
        $totalUsers = $this->ours(User::class)->count();

        $activeUsers = $this->ours(User::class)->where('last_login_at', '>=', $now->copy()->subDays(30))
            ->count();

        $revenue = $this->ours(Invoice::class)->where('status', Invoice::STATUS_PAID)
            ->whereBetween('created_at', [$startOfMonth, $now])
            ->sum('total');

        $completedTasks = $this->ours(Appointment::class)->where('status', 'Completed')
            ->whereBetween('updated_at', [$startOfMonth, $now])
            ->count();

        /* ─────── previous-month baselines ─────── */
        $prevTotalUsers = $this->ours(User::class)->where('created_at', '<', $prevEnd)->count();

        $prevActiveUsers = $this->ours(User::class)->whereBetween('last_login_at', [$prevStart, $prevEnd])
            ->count();

        $prevRevenue = $this->ours(Invoice::class)->where('status', Invoice::STATUS_PAID)
            ->whereBetween('created_at', [$prevStart, $prevEnd])
            ->sum('total');

        $prevCompletedTasks = $this->ours(Appointment::class)->where('status', 'Completed')
            ->whereBetween('updated_at', [$prevStart, $prevEnd])
            ->count();

        /* ─────── deltas (guard against ÷0) ─────── */
        $delta = fn ($current, $previous) => $previous ? ($current - $previous) / $previous : 0;

        return response()->json([
            'data' => [
                'total_users' => $totalUsers,
                'active_users' => $activeUsers,
                'revenue' => $revenue,
                'completed_tasks' => $completedTasks,
                'deltas' => [
                    'total_users' => $delta($totalUsers, $prevTotalUsers),
                    'active_users' => $delta($activeUsers, $prevActiveUsers),
                    'revenue' => $delta($revenue, $prevRevenue),
                    'completed_tasks' => $delta($completedTasks, $prevCompletedTasks),
                ],
            ],
        ]);
    }

    public function chartData(): JsonResponse
    {
        $now = Carbon::now();
        $monthsBack = 11;               // 0-based index → 12 points

        $labels = [];
        $activeUsers = [];
        $newSignups = [];

        /* Build 12 monthly buckets (oldest → newest) */
        for ($i = $monthsBack; $i >= 0; $i--) {
            $from = $now->copy()->subMonthsNoOverflow($i)->startOfMonth();
            $to = $from->copy()->endOfMonth();

            $labels[] = $from->format('M');

            /* users who logged-in during the month */
            $activeUsers[] = $this->ours(User::class)->whereBetween('last_login_at', [$from, $to])->count();

            /* brand-new accounts this month */
            $newSignups[] = $this->ours(User::class)->whereBetween('created_at', [$from, $to])->count();
        }

        /* Revenue split by invoice status ─ change if you add a “source” column later */
        $revenueByStatus = $this->ours(Invoice::class)->selectRaw('status, SUM(total) as total')
            ->where('status', Invoice::STATUS_PAID)          // keep only money you’ve actually banked
            ->groupBy('status')
            ->pluck('total', 'status')          // → ['Paid' => 12345, …]
            ->toArray();

        return response()->json([
            'data' => [
                'labels' => $labels,
                'active_users' => $activeUsers,
                'new_signups' => $newSignups,
                'revenue_by_source' => $revenueByStatus,   // keeps the same key the front-end expects
            ],
        ]);
    }

    public function recentActivity(): JsonResponse
    {
        /*
         | Gather the 25 most-recent events across invoices, appointments,
         | and new-user sign-ups.  Add/remove sources as you wish.
        */

        $events = collect();

        // ── invoices ────────────────────────────────────────────────
        $this->ours(Invoice::class)->with('customer')
            ->latest('created_at')
            ->take(25)
            ->get()
            ->each(function (Invoice $inv) use ($events) {
                $events->push([
                    'id' => Str::uuid()->toString(),
                    'type' => 'Invoice',
                    'description' => "Invoice #{$inv->invoice_number} {$inv->status}",
                    'amount' => (float) $inv->total,
                    'status' => $inv->status,                  // paid|pending|…
                    'date' => $inv->created_at,
                    'user' => [
                        'name' => optional($inv->customer)->first_name
                            ? "{$inv->customer->first_name} {$inv->customer->last_name}"
                            : 'Unknown Customer',
                        'avatar' => null,                           // fill later if you store one
                    ],
                ]);
            });

        // ── appointments ────────────────────────────────────────────
        $this->ours(Appointment::class)->with('customer')
            ->latest('created_at')
            ->take(25)
            ->get()
            ->each(function (Appointment $app) use ($events) {
                $events->push([
                    'id' => Str::uuid()->toString(),
                    'type' => 'Appointment',
                    'description' => "{$app->service_type} {$app->status}",
                    'amount' => null,
                    'status' => Str::lower($app->status),      // Scheduled → scheduled
                    'date' => $app->created_at,
                    'user' => [
                        'name' => $app->customer ? "{$app->customer->first_name} {$app->customer->last_name}" : 'Unknown Customer',
                        'avatar' => null,
                    ],
                ]);
            });

        // ── brand-new users ─────────────────────────────────────────
        $this->ours(User::class)->latest('created_at')
            ->take(25)
            ->get()
            ->each(function (User $user) use ($events) {
                $events->push([
                    'id' => Str::uuid()->toString(),
                    'type' => 'User',
                    'description' => 'New user registered',
                    'amount' => null,
                    'status' => 'completed',
                    'date' => $user->created_at,
                    'user' => [
                        'name' => $user->name,
                        'avatar' => null,
                    ],
                ]);
            });

        /* combine, sort, and trim to the newest 25 */
        $activities = $events
            ->sortByDesc('date')
            ->take(25)
            ->values()
            ->map(fn ($e) => [
                ...$e,
                'date_diff' => $e['date']->diffForHumans(),        // e.g. "2 hours ago"
            ]);

        return response()->json(['data' => $activities]);
    }
}
