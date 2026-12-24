<?php

namespace App\Http\Controllers;

use App\Models\Customer;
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

        $customers = $this->ours(Customer::class)->count();

        $newCustomers = $this->ours(Customer::class)->where('created_at', '>=', $startOfMonth)->count();

        /* ─────── previous-month baselines ─────── */
        $prevTotalUsers = $this->ours(User::class)->where('created_at', '<', $prevEnd)->count();

        $prevActiveUsers = $this->ours(User::class)->whereBetween('last_login_at', [$prevStart, $prevEnd])
            ->count();

        $prevCustomers = $this->ours(Customer::class)->where('created_at', '<', $prevEnd)->count();

        $prevNewCustomers = $this->ours(Customer::class)->whereBetween('created_at', [$prevStart, $prevEnd])->count();

        /* ─────── deltas (guard against ÷0) ─────── */
        $delta = fn ($current, $previous) => $previous ? ($current - $previous) / $previous : 0;

        return response()->json([
            'data' => [
                'total_users' => $totalUsers,
                'active_users' => $activeUsers,
                'customers' => $customers,
                'new_customers' => $newCustomers,
                'deltas' => [
                    'total_users' => $delta($totalUsers, $prevTotalUsers),
                    'active_users' => $delta($activeUsers, $prevActiveUsers),
                    'customers' => $delta($customers, $prevCustomers),
                    'new_customers' => $delta($newCustomers, $prevNewCustomers),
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

        /* Customers by status */
        $customersByStatus = $this->ours(Customer::class)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json([
            'data' => [
                'labels' => $labels,
                'active_users' => $activeUsers,
                'new_signups' => $newSignups,
                'customers_by_status' => $customersByStatus,   // keeps the same key the front-end expects
            ],
        ]);
    }

    public function recentActivity(): JsonResponse
    {
        /*
         | Gather the 25 most-recent events: new customers and new users.
         | Add your own sources here.
        */

        $events = collect();

        // ── new customers ───────────────────────────────────────────
        $this->ours(Customer::class)->latest('created_at')
            ->take(25)
            ->get()
            ->each(function (Customer $customer) use ($events) {
                $events->push([
                    'id' => $customer->uuid,
                    'type' => 'Customer',
                    'description' => 'New customer added',
                    'status' => Str::lower($customer->status),
                    'date' => $customer->created_at,
                    'user' => ['name' => trim("{$customer->first_name} {$customer->last_name}"), 'avatar' => null],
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
