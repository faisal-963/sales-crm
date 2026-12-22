<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Accounts are managed by admins. The rules keep customers and teams from being left without anyone in charge. */
class UserManagementTest extends CrmTestCase
{
    private const NEW_USER = ['name' => 'New', 'email' => 'new@example.com', 'password' => 'secret123', 'role' => 'rep'];

    #[Test]
    public function only_admins_manage_users(): void
    {
        foreach ([$this->rep, $this->manager] as $user) {
            $this->as($user);
            $this->getJson('/api/users')->assertForbidden();
            $this->postJson('/api/users', self::NEW_USER)->assertForbidden();
            $this->patchJson("/api/users/{$user->id}", ['role' => 'admin'])->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertTrue($this->rep->fresh()->isRep());
        $this->as($this->admin)->getJson('/api/users')->assertOk()->assertJsonCount(6, 'data');
    }

    #[Test]
    public function an_admin_creates_a_rep_who_can_log_in(): void
    {
        $response = $this->as($this->admin)->postJson('/api/users', self::NEW_USER + ['manager_id' => $this->manager->id])->assertCreated();

        $response->assertExactJson(['data' => [
            'id' => $response->json('data.id'), 'name' => 'New', 'email' => 'new@example.com', 'role' => 'rep',
            'manager' => ['id' => $this->manager->id, 'name' => 'Manager'], 'is_active' => true,
        ]]);
        $this->postJson('/api/login', ['email' => 'new@example.com', 'password' => 'secret123'])->assertOk();
    }

    public static function invalidUsers(): array
    {
        return [
            'short password' => [['password' => 'abc1234'], 'password'],
            'password without numbers' => [['password' => 'abcdefgh'], 'password'],
            'password without letters' => [['password' => '12345678'], 'password'],
            'unknown role' => [['role' => 'owner'], 'role'],
            'not an email' => [['email' => 'nope'], 'email'],
            'no name' => [['name' => ''], 'name'],
        ];
    }

    #[Test]
    #[DataProvider('invalidUsers')]
    public function invalid_input_is_refused(array $input, string $field): void
    {
        $this->as($this->admin)->postJson('/api/users', $input + self::NEW_USER)
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        if ($field !== 'email') { // the email cannot be changed later
            $this->patchJson("/api/users/{$this->rep->id}", $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    #[Test]
    public function an_email_can_only_be_used_once(): void
    {
        $this->as($this->admin)->postJson('/api/users', ['email' => $this->rep->email] + self::NEW_USER)
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function a_manager_must_be_an_active_manager(): void
    {
        $inactive = User::factory()->manager()->inactive()->create();
        $this->as($this->admin);

        foreach ([$this->colleague->id, $this->admin->id, $inactive->id, 999_999] as $id) {
            $this->postJson('/api/users', self::NEW_USER + ['manager_id' => $id])->assertJsonValidationErrors('manager_id');
            $this->patchJson("/api/users/{$this->rep->id}", ['manager_id' => $id])->assertJsonValidationErrors('manager_id');
        }
        $this->assertSame($this->manager->id, $this->rep->fresh()->manager_id);
    }

    #[Test]
    public function only_reps_have_a_manager(): void
    {
        $this->as($this->admin);
        $this->postJson('/api/users', ['role' => 'manager', 'manager_id' => $this->manager->id] + self::NEW_USER)
            ->assertCreated()->assertJsonPath('data.manager', null);

        $this->patchJson("/api/users/{$this->otherManager->id}", ['manager_id' => $this->manager->id])
            ->assertOk()->assertJsonPath('data.manager', null);

        // A promoted rep leaves the team, even if the request says otherwise.
        $this->patchJson("/api/users/{$this->rep->id}", ['role' => 'manager', 'manager_id' => $this->manager->id])
            ->assertOk()->assertJsonPath('data.role', 'manager')->assertJsonPath('data.manager', null);
    }

    #[Test]
    public function a_partial_update_keeps_everything_else(): void
    {
        $this->as($this->admin)->patchJson("/api/users/{$this->rep->id}", ['name' => 'Renamed'])->assertOk()
            ->assertExactJson(['data' => [
                'id' => $this->rep->id, 'name' => 'Renamed', 'email' => $this->rep->email, 'role' => 'rep',
                'manager' => ['id' => $this->manager->id, 'name' => 'Manager'], 'is_active' => true,
            ]]);
        $this->patchJson("/api/users/{$this->rep->id}", ['manager_id' => null])->assertOk()->assertJsonPath('data.manager', null);

        $this->postJson('/api/login', ['email' => $this->rep->email, 'password' => 'password'])->assertOk();
    }

    #[Test]
    public function an_admin_can_set_a_new_password(): void
    {
        $this->as($this->admin)->patchJson("/api/users/{$this->rep->id}", ['password' => 'changed456'])->assertOk();

        $this->postJson('/api/login', ['email' => $this->rep->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => $this->rep->email, 'password' => 'changed456'])->assertOk();
    }

    #[Test]
    public function admins_cannot_lock_themselves_out(): void
    {
        $this->as($this->admin);
        $url = "/api/users/{$this->admin->id}";

        $this->patchJson($url, ['role' => 'manager'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->patchJson($url, ['is_active' => false])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->patchJson($url, ['name' => 'Still admin', 'role' => 'admin', 'is_active' => true])->assertOk();

        $this->assertTrue($this->admin->fresh()->isAdmin() && $this->admin->fresh()->is_active);
    }

    #[Test]
    public function a_user_who_owns_companies_cannot_be_deactivated(): void
    {
        $company = $this->company($this->rep);
        $url = "/api/users/{$this->rep->id}";

        $this->as($this->admin)->patchJson($url, ['is_active' => false, 'name' => 'Changed'])->assertConflict();
        $this->assertDatabaseHas('users', ['id' => $this->rep->id, 'is_active' => true, 'name' => 'Rep']);

        $company->update(['owner_id' => $this->colleague->id]);
        $this->patchJson($url, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    }

    #[Test]
    public function a_manager_with_a_team_cannot_be_demoted_or_deactivated(): void
    {
        $url = "/api/users/{$this->manager->id}";
        $this->as($this->admin);

        $this->patchJson($url, ['role' => 'rep'])->assertConflict();
        $this->patchJson($url, ['is_active' => false])->assertConflict();
        $this->patchJson($url, ['name' => 'Renamed', 'role' => 'manager', 'is_active' => true])->assertOk(); // nothing that matters changed

        User::where('manager_id', $this->manager->id)->update(['manager_id' => $this->otherManager->id]);
        $this->patchJson($url, ['role' => 'rep'])->assertOk()->assertJsonPath('data.role', 'rep');
    }

    #[Test]
    public function deactivating_signs_the_user_out_everywhere_and_can_be_undone(): void
    {
        $token = $this->rep->createToken('phone')->plainTextToken;
        $this->rep->createToken('laptop');
        $this->manager->createToken('other user');

        $this->as($this->admin)->patchJson("/api/users/{$this->rep->id}", ['is_active' => false])->assertOk();
        $this->assertSame(0, $this->rep->tokens()->count());
        $this->assertSame(1, $this->manager->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => $this->rep->email, 'password' => 'password'])->assertUnprocessable();

        $this->as($this->admin)->patchJson("/api/users/{$this->rep->id}", ['is_active' => true])->assertOk();
        $this->postJson('/api/login', ['email' => $this->rep->email, 'password' => 'password'])->assertOk();
    }

    #[Test]
    public function assignable_lists_the_active_people_one_may_give_a_company_to(): void
    {
        User::factory()->rep($this->manager)->inactive()->create();
        $names = fn (User $user) => $this->as($user)->getJson('/api/users/assignable')->assertOk()->json('data.*.name');

        $this->assertSame(['Rep'], $names($this->rep));
        $this->assertSame(['Colleague', 'Manager', 'Rep'], $names($this->manager));
        $this->assertSame(['Admin', 'Colleague', 'Manager', 'Other manager', 'Outsider', 'Rep'], $names($this->admin));
        $this->getJson('/api/users/assignable')->assertJsonPath('data.0', ['id' => $this->admin->id, 'name' => 'Admin']);
    }

    #[Test]
    public function a_new_password_ends_the_users_existing_sessions(): void
    {
        $this->rep->createToken('laptop');

        $this->as($this->admin)->patchJson("/api/users/{$this->rep->id}", ['name' => 'Renamed'])->assertOk();
        $this->assertSame(1, $this->rep->tokens()->count(), 'Other changes keep the session.');

        $this->patchJson("/api/users/{$this->rep->id}", ['password' => 'fresh-secret-9'])->assertOk();
        $this->assertSame(0, $this->rep->tokens()->count());
    }

    #[Test]
    public function changing_your_own_password_keeps_the_session_you_are_using(): void
    {
        $this->admin->createToken('old phone');
        $token = $this->admin->createToken('this browser')->plainTextToken;

        $this->withToken($token)->patchJson("/api/users/{$this->admin->id}", ['password' => 'fresh-secret-9'])->assertOk();

        $this->assertSame(['this browser'], $this->admin->tokens()->pluck('name')->all());
    }

    #[Test]
    public function only_an_account_without_any_records_can_be_deleted(): void
    {
        $this->as($this->manager)->deleteJson("/api/users/{$this->colleague->id}")->assertForbidden();

        $this->colleague->createToken('laptop');
        $this->company($this->rep);
        $this->as($this->admin);

        $this->deleteJson("/api/users/{$this->colleague->id}")->assertNoContent();
        $this->assertModelMissing($this->colleague);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // A client, a team, your own account.
        foreach ([$this->rep, $this->manager, $this->admin] as $user) {
            $this->deleteJson("/api/users/{$user->id}")->assertConflict();
            $this->assertModelExists($user);
        }
    }
}
