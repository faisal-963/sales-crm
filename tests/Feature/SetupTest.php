<?php

namespace Tests\Feature;

use App\Models\Choice;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Stage;
use App\Support\Setup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The Customize page: stages, types, custom fields, business details and templates. */
class SetupTest extends CrmTestCase
{
    #[Test]
    public function everyone_reads_the_setup_but_only_an_admin_changes_it(): void
    {
        $this->as($this->rep)->getJson('/api/setup')->assertOk()
            ->assertJsonPath('data.stages.*.key', ['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost'])
            ->assertJsonPath('data.stages.0.name.en', 'New')->assertJsonPath('data.stages.0.name.ar', 'جديدة')
            ->assertJsonPath('data.company_types.*.key', ['lead', 'customer', 'partner'])
            ->assertJsonPath('data.activity_types.*.key', ['call', 'meeting', 'email', 'task']);

        $id = $this->stage('new')->id;
        foreach ([$this->rep, $this->manager] as $user) {
            $this->as($user);
            $this->getJson('/api/setup/details')->assertForbidden();
            $this->postJson('/api/setup/stages', ['name' => 'X', 'probability' => 5])->assertForbidden();
            $this->deleteJson("/api/setup/stages/{$id}")->assertForbidden();
            $this->putJson('/api/setup/stages/order', ['ids' => [$id]])->assertForbidden();
            $this->putJson('/api/setup/business', [])->assertForbidden();
            $this->postJson('/api/setup/templates/clinic')->assertForbidden();
        }
    }

    // ---- Stages

    #[Test]
    public function a_new_stage_joins_the_pipeline_before_won_and_lost(): void
    {
        $this->as($this->admin)->postJson('/api/setup/stages', ['name' => 'Site visit', 'probability' => 80])->assertOk();

        $this->assertSame(['new', 'qualified', 'proposal', 'negotiation', 'site_visit', 'won', 'lost'], $this->getJson('/api/deals/board')->json('data.*.key'));

        // It counts like any other stage: probability, history, and where closed deals are reopened to.
        $deal = $this->deal(attributes: ['value' => 100_000]);
        $this->postJson("/api/deals/{$deal->id}/move", ['stage' => 'site_visit'])->assertOk()->assertJsonPath('data.weighted_value', '800.00');
        $this->postJson("/api/deals/{$deal->id}/move", ['stage' => 'won'])->assertOk();
        $this->postJson("/api/deals/{$deal->id}/move", ['stage' => 'negotiation'])->assertConflict()->assertJsonPath('message', __('messages.deals.closed_reopen', ['stage' => 'Site visit']));
        $this->postJson("/api/deals/{$deal->id}/move", ['stage' => 'site_visit'])->assertOk();
    }

    #[Test]
    public function the_order_of_stages_decides_where_new_deals_start(): void
    {
        $ids = collect(['qualified', 'new', 'proposal', 'negotiation'])->map(fn (string $key) => $this->stage($key)->id)->all();
        $this->as($this->admin)->putJson('/api/setup/stages/order', ['ids' => $ids])->assertOk();

        $this->postJson('/api/deals', ['company_id' => $this->company()->id, 'title' => 'Desks', 'value' => 1])
            ->assertCreated()->assertJsonPath('data.stage', 'qualified');
    }

    #[Test]
    public function a_renamed_stage_keeps_its_key_and_an_unchanged_name_keeps_its_translation(): void
    {
        $stage = $this->stage('new');
        $this->as($this->admin);

        $this->putJson("/api/setup/stages/{$stage->id}", ['name' => 'New', 'probability' => 15])->assertOk();
        $this->assertEquals([['en' => 'New', 'ar' => 'جديدة'], 15], [$stage->fresh()->name, $stage->fresh()->probability]);

        $this->putJson("/api/setup/stages/{$stage->id}", ['name' => 'Enquiry', 'probability' => 15])->assertOk();
        $this->assertEquals(['new', ['en' => 'Enquiry', 'ar' => 'Enquiry']], [$stage->fresh()->key, $stage->fresh()->name]);
    }

