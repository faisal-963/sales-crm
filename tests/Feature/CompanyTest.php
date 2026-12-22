<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class CompanyTest extends CrmTestCase
{
    #[Test]
    public function a_new_company_belongs_to_whoever_creates_it(): void
    {
        $response = $this->as($this->rep)->postJson('/api/companies', [
            'name' => 'Cedar', 'type' => 'lead', 'email' => 'info@cedar.example', 'website' => 'https://cedar.example',
        ])->assertCreated();

        $response->assertExactJson(['data' => [
            'id' => $response->json('data.id'), 'name' => 'Cedar', 'type' => 'lead', 'industry' => null,
            'email' => 'info@cedar.example', 'phone' => null, 'website' => 'https://cedar.example', 'city' => null, 'notes' => null, 'custom' => [],
            'owner' => ['id' => $this->rep->id, 'name' => 'Rep'], 'contacts_count' => 0, 'open_deals_count' => 0,
            'open_deals_value' => '0.00', 'created_at' => $response->json('data.created_at'),
        ]]);
    }

    public static function invalidCompanies(): array
    {
        return [
            'no name' => [['name' => ' '], 'name'],
            'unknown type' => [['type' => 'vip'], 'type'],
            'bad email' => [['email' => 'nope'], 'email'],
            'script as website' => [['website' => 'javascript:alert(1)'], 'website'],
            'owner removed' => [['owner_id' => null], 'owner_id'],
        ];
    }

    #[Test]
    #[DataProvider('invalidCompanies')]
    public function invalid_input_is_refused(array $input, string $field): void
    {
        $input += ['name' => 'Cedar', 'type' => 'lead'];

        $this->as($this->rep)->postJson('/api/companies', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson("/api/companies/{$this->company()->id}", $input)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    #[Test]
    public function an_update_keeps_omitted_fields_and_clears_those_sent_as_null(): void
    {
        $company = $this->company(attributes: [
            'industry' => 'Retail', 'email' => 'a@b.example', 'phone' => '123', 'website' => 'https://b.example', 'city' => 'Homs', 'notes' => 'VIP',
        ]);

        $this->as($this->manager)->putJson("/api/companies/{$company->id}", ['name' => 'New', 'type' => 'partner', 'phone' => null])
            ->assertOk()->assertJson(['data' => [
                'name' => 'New', 'type' => 'partner', 'industry' => 'Retail', 'email' => 'a@b.example', 'phone' => null,
                'website' => 'https://b.example', 'city' => 'Homs', 'notes' => 'VIP', 'owner' => ['id' => $this->rep->id],
            ]]);
    }

    #[Test]
    public function the_figures_count_contacts_and_open_deals_only(): void
    {
        $company = $this->company();
        Contact::factory()->count(2)->create(['company_id' => $company->id]);
        $this->deal($company, 'new', ['value' => 10_050]);
        $this->deal($company, 'negotiation', ['value' => 20_000]);
        $this->deal($company, 'won', ['value' => 99_900]);
        $this->deal($company, 'lost', ['value' => 99_900]);

        $this->as($this->rep)->getJson("/api/companies/{$company->id}")->assertOk()
            ->assertJsonPath('data.contacts_count', 2)
            ->assertJsonPath('data.open_deals_count', 2)
            ->assertJsonPath('data.open_deals_value', '300.50')
            ->assertJsonCount(2, 'data.contacts')
            ->assertJsonCount(4, 'data.deals');
    }

    #[Test]
    public function the_list_can_be_searched_and_filtered(): void
    {
        $this->company(attributes: ['name' => 'Cedar', 'city' => 'Beirut', 'phone' => '555-1', 'email' => 'c@x.example']);
        $this->company($this->colleague, ['name' => 'Atlas', 'city' => 'Amman', 'type' => 'customer']);
        $this->as($this->manager);
        $names = fn (string $query) => $this->getJson("/api/companies?{$query}")->assertOk()->json('data.*.name');

        $this->assertSame(['Atlas', 'Cedar'], $names(''));
        foreach (['search=ced', 'search=beirut', 'search=555', 'search=c@x', 'type=lead', "owner_id={$this->rep->id}"] as $query) {
            $this->assertSame(['Cedar'], $names($query), $query);
        }
        $this->assertSame([], $names('search=cedar&type=customer'));
    }

    #[Test]
    public function a_company_with_deals_cannot_be_deleted(): void
    {
        $company = $this->company();
        $deal = $this->deal($company, 'lost');
        Contact::factory()->create(['company_id' => $company->id]);
        $this->activity($company);

        $this->as($this->rep)->deleteJson("/api/companies/{$company->id}")->assertConflict();
        $this->assertModelExists($company);

        $deal->delete();
        $this->deleteJson("/api/companies/{$company->id}")->assertNoContent();
        $this->assertDatabaseEmpty('contacts');
        $this->assertDatabaseEmpty('activities');
    }

    /** Who tries to give the rep's company to whom, and whether that is allowed. */
    public static function ownerChanges(): array
    {
        return [
            'rep to a colleague' => ['rep', 'colleague', false],
            'rep to their manager' => ['rep', 'manager', false],
            'rep keeps it' => ['rep', 'rep', true],
            'manager to a report' => ['manager', 'colleague', true],
            'manager to themselves' => ['manager', 'manager', true],
            'manager to another team' => ['manager', 'outsider', false],
            'manager to another manager' => ['manager', 'otherManager', false],
            'manager to an admin' => ['manager', 'admin', false],
            'admin to anyone' => ['admin', 'outsider', true],
            'admin to themselves' => ['admin', 'admin', true],
        ];
    }

    #[Test]
    #[DataProvider('ownerChanges')]
    public function managers_and_admins_change_the_owner_within_their_reach(string $by, string $to, bool $allowed): void
    {
        $company = $this->company($this->rep);
        /** @var User $owner */
        $owner = $this->{$to};

        $response = $this->as($this->{$by})
            ->putJson("/api/companies/{$company->id}", ['name' => 'Cedar', 'type' => 'lead', 'owner_id' => $owner->id]);

        $allowed
            ? $response->assertOk()->assertJsonPath('data.owner.id', $owner->id)
            : $response->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        $this->assertSame($allowed ? $owner->id : $this->rep->id, $company->fresh()->owner_id);
    }

    #[Test]
    public function a_company_cannot_be_given_to_a_deactivated_user(): void
    {
        $this->colleague->update(['is_active' => false]);
        $company = $this->company();
        $body = ['name' => 'Cedar', 'type' => 'lead', 'owner_id' => $this->colleague->id];

        foreach ([$this->manager, $this->admin] as $user) {
            $this->as($user)->putJson("/api/companies/{$company->id}", $body)->assertJsonValidationErrors('owner_id');
            $this->postJson('/api/companies', $body)->assertJsonValidationErrors('owner_id');
        }
    }

    #[Test]
    public function a_new_owner_takes_over_the_open_work_but_not_the_finished_work(): void
    {
        $company = $this->company($this->rep);
        $openDeals = array_map(fn (string $stage) => $this->deal($company, $stage), ['new', 'qualified', 'proposal', 'negotiation']);
        $closedDeals = [$this->deal($company, 'won'), $this->deal($company, 'lost')];
        $openActivities = [$this->activity($company), $this->activity($company, ['due_at' => now()->subDay()])];
        $doneActivity = $this->activity($company, ['completed_at' => now()]);
        $otherDeal = $this->deal($this->company($this->rep));
        $otherActivity = $this->activity($otherDeal->company);

        $this->as($this->manager)->putJson("/api/companies/{$company->id}", [
            'name' => 'Cedar', 'type' => 'lead', 'owner_id' => $this->colleague->id,
        ])->assertOk();

        foreach ($openDeals as $deal) {
            $this->assertSame($this->colleague->id, $deal->fresh()->owner_id);
        }
        foreach ([...$closedDeals, $otherDeal] as $deal) {
            $this->assertSame($this->rep->id, $deal->fresh()->owner_id);
        }
        foreach ($openActivities as $activity) {
            $this->assertSame($this->colleague->id, $activity->fresh()->user_id);
        }
        foreach ([$doneActivity, $otherActivity] as $activity) {
            $this->assertSame($this->rep->id, $activity->fresh()->user_id);
        }
    }

    #[Test]
    public function the_old_owner_loses_access_to_everything_including_deals_they_won(): void
    {
        $company = $this->company($this->rep);
        $deal = $this->deal($company, 'won');
        $this->as($this->manager)->putJson("/api/companies/{$company->id}", [
            'name' => 'Cedar', 'type' => 'lead', 'owner_id' => $this->colleague->id,
        ])->assertOk();

        $this->as($this->rep);
        $this->getJson("/api/companies/{$company->id}")->assertNotFound();
        $this->getJson("/api/deals/{$deal->id}")->assertNotFound();
        $this->getJson('/api/deals')->assertJsonPath('meta.total', 0);

        $this->as($this->colleague);
        $this->getJson("/api/companies/{$company->id}")->assertOk();
        $this->getJson("/api/deals/{$deal->id}")->assertOk()->assertJsonPath('data.owner.id', $this->rep->id);
    }
}
