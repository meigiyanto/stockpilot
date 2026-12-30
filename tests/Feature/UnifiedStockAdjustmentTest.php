<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class UnifiedStockAdjustmentTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function context(string $role = 'owner'): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $product = Product::factory()->forTenant($tenant)->create([
            'track_inventory' => true,
        ]);
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => $role]);
        $locationId = $warehouse->locations()
            ->where('code', 'DEFAULT')->value('id');

        return compact('tenant', 'warehouse', 'product', 'actor', 'locationId');
    }

    private function adjust(array $context, array $overrides = [])
    {
        return $this->actingAs($context['actor'])->post(
            route('workspaces.inventory.adjust', $context['tenant']->slug),
            array_merge([
                'product_id' => $context['product']->id,
                'warehouse_id' => $context['warehouse']->id,
                'location_id' => $context['locationId'],
                'direction' => 'in',
                'quantity' => 10,
                'unit_cost' => 0,
                'reference' => 'ADJ-2026-001',
                'notes' => 'Opening stock',
            ], $overrides),
        );
    }

    public function test_quick_adjustment_creates_a_posted_document(): void
    {
        $context = $this->context();

        $this->adjust($context)
            ->assertRedirect(route(
                'workspaces.inventory.index', $context['tenant']->slug,
            ));

        $adjustment = StockAdjustment::query()->sole();
        $this->assertSame('posted', $adjustment->status);
        $this->assertNotNull($adjustment->posted_at);
        $this->assertSame('ADJ-2026-001', $adjustment->external_reference);
        $this->assertSame('Opening stock', $adjustment->notes);
        $this->assertDatabaseHas('stock_adjustment_items', [
            'stock_adjustment_id' => $adjustment->id,
            'product_id' => $context['product']->id,
            'system_quantity' => '0.0000',
            'counted_quantity' => '10.0000',
            'difference' => '10.0000',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'reference' => $adjustment->adjustment_number,
            'reason' => 'adjustment',
            'direction' => 'in',
            'quantity_after' => '10.0000',
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $context['product']->id,
            'quantity' => '10.0000',
        ]);

        $this->actingAs($context['actor'])->get(route(
            'workspaces.stock-adjustments.index', $context['tenant']->slug,
        ))->assertOk()->assertSee($adjustment->adjustment_number);

        $this->actingAs($context['actor'])->get(route(
            'workspaces.stock-adjustments.index', $context['tenant']->slug,
        ).'?search=ADJ-2026-001')
            ->assertOk()->assertSee($adjustment->adjustment_number);

        $this->actingAs($context['actor'])->get(route(
            'workspaces.stock-adjustments.show',
            [$context['tenant']->slug, $adjustment->id],
        ))->assertOk()
            ->assertSee('ADJ-2026-001')
            ->assertSee('Opening stock');
    }

    public function test_quick_decrease_posts_document_and_reduces_balance(): void
    {
        $context = $this->context();
        $this->adjust($context)->assertRedirect();

        $this->adjust($context, [
            'direction' => 'out',
            'quantity' => 4,
            'unit_cost' => null,
            'reference' => 'DAMAGE-001',
            'notes' => 'Damaged units',
        ])->assertRedirect();

        $adjustment = StockAdjustment::query()->latest('id')->first();
        $this->assertSame('posted', $adjustment->status);
        $this->assertSame('DAMAGE-001', $adjustment->external_reference);
        $this->assertDatabaseHas('stock_adjustment_items', [
            'stock_adjustment_id' => $adjustment->id,
            'system_quantity' => '10.0000',
            'counted_quantity' => '6.0000',
            'difference' => '-4.0000',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'reference' => $adjustment->adjustment_number,
            'direction' => 'out',
            'quantity_after' => '6.0000',
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $context['product']->id,
            'quantity' => '6.0000',
        ]);
    }

    public function test_failed_decrease_leaves_no_document_or_movement(): void
    {
        $context = $this->context();
        $this->adjust($context, ['quantity' => 3])->assertRedirect();

        $this->adjust($context, [
            'direction' => 'out',
            'quantity' => 4,
            'unit_cost' => null,
        ])->assertSessionHasErrors('quantity');

        $this->assertDatabaseCount('stock_adjustments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $context['product']->id,
            'quantity' => '3.0000',
        ]);
    }

    public function test_member_can_record_and_outsider_cannot(): void
    {
        $context = $this->context('member');
        $this->adjust($context)->assertRedirect();
        $this->assertDatabaseCount('stock_adjustments', 1);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->post(
            route('workspaces.inventory.adjust', $context['tenant']->slug),
            [
                'product_id' => $context['product']->id,
                'warehouse_id' => $context['warehouse']->id,
                'location_id' => $context['locationId'],
                'direction' => 'in',
                'quantity' => 1,
                'unit_cost' => 0,
            ],
        )->assertNotFound();
        $this->assertDatabaseCount('stock_adjustments', 1);
    }
}
