<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Two teams and an admin, plus helpers. Quotes are always built through the API, so every
 * status under test was reached the way a real user would reach it.
 *
 *   manager      ← rep, colleague
 *   otherManager ← outsider
 */
abstract class CrmTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $manager;

    protected User $rep;

    protected User $colleague;

    protected User $otherManager;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        // The suite must not depend on the developer's .env.
        $this->useTimezone('UTC');
        config(['crm.discount_limits' => ['rep' => 10.0, 'manager' => 25.0, 'admin' => 100]]);

        $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
        $this->manager = User::factory()->manager()->create(['name' => 'Manager']);
        $this->rep = User::factory()->rep($this->manager)->create(['name' => 'Rep']);
        $this->colleague = User::factory()->rep($this->manager)->create(['name' => 'Colleague']);
        $this->otherManager = User::factory()->manager()->create(['name' => 'Other manager']);
        $this->outsider = User::factory()->rep($this->otherManager)->create(['name' => 'Outsider']);
    }

    protected function useTimezone(string $timezone): void
    {
        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);
    }

    protected function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    protected function company(?User $owner = null, array $attributes = []): Company
    {
        return Company::factory()->create(['owner_id' => ($owner ?? $this->rep)->id] + $attributes);
    }

    protected function deal(?Company $company = null, string $stage = 'new', array $attributes = []): Deal
    {
        return Deal::factory()->stage($stage)->create(['company_id' => ($company ?? $this->company())->id] + $attributes);
    }

    protected function activity(?Company $company = null, array $attributes = []): Activity
    {
        $company ??= $this->company();

        return $company->activities()->create($attributes + [
            'user_id' => $company->owner_id, 'type' => 'call', 'subject' => 'Follow up', 'due_at' => now()->addDays(3),
        ]);
    }

    protected static function quotePayload(array $overrides = []): array
    {
        return $overrides + ['items' => [['description' => 'Desk', 'quantity' => 2, 'unit_price' => '100.00']]];
    }

    /** Creates a draft and returns it as the API shows it. */
    protected function draft(Deal $deal, ?User $by = null, array $overrides = []): array
    {
        return $this->as($by ?? $this->rep)
            ->postJson('/api/quotes', self::quotePayload($overrides) + ['deal_id' => $deal->id])
            ->assertCreated()->json('data');
    }

    /** A quote by the rep, taken to the given status. 15% is above a rep's limit, so it passes through approval. */
    protected function quoteIn(string $status, ?Deal $deal = null, string $discount = '15'): array
    {
        $quote = $this->draft($deal ?? $this->deal(), $this->rep, ['discount_percent' => $discount]);
        $steps = [
            'pending_approval' => [$this->rep, 'submit'],
            'approved' => [$this->admin, 'approve'],
            'sent' => [$this->rep, 'send'],
            'accepted' => [$this->rep, 'accept'],
            'declined' => [$this->rep, 'decline'],
        ];

        $path = match ($status) {
            'draft' => [],
            'pending_approval' => ['pending_approval'],
            'approved' => ['pending_approval', 'approved'],
            'sent' => ['pending_approval', 'approved', 'sent'],
            'accepted', 'declined' => ['pending_approval', 'approved', 'sent', $status],
        };

        foreach ($path as $step) {
            [$user, $action] = $steps[$step];
            $quote = $this->as($user)->postJson("/api/quotes/{$quote['id']}/{$action}")
                ->assertOk()->assertJsonPath('data.status', $step)->json('data');
        }

        return $quote;
    }

    /** Every CRM row, to prove that a refused request changed nothing. */
    protected function snapshot(): array
    {
        $tables = ['users', 'companies', 'contacts', 'deals', 'deal_stage_changes', 'activities', 'quotes', 'quote_items'];

        return array_combine($tables, array_map(
            fn (string $table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            $tables,
        ));
    }
}
