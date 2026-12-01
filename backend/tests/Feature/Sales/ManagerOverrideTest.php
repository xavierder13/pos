<?php

namespace Tests\Feature\Sales;

use App\Models\Role;
use App\Models\Sale;
use App\Models\StoreSetting;
use App\Models\User;
use App\Support\Rbac;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\Feature\ApiTestCase;

class ManagerOverrideTest extends ApiTestCase
{
    use SalesTestSetup;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
        $role = Role::create(['name' => 'Manager', 'guard_name' => Rbac::GUARD]);
        $role->syncPermissions(Permission::whereIn('name', ['sale-discount-override', 'sale-return'])->get());
        $this->manager = User::factory()->create(['name' => 'Mgr Rosa']);
        $this->manager->assignRole($role);
        $this->manager->forceFill(['pos_pin' => Hash::make('4321')])->save();
        StoreSetting::current()->update(['max_discount_bp' => 1000]);
    }

    public function test_a_manager_pin_approves_a_big_discount_and_is_recorded(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->openShift();
        $ticket = fn ($pin) => $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['discount_pct' => 30, 'override_pin' => $pin]);

        $this->postJson('/api/sales', $ticket(null))->assertStatus(403)->assertJsonPath('message', 'A discount above 10% needs a manager PIN.');
        $this->postJson('/api/sales', $ticket('1111'))->assertStatus(403)->assertJsonPath('message', 'Wrong PIN.');
        $this->postJson('/api/sales', $ticket('4321'))->assertCreated()->assertJsonPath('data.approver.name', 'Mgr Rosa');
    }

    public function test_wrong_pins_are_rate_limited_and_a_pin_without_the_permission_fails(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->openShift();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['discount_pct' => 30, 'override_pin' => '0000']))->assertStatus(403);
        }
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['discount_pct' => 30, 'override_pin' => '4321']))->assertStatus(429);

        $clerk = User::factory()->create(['name' => 'Clerk']);
        $clerk->forceFill(['pos_pin' => Hash::make('5555')])->save();
        $this->actingAsUserWith(['register-use']);
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['discount_pct' => 30, 'override_pin' => '5555']))
            ->assertStatus(403)->assertJsonPath('message', "Clerk can't approve that.");
        $this->assertSame(0, Sale::count());
    }

    public function test_a_cashier_takes_a_return_with_a_manager_pin(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->openShift();
        $sale = $this->postJson('/api/sales', $this->ticket([[$this->milk, 1]], [['method' => 'cash', 'amount' => 11500]]))->json('data');
        $body = ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x', 'refund_method' => 'cash',
            'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]]];

        $this->postJson("/api/sales/{$sale['id']}/returns", $body)->assertStatus(403);
        $this->postJson("/api/sales/{$sale['id']}/returns", $body + ['override_pin' => '4321'])->assertCreated()->assertJsonPath('data.approver.name', 'Mgr Rosa');
    }

    public function test_setting_a_pin_needs_the_password_and_pins_are_unique_and_never_returned(): void
    {
        $user = $this->actingAsUserWith([]);
        $user->forceFill(['password' => 'secret-pass-1'])->save();

        $this->putJson('/api/auth/profile', ['name' => $user->name, 'pos_pin' => '9876', 'pos_pin_confirmation' => '9876'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->putJson('/api/auth/profile', ['name' => $user->name, 'current_password' => 'secret-pass-1', 'pos_pin' => '4321', 'pos_pin_confirmation' => '4321'])
            ->assertStatus(422)->assertJsonPath('message', 'Choose another PIN.');
        $this->putJson('/api/auth/profile', ['name' => $user->name, 'current_password' => 'secret-pass-1', 'pos_pin' => '9876', 'pos_pin_confirmation' => '9876'])
            ->assertOk()->assertJsonPath('user.has_pos_pin', true)->assertJsonMissingPath('user.pos_pin');
        $this->assertTrue(Hash::check('9876', $user->fresh()->pos_pin));
        $this->putJson('/api/auth/profile', ['name' => $user->name, 'clear_pos_pin' => true])->assertOk()->assertJsonPath('user.has_pos_pin', false);
    }

    public function test_an_admin_can_remove_a_users_pin_and_it_is_audited(): void
    {
        $this->actingAsUserWith(['user-list']);
        $this->getJson("/api/users/{$this->manager->id}")->assertOk()->assertJsonPath('data.has_pos_pin', true);
        $this->deleteJson("/api/users/{$this->manager->id}/pos-pin")->assertStatus(403);

        $this->actingAsUserWith(['user-edit', 'audit-trail-list']);
        $this->deleteJson("/api/users/{$this->manager->id}/pos-pin")->assertOk();
        $this->assertNull($this->manager->fresh()->pos_pin);
        $this->deleteJson("/api/users/{$this->manager->id}/pos-pin")->assertStatus(422);
        $this->getJson("/api/audit-trail?record=User&record_id={$this->manager->id}")->assertOk()
            ->assertJsonPath('data.0.changes.0', ['field' => 'pos_pin', 'old' => 'set', 'new' => 'removed']);
    }
}
