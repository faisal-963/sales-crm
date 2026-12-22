<?php

namespace Tests\Feature;

use App\Models\Contact;
use PHPUnit\Framework\Attributes\Test;

class ContactTest extends CrmTestCase
{
    #[Test]
    public function a_contact_is_added_to_a_company(): void
    {
        $company = $this->company(attributes: ['name' => 'Cedar']);

        $response = $this->as($this->rep)
            ->postJson('/api/contacts', ['company_id' => $company->id, 'name' => 'Nadia', 'job_title' => 'Buyer'])
            ->assertCreated();

        $response->assertExactJson(['data' => [
            'id' => $response->json('data.id'), 'name' => 'Nadia', 'job_title' => 'Buyer', 'email' => null, 'phone' => null, 'custom' => [],
            'company' => ['id' => $company->id, 'name' => 'Cedar'],
        ]]);
    }

    #[Test]
    public function input_is_validated(): void
    {
        $this->as($this->rep)->postJson('/api/contacts', ['email' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors(['company_id', 'name', 'email']);
    }

    #[Test]
    public function an_update_keeps_omitted_fields_and_the_company(): void
    {
        $contact = Contact::factory()->create([
            'company_id' => $this->company()->id, 'job_title' => 'Buyer', 'email' => 'n@x.example', 'phone' => '123',
        ]);

        $this->as($this->rep)
            ->putJson("/api/contacts/{$contact->id}", ['name' => 'New', 'phone' => null, 'company_id' => $this->company()->id])
            ->assertOk()->assertJson(['data' => [
                'name' => 'New', 'job_title' => 'Buyer', 'email' => 'n@x.example', 'phone' => null, 'company' => ['id' => $contact->company_id],
            ]]);
        $this->assertSame($contact->company_id, $contact->fresh()->company_id);
    }

    #[Test]
    public function deleting_a_contact_keeps_their_deals(): void
    {
        $company = $this->company();
        $contact = Contact::factory()->create(['company_id' => $company->id]);
        $deal = $this->deal($company, attributes: ['contact_id' => $contact->id]);

        $this->as($this->rep)->deleteJson("/api/contacts/{$contact->id}")->assertNoContent();

        $this->getJson("/api/deals/{$deal->id}")->assertOk()->assertJsonPath('data.contact', null);
    }

    #[Test]
    public function the_list_can_be_searched_and_filtered(): void
    {
        $cedar = $this->company(attributes: ['name' => 'Cedar']);
        Contact::factory()->create(['company_id' => $cedar->id, 'name' => 'Nadia', 'email' => 'n@x.example', 'phone' => '555-1']);
        Contact::factory()->create(['company_id' => $this->company(attributes: ['name' => 'Atlas'])->id, 'name' => 'Omar', 'email' => 'o@y.example']);
        $this->as($this->rep);

        foreach (['search=nad', 'search=n@x', 'search=555', 'search=cedar', "company_id={$cedar->id}"] as $query) {
            $this->assertSame(['Nadia'], $this->getJson("/api/contacts?{$query}")->assertOk()->json('data.*.name'), $query);
        }
    }
}
