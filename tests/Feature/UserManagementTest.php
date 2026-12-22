<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OwnershipService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $otherSuperAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->owner = User::factory()->create(['created_at' => now()->subDay()]);
        $this->owner->assignRole('Super Admin');

        $this->otherSuperAdmin = User::factory()->create();
        $this->otherSuperAdmin->assignRole('Super Admin');
    }

    public function test_another_super_admin_cannot_change_the_owner_account(): void
    {
        $email = $this->owner->email;

        $this->actingAs($this->otherSuperAdmin)
            ->get("/users/{$this->owner->id}/edit")
            ->assertRedirect(route('users.index'));

        $this->actingAs($this->otherSuperAdmin)
            ->put("/users/{$this->owner->id}", [
                'name' => 'Taken over',
                'email' => 'attacker@example.com',
                'password' => 'attacker-password',
                'role' => 'Super Admin',
            ])
            ->assertSessionHas('error');

        $owner = $this->owner->fresh();
        $this->assertSame($email, $owner->email);
        $this->assertTrue(Hash::check('password', $owner->password));
    }

    public function test_the_owner_can_edit_their_own_account_from_user_management(): void
    {
        $this->actingAs($this->owner)
            ->put("/users/{$this->owner->id}", [
                'name' => 'Renamed Owner',
                'email' => $this->owner->email,
                'role' => 'Super Admin',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'));

        $this->assertSame('Renamed Owner', $this->owner->fresh()->name);
    }

    public function test_transferring_ownership_moves_the_owner_flag(): void
    {
        $this->actingAs($this->owner)
            ->post('/users/transfer-ownership', ['target_user_id' => $this->otherSuperAdmin->id])
            ->assertRedirect(route('users.index'));

        $ownership = app(OwnershipService::class);

        $this->assertTrue($ownership->isOwner($this->otherSuperAdmin->fresh()));
        $this->assertTrue((bool) $this->otherSuperAdmin->fresh()->is_owner);
        $this->assertNotNull($this->otherSuperAdmin->fresh()->ownership_transferred_at);
        $this->assertFalse((bool) $this->owner->fresh()->is_owner);
    }
}