    #[Test]
    public function deleting_a_stage_moves_its_deals_and_their_history_stays_readable(): void
    {
        $stage = $this->stage('qualified');
        $deal = $this->deal(stage: 'qualified');
        $this->as($this->admin);

        foreach (['', '?move_to=qualified', '?move_to=won', '?move_to=nowhere'] as $query) {
            $this->deleteJson("/api/setup/stages/{$stage->id}{$query}")->assertConflict();
        }
        $this->assertSame('qualified', $deal->fresh()->stage);

        $setup = $this->deleteJson("/api/setup/stages/{$stage->id}?move_to=proposal")->assertOk()->json('data.stages');
        $this->assertTrue(collect($setup)->firstWhere('key', 'qualified')['deleted']);
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.stage', 'proposal')
            ->assertJsonPath('data.history.0.from', 'qualified')->assertJsonPath('data.history.0.to', 'proposal');
        $this->postJson("/api/deals/{$deal->id}/move", ['stage' => 'qualified'])->assertUnprocessable();
    }

    #[Test]
    public function won_lost_and_the_last_open_stage_cannot_be_deleted(): void
    {
        $this->as($this->admin);

        foreach (['won', 'lost'] as $key) {
            $this->deleteJson("/api/setup/stages/{$this->stage($key)->id}?move_to=new")->assertConflict();
            $this->putJson("/api/setup/stages/{$this->stage($key)->id}", ['name' => 'Renamed', 'probability' => 50])->assertOk();
        }
        $this->assertSame([100, 0], [$this->stage('won')->probability, $this->stage('lost')->probability]);

        foreach (['new', 'qualified', 'proposal'] as $key) {
            $this->deleteJson("/api/setup/stages/{$this->stage($key)->id}")->assertOk();
        }
        $this->deleteJson("/api/setup/stages/{$this->stage('negotiation')->id}")->assertConflict()->assertJsonPath('message', __('messages.setup.last_stage'));
    }

    #[Test]
    public function sending_a_quote_moves_the_deal_to_the_stage_marked_for_it(): void
    {
        $this->as($this->admin)->putJson("/api/setup/stages/{$this->stage('negotiation')->id}", ['name' => 'Negotiation', 'probability' => 75, 'on_quote_sent' => true])->assertOk();
        $this->assertFalse($this->stage('proposal')->on_quote_sent);
        $this->assertSame('negotiation', Deal::find($this->quoteIn('sent')['deal']['id'])->stage);

        // Without a marked stage the deal stays where it is.
        $this->as($this->admin)->putJson("/api/setup/stages/{$this->stage('negotiation')->id}", ['name' => 'Negotiation', 'probability' => 75, 'on_quote_sent' => false])->assertOk();
        $this->assertSame('new', Deal::find($this->quoteIn('sent')['deal']['id'])->stage);
    }

    // ---- Types

    #[Test]
    public function types_can_be_added_renamed_and_replaced(): void
    {
        $this->as($this->admin)->postJson('/api/setup/choices', ['list' => 'activity_types', 'name' => 'زيارة'])->assertOk();
        $visit = Choice::latest('id')->first();
        $activity = $this->activity(attributes: ['type' => $visit->key]);
        $this->getJson("/api/activities?type={$visit->key}")->assertJsonCount(1, 'data');

        $this->putJson("/api/setup/choices/{$visit->id}", ['name' => 'زيارة موقع'])->assertOk();
        $this->assertSame('زيارة موقع', $visit->fresh()->text());

        $this->deleteJson("/api/setup/choices/{$visit->id}")->assertConflict();
        $this->deleteJson("/api/setup/choices/{$visit->id}?move_to=meeting")->assertOk();
        $this->assertSame('meeting', $activity->fresh()->type);

        $this->postJson('/api/activities', ['company_id' => $activity->company_id, 'type' => $visit->key, 'subject' => 'x', 'due_at' => now()])->assertJsonValidationErrors('type');
    }

    #[Test]
    public function the_two_client_types_the_app_depends_on_stay(): void
    {
        $this->as($this->admin);
        foreach (['lead' => 409, 'customer' => 409, 'partner' => 200] as $key => $status) {
            $this->deleteJson('/api/setup/choices/'.Choice::where('key', $key)->value('id').'?move_to=lead')->assertStatus($status);
        }
    }

    // ---- Custom fields

