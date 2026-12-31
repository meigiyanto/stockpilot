<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubscriptionPlanController extends Controller
{
    public function index(): View
    {
        $plans = SubscriptionPlan::query()->withCount('subscriptions')->orderBy('sort_order')->orderBy('monthly_price')->paginate(10)->withQueryString();

        return view('platform.plans.index', compact('plans'));
    }

    public function create(): View
    {
        return view('platform.plans.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $data['features'] = $this->features($data['features_text'] ?? '');
        unset($data['features_text']);

        SubscriptionPlan::query()->create($data);

        return redirect()->route('platform.plans.index')->with('status', 'Subscription plan created.');
    }

    public function edit(SubscriptionPlan $plan): View
    {
        return view('platform.plans.edit', compact('plan'));
    }

    public function update(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $data = $this->validatedData($request, $plan);
        $data['features'] = $this->features($data['features_text'] ?? '');
        unset($data['features_text']);

        DB::transaction(function () use ($plan, $data): void {
            $lockedPlan = SubscriptionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $this->protectFreePlan($lockedPlan, $data);
            $lockedPlan->update($data);
        });

        return redirect()->route('platform.plans.index')->with('status', 'Subscription plan updated.');
    }

    public function destroy(SubscriptionPlan $plan): RedirectResponse
    {
        DB::transaction(function () use ($plan): void {
            $lockedPlan = SubscriptionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedPlan->subscriptions()->exists(), 422, 'A plan with subscription history cannot be deleted. Deactivate it instead.');
            $lockedPlan->delete();
        });

        return redirect()->route('platform.plans.index')->with('status', 'Subscription plan deleted.');
    }

    private function validatedData(Request $request, ?SubscriptionPlan $plan = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', 'alpha_dash', Rule::unique('subscription_plans', 'slug')->ignore($plan)],
            'description' => ['nullable', 'string', 'max:2000'],
            'currency' => ['required', Rule::in(['IDR'])],
            'monthly_price' => ['required', 'integer', 'min:0', 'max:2000000000'],
            'yearly_price' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_products' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_warehouses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'features_text' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    private function protectFreePlan(SubscriptionPlan $plan, array $data): void
    {
        abort_if($plan->slug === 'free' && ($data['slug'] !== 'free' || ! $data['is_active'] || (int) $data['monthly_price'] !== 0 || (int) ($data['yearly_price'] ?? 0) !== 0), 422, 'The built-in Free plan must keep its slug, remain active, and remain free.');
    }

    private function features(string $text): array
    {
        return collect(preg_split('/\R/', $text) ?: [])
            ->map(fn (string $feature): string => trim($feature))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