    #[Test]
    public function a_custom_field_is_validated_stored_shown_and_searched(): void
    {
        $this->field('company', 'File number', 'text', ['required' => true]);
        $this->field('company', 'Visits', 'number');
        $this->field('company', 'Born', 'date');
        $this->field('company', 'Insured', 'yes_no');
        $this->field('company', 'Source', 'choice', ['options' => [['name' => 'Referral'], ['name' => 'Website']]]);
        $this->as($this->rep);

        $this->postJson('/api/companies', ['name' => 'Omar', 'type' => 'lead'])->assertUnprocessable()
            ->assertJsonPath('errors', ['custom.file_number' => ['The File number field is required.']]);
        $this->postJson('/api/companies', ['name' => 'Omar', 'type' => 'lead', 'custom' => ['file_number' => 'P-77', 'visits' => 'many', 'born' => '1.2.1990', 'insured' => 'maybe', 'source' => 'radio']])
            ->assertUnprocessable()->assertJsonValidationErrors(['custom.visits', 'custom.born', 'custom.insured', 'custom.source']);

        $values = ['file_number' => 'P-77', 'visits' => 3, 'born' => '1990-02-01', 'insured' => false, 'source' => 'referral'];
        $id = $this->postJson('/api/companies', ['name' => 'Omar', 'type' => 'lead', 'custom' => ['visits' => '3', 'unknown' => 'x'] + $values])
            ->assertCreated()->assertJsonPath('data.custom', $values)->json('data.id');

        $this->assertSame([$id], $this->getJson('/api/companies?search=p-77')->json('data.*.id'));
        $this->assertSame([], $this->getJson('/api/companies?search=referral')->json('data.*.id'));

        // Left out: unchanged. Emptied: gone.
        $this->putJson("/api/companies/{$id}", ['name' => 'Omar', 'type' => 'lead', 'custom' => ['visits' => null]])->assertOk()
            ->assertJsonPath('data.custom.visits', null)->assertJsonPath('data.custom.file_number', 'P-77');
        $this->putJson("/api/companies/{$id}", ['name' => 'Omar', 'type' => 'lead', 'custom' => ['file_number' => '']])->assertUnprocessable();
    }

    #[Test]
    public function contacts_and_deals_have_custom_fields_too(): void
    {
        $this->field('contact', 'Language', 'text');
        $this->field('deal', 'المساحة', 'number');
        $key = CustomField::where('entity', 'deal')->value('key');
        $company = $this->company();
        $this->as($this->rep);

        $this->postJson('/api/contacts', ['company_id' => $company->id, 'name' => 'Lina', 'custom' => ['language' => 'Arabic']])->assertCreated()->assertJsonPath('data.custom.language', 'Arabic');
        $this->assertCount(1, $this->getJson('/api/contacts?search=arabic')->json('data'));

        $deal = $this->postJson('/api/deals', ['company_id' => $company->id, 'title' => 'Flat', 'value' => 1, 'custom' => [$key => 120.5]])->assertCreated()->assertJsonPath("data.custom.{$key}", 120.5)->json('data.id');
        $this->putJson("/api/deals/{$deal}", ['title' => 'Flat 2', 'value' => 1])->assertOk()->assertJsonPath("data.custom.{$key}", 120.5);
        $this->assertCount(1, $this->getJson('/api/deals?search=120.5')->json('data'));
        $this->withHeader('Accept-Language', 'ar')->putJson("/api/deals/{$deal}", ['title' => 'Flat', 'value' => 1, 'custom' => [$key => 'x']])->assertUnprocessable();
    }

    #[Test]
    public function records_follow_a_renamed_option_and_keep_a_removed_one(): void
    {
        $field = $this->field('deal', 'Purpose', 'choice', ['options' => [['name' => 'Sale'], ['name' => 'Rent']]]);
        $deal = $this->deal(attributes: ['custom' => ['purpose' => 'rent']]);

        $this->as($this->admin)->putJson("/api/setup/fields/{$field->id}", ['name' => 'Purpose', 'options' => [['key' => 'sale', 'name' => 'For sale'], ['name' => 'Rent!']]])->assertOk();
        $this->assertSame(['sale', 'rent_2'], array_column($field->fresh()->options, 'key'));

        $this->putJson("/api/deals/{$deal->id}", ['title' => 'x', 'value' => 1, 'custom' => ['purpose' => 'rent']])->assertOk();
        $this->putJson("/api/deals/{$this->deal()->id}", ['title' => 'x', 'value' => 1, 'custom' => ['purpose' => 'rent']])->assertUnprocessable();
        $this->putJson("/api/setup/fields/{$field->id}", ['name' => 'Purpose', 'options' => []])->assertUnprocessable();
    }

    #[Test]
    public function deleting_a_field_removes_its_values_and_nothing_else(): void
    {
        $field = $this->field('company', 'Colour', 'text');
        $this->field('company', 'Size', 'text');
        $company = $this->company(attributes: ['custom' => ['colour' => 'red', 'size' => 'L']]);

        $this->as($this->admin)->getJson('/api/setup/details')->assertJsonPath("data.usage.fields.{$field->id}", 1);
        $this->deleteJson("/api/setup/fields/{$field->id}")->assertOk();
        $this->assertSame(['size' => 'L'], $company->fresh()->custom);
    }

    // ---- Business details

    #[Test]
    public function business_details_replace_the_defaults(): void
    {
        $this->as($this->admin)->putJson('/api/setup/business', ['seller_name' => 'نور', 'seller_details' => null, 'currency' => 'SYP', 'discount_rep' => 5, 'discount_manager' => 40])
            ->assertOk()->assertJsonPath('data.currency', 'SYP')->assertJsonPath('data.business.seller_name', 'نور')->assertJsonPath('data.business.seller_details', '');

        $this->as($this->rep)->getJson('/api/me')->assertJsonPath('data.discount_limit', 5);
        $quote = $this->draft($this->deal(), $this->rep, ['discount_percent' => '8']);
        $this->postJson("/api/quotes/{$quote['id']}/submit")->assertJsonPath('data.status', 'pending_approval');
        $this->get("/api/quotes/{$quote['id']}/pdf")->assertOk();

        $this->as($this->admin)->putJson('/api/setup/business', ['seller_name' => 'x', 'discount_rep' => 50, 'discount_manager' => 40])->assertJsonValidationErrors('discount_manager');
    }

    // ---- Templates

    public static function templates(): array
    {
        return array_map(fn (string $key) => [$key], array_combine($keys = ['general', 'real_estate', 'clinic', 'contracting', 'training', 'agency'], $keys));
    }

    #[Test, DataProvider('templates')]
    public function every_template_gives_a_working_crm(string $template): void
    {
        $open = $this->deal(stage: 'negotiation');
        $won = $this->deal(stage: 'won');
        $this->activity(attributes: ['type' => 'email']);

        $setup = $this->as($this->admin)->postJson("/api/setup/templates/{$template}")->assertOk()->json('data');
        $stages = collect($setup['stages'])->where('deleted', false);
        $this->assertSame(array_keys(config("templates.{$template}.stages")), $stages->where('open', true)->pluck('key')->all());
        $this->assertCount(1, $stages->where('on_quote_sent', true));
        $this->assertContains('email', array_column($setup['activity_types'], 'key'));

        // The deal at the end of the old pipeline is at the end of the new one; closed deals did not move.
        $this->assertSame($stages->where('open', true)->last()['key'], $open->fresh()->stage);
        $this->assertSame('won', $won->fresh()->stage);

        $quote = $this->quoteIn('accepted');
        $this->assertSame('won', Deal::find($quote['deal']['id'])->stage);
        $this->as($this->admin)->getJson('/api/reports/dashboard')->assertOk();
    }

    #[Test]
    public function changing_templates_keeps_what_is_in_use(): void
    {
        $this->as($this->admin)->postJson('/api/setup/templates/clinic')->assertOk();
        $this->company(attributes: ['custom' => ['file_number' => '12']]);
        $this->field('deal', 'My own', 'text');
        $this->activity(attributes: ['type' => 'appointment']);

        $this->postJson('/api/setup/templates/general')->assertOk();

        $this->assertEqualsCanonicalizing(['file_number', 'my_own'], CustomField::pluck('key')->all());
        $this->assertTrue(Choice::where('key', 'appointment')->exists()); // in use
        $this->assertFalse(Choice::where('key', 'reminder')->exists());
        $this->assertSame(['new', 'qualified', 'proposal', 'negotiation'], app(Setup::class)->openStages()->pluck('key')->all());
        $this->postJson('/api/setup/templates/nothing')->assertNotFound();
    }

    private function stage(string $key): Stage
    {
        return Stage::firstWhere('key', $key);
    }

    private function field(string $entity, string $name, string $type, array $more = []): CustomField
    {
        $this->as($this->admin)->postJson('/api/setup/fields', ['entity' => $entity, 'name' => $name, 'type' => $type] + $more)->assertOk();

        return CustomField::latest('id')->first();
    }
}
