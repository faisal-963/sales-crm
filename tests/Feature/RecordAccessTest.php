<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The heart of the app: whoever owns the company decides who sees it and everything under it.
 * The rep's records are visible to the rep, their manager and the admin, and to nobody else.
 */
class RecordAccessTest extends CrmTestCase
{
    private const MAY_SEE = ['rep', 'manager', 'admin'];

    private const MAY_NOT_SEE = ['colleague', 'otherManager', 'outsider'];

    /**
     * Every route for a single record: record to prepare, body, and the answer for rep, manager and admin.
     * "quote:sent" is a quote in that status.
     */
    private const ENDPOINTS = [
        'GET companies/{company}' => ['company', [], [200, 200, 200]],
        'PUT companies/{company}' => ['company', ['name' => 'New name', 'type' => 'partner'], [200, 200, 200]],
        'DELETE companies/{company}' => ['company', [], [204, 204, 204]],

        'PUT contacts/{contact}' => ['contact', ['name' => 'New name'], [200, 200, 200]],
        'DELETE contacts/{contact}' => ['contact', [], [204, 204, 204]],

        'GET deals/{deal}' => ['deal', [], [200, 200, 200]],
        'PUT deals/{deal}' => ['deal', ['title' => 'New title', 'value' => '5.00'], [200, 200, 200]],
        'POST deals/{deal}/move' => ['deal', ['stage' => 'qualified'], [200, 200, 200]],
        'DELETE deals/{deal}' => ['deal', [], [204, 204, 204]],

        'PUT activities/{activity}' => ['activity', ['type' => 'task', 'subject' => 'New', 'due_at' => '2030-01-01T10:00:00Z'], [200, 200, 200]],
        'POST activities/{activity}/complete' => ['activity', [], [200, 200, 200]],
        'POST activities/{activity}/reopen' => ['activity:done', [], [200, 200, 200]],
        'DELETE activities/{activity}' => ['activity', [], [204, 204, 204]],

        'GET quotes/{quote}' => ['quote:draft', [], [200, 200, 200]],
        'PUT quotes/{quote}' => ['quote:draft', ['items' => [['description' => 'Chair', 'quantity' => 1, 'unit_price' => '9.00']]], [200, 200, 200]],
        'DELETE quotes/{quote}' => ['quote:draft', [], [204, 204, 204]],
        'GET quotes/{quote}/pdf' => ['quote:sent', [], [200, 200, 200]],
        'POST quotes/{quote}/submit' => ['quote:draft', [], [200, 200, 200]],
        'POST quotes/{quote}/approve' => ['quote:pending_approval', [], [403, 200, 200]],
        'POST quotes/{quote}/reject' => ['quote:pending_approval', ['reason' => 'Too much'], [403, 200, 200]],
        'POST quotes/{quote}/send' => ['quote:approved', [], [200, 200, 200]],
        'POST quotes/{quote}/accept' => ['quote:sent', [], [200, 200, 200]],
        'POST quotes/{quote}/decline' => ['quote:sent', [], [200, 200, 200]],
    ];

    public static function endpoints(): array
    {
        return array_combine(array_keys(self::ENDPOINTS), array_map(
            fn (string $route, array $case) => [$route, ...$case], array_keys(self::ENDPOINTS), self::ENDPOINTS,
        ));
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function only_the_owner_their_manager_and_admins_reach_a_record(string $route, string $record, array $body, array $answers): void
    {
        [$method, $uri] = explode(' ', $route);

        $id = $this->recordOfRep($record);
        $before = $this->snapshot();

        foreach (self::MAY_NOT_SEE as $viewer) {
            $status = $this->as($this->{$viewer})->json($method, $this->path($uri, $id), $body)->status();
            $this->assertSame(404, $status, "{$viewer} must not reach it.");
        }
        $this->assertSame($before, $this->snapshot(), 'A refused request must not change anything.');

        foreach (array_combine(self::MAY_SEE, $answers) as $viewer => $expected) {
            $id = $this->recordOfRep($record); // a fresh one, because the last viewer may have changed or deleted it
            $status = $this->as($this->{$viewer})->json($method, $this->path($uri, $id), $body)->status();
            $this->assertSame($expected, $status, "Unexpected answer for {$viewer}.");
        }
    }

    #[Test]
    public function the_matrix_above_covers_every_route_for_a_single_record(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => preg_match('#^api/.*\{(company|contact|deal|activity|quote)\}#', $route->uri()))
            ->map(fn (RoutingRoute $route) => $route->methods()[0].' '.substr($route->uri(), 4));

        $this->assertEqualsCanonicalizing(array_keys(self::ENDPOINTS), $routes->values()->all());
    }

    #[Test]
    public function a_hidden_record_answers_exactly_like_a_missing_one(): void
    {
        foreach (self::ENDPOINTS as $route => [$record, $body]) {
            [$method, $uri] = explode(' ', $route);
            $id = $this->recordOfRep($record);
            $this->as($this->outsider);

            $hidden = $this->json($method, $this->path($uri, $id), $body)->assertNotFound()->json('message');
            $missing = $this->json($method, $this->path($uri, 999_999), $body)->assertNotFound()->json('message');

            // Otherwise the difference tells an outsider which ids exist.
            $this->assertSame(str_replace('999999', '#', $missing), preg_replace('/\b'.$id.'\b/', '#', $hidden), $route);
        }
    }

    public static function viewers(): array
    {
        return [
            'rep' => ['rep', ['rep']],
            'colleague' => ['colleague', ['colleague']],
            'manager' => ['manager', ['manager', 'rep', 'colleague']],
            'other manager' => ['otherManager', ['otherManager', 'outsider']],
            'outsider' => ['outsider', ['outsider']],
            'admin' => ['admin', ['admin', 'manager', 'rep', 'colleague', 'otherManager', 'outsider']],
        ];
    }

    #[Test]
    #[DataProvider('viewers')]
    public function lists_counts_board_and_reports_only_contain_what_the_viewer_may_see(string $viewer, array $visible): void
    {
        $ids = $this->recordsForEveryone();
        $expect = fn (string $type) => array_map(fn (string $owner) => $ids[$owner][$type], $visible);
        $this->as($this->{$viewer});

        foreach (['companies', 'contacts', 'deals', 'activities', 'quotes'] as $type) {
            $response = $this->getJson("/api/{$type}")->assertOk()->assertJsonPath('meta.total', count($visible));
            $this->assertEqualsCanonicalizing($expect($type), $response->json('data.*.id'), $type);
        }

        $board = $this->getJson('/api/deals/board')->assertOk();
        $this->assertEqualsCanonicalizing($expect('deals'), $board->json('data.*.deals.*.id'));
        $this->assertSame(count($visible), array_sum($board->json('data.*.count')));

        $this->getJson('/api/activities/counts')->assertJsonPath('data', ['overdue' => count($visible), 'today' => 0, 'upcoming' => 0]);

        $dashboard = $this->getJson('/api/reports/dashboard')->assertOk();
        $this->assertSame(count($visible), $dashboard->json('data.open_deals'));
        $this->assertSame(count($visible).'000.00', $dashboard->json('data.open_value'));
        $this->assertSame(count($visible), $dashboard->json('data.overdue_activities'));

        if ($this->{$viewer}->isRep()) {
            $this->getJson('/api/reports/team')->assertForbidden();
        } else {
            $this->assertEqualsCanonicalizing(
                array_map(fn (string $owner) => $this->{$owner}->id, $visible),
                $this->getJson('/api/reports/team')->assertOk()->json('data.*.user.id'),
            );
        }
    }

    #[Test]
    public function filters_and_search_cannot_widen_what_a_rep_sees(): void
    {
        $company = $this->company($this->outsider, ['name' => 'Secret Industries']);
        $contact = Contact::factory()->create(['company_id' => $company->id, 'name' => 'Secret person']);
        $deal = $this->deal($company, attributes: ['title' => 'Secret deal']);
        $this->activity($company, ['deal_id' => $deal->id]);
        $quote = $this->draft($deal, $this->outsider);

        $this->as($this->rep);
        foreach ([
            '/api/companies?search=Secret', "/api/companies?owner_id={$this->outsider->id}",
            '/api/contacts?search=Secret', "/api/contacts?company_id={$company->id}", '/api/contacts?search='.urlencode($contact->email),
            '/api/deals?search=Secret', "/api/deals?owner_id={$this->outsider->id}", "/api/deals?company_id={$company->id}",
            "/api/activities?company_id={$company->id}", "/api/activities?deal_id={$deal->id}", "/api/activities?user_id={$this->outsider->id}",
            '/api/quotes?search=Secret', "/api/quotes?search={$quote['number']}", "/api/quotes?deal_id={$deal->id}",
        ] as $url) {
            $this->assertSame([], $this->getJson($url)->assertOk()->json('data'), $url);
        }

        foreach (['search=Secret', "owner_id={$this->outsider->id}"] as $query) {
            $this->assertSame(0, array_sum($this->getJson("/api/deals/board?{$query}")->assertOk()->json('data.*.count')));
        }
    }

    public static function idsInBodies(): array
    {
        return [
            'company owner, on create' => ['POST', 'companies', 'owner_id', 'user'],
            'company owner, on update' => ['PUT', 'companies/{company}', 'owner_id', 'user'],
            'contact company' => ['POST', 'contacts', 'company_id', 'company'],
            'deal company' => ['POST', 'deals', 'company_id', 'company'],
            'deal contact, on create' => ['POST', 'deals', 'contact_id', 'contact'],
            'deal contact, on update' => ['PUT', 'deals/{deal}', 'contact_id', 'contact'],
            'activity company' => ['POST', 'activities', 'company_id', 'company'],
            'activity deal, on create' => ['POST', 'activities', 'deal_id', 'deal'],
            'activity deal, on update' => ['PUT', 'activities/{activity}', 'deal_id', 'deal'],
            'quote deal' => ['POST', 'quotes', 'deal_id', 'deal'],
        ];
    }

    #[Test]
    #[DataProvider('idsInBodies')]
    public function a_foreign_id_in_the_body_is_refused_like_a_missing_one(string $method, string $uri, string $field, string $type): void
    {
        $own = $this->company();
        $ownDeal = $this->deal($own);
        $foreign = $this->company($this->outsider);
        $foreignId = match ($type) {
            'user' => $this->outsider->id,
            'company' => $foreign->id,
            'contact' => Contact::factory()->create(['company_id' => $foreign->id])->id,
            'deal' => $this->deal($foreign)->id,
        };

        $url = strtr("/api/{$uri}", [
            '{company}' => $own->id, '{deal}' => $ownDeal->id, '{activity}' => $this->activity($own)->id,
        ]);
        // A body that is valid for any of these endpoints, apart from the field under test.
        $body = self::quotePayload([
            'name' => 'Name', 'title' => 'Title', 'subject' => 'Subject', 'value' => '1.00', 'due_at' => '2030-01-01T10:00:00Z',
            'type' => str_contains($uri, 'companies') ? 'lead' : 'call', 'company_id' => $own->id,
        ] + (str_contains($uri, 'quotes') ? ['deal_id' => $ownDeal->id] : []));

        $this->as($this->rep);
        $before = $this->snapshot();
        $errors = [];
        foreach (['foreign' => $foreignId, 'missing' => 999_999] as $key => $id) {
            $errors[$key] = $this->json($method, $url, [$field => $id] + $body)
                ->assertUnprocessable()->assertJsonValidationErrors($field)->json('errors');
        }

        $this->assertSame($errors['missing'], $errors['foreign'], 'The answer must not reveal that the record exists.');
        $this->assertSame([$field], array_keys($errors['foreign']), 'Nothing else in the body is wrong.');
        $this->assertSame($before, $this->snapshot());
    }

    #[Test]
    #[DataProvider('idsInBodies')]
    public function an_id_must_be_a_whole_number(string $method, string $uri, string $field, string $type): void
    {
        // "7.6" was checked as record 7, but a database rounds it and would have stored a link to record 8.
        $own = $this->company();
        $ownDeal = $this->deal($own);
        $ownContact = Contact::factory()->create(['company_id' => $own->id]);
        $id = ['user' => $this->rep, 'company' => $own, 'contact' => $ownContact, 'deal' => $ownDeal][$type]->id;
        $url = strtr("/api/{$uri}", [
            '{company}' => $own->id, '{deal}' => $ownDeal->id, '{activity}' => $this->activity($own)->id,
        ]);
        $body = self::quotePayload([
            'name' => 'Name', 'title' => 'Title', 'subject' => 'Subject', 'value' => '1.00', 'due_at' => '2030-01-01T10:00:00Z',
            'type' => str_contains($uri, 'companies') ? 'lead' : 'call', 'company_id' => $own->id,
        ]);

        foreach (["{$id}.6", $id + 0.6, 'abc', [$id], true] as $value) {
            $this->as($this->rep)->json($method, $url, [$field => $value] + $body)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    #[Test]
    public function everything_under_a_company_must_belong_to_that_company(): void
    {
        // Both companies are the rep's own, so this is about consistency, not visibility.
        [$first, $second] = [$this->company(), $this->company()];
        $contact = Contact::factory()->create(['company_id' => $second->id]);
        $deal = $this->deal($second);
        $activity = ['company_id' => $first->id, 'type' => 'call', 'subject' => 'Call', 'due_at' => '2030-01-01T10:00:00Z', 'deal_id' => $deal->id];

        $this->as($this->rep);
        $this->postJson('/api/deals', ['company_id' => $first->id, 'title' => 'Deal', 'value' => 1, 'contact_id' => $contact->id])
            ->assertJsonValidationErrors('contact_id');
        $this->putJson("/api/deals/{$this->deal($first)->id}", ['title' => 'Deal', 'value' => 1, 'contact_id' => $contact->id])
            ->assertJsonValidationErrors('contact_id');
        $this->postJson('/api/activities', $activity)->assertJsonValidationErrors('deal_id');
        $this->putJson("/api/activities/{$this->activity($first)->id}", $activity)->assertJsonValidationErrors('deal_id');
    }

    #[Test]
    public function a_manager_loses_access_when_a_rep_moves_to_another_team(): void
    {
        $company = $this->company();
        $this->as($this->manager)->getJson("/api/companies/{$company->id}")->assertOk();

        $this->rep->update(['manager_id' => $this->otherManager->id]);

        $this->as($this->manager)->getJson("/api/companies/{$company->id}")->assertNotFound();
        $this->as($this->otherManager)->getJson("/api/companies/{$company->id}")->assertOk();
    }

    /** Creates a record under one of the rep's companies and returns its id. */
    private function recordOfRep(string $record): int
    {
        [$type, $state] = explode(':', $record) + [1 => null];

        return match ($type) {
            'company' => $this->company()->id,
            'contact' => Contact::factory()->create(['company_id' => $this->company()->id])->id,
            'deal' => $this->deal()->id,
            'activity' => $this->activity(attributes: ['completed_at' => $state === 'done' ? now() : null])->id,
            'quote' => $this->quoteIn($state)['id'],
        };
    }

    /** One company with one of everything for each user. */
    private function recordsForEveryone(): array
    {
        $ids = [];
        foreach (['admin', 'manager', 'rep', 'colleague', 'otherManager', 'outsider'] as $name) {
            /** @var User $owner */
            $owner = $this->{$name};
            $company = $this->company($owner);
            $deal = $this->deal($company, 'qualified');
            $ids[$name] = [
                'companies' => $company->id,
                'contacts' => Contact::factory()->create(['company_id' => $company->id])->id,
                'deals' => $deal->id,
                'activities' => $this->activity($company, ['due_at' => now()->subDay()])->id,
                'quotes' => $this->draft($deal, $owner)['id'],
            ];
        }
        $this->assertSame(6, Company::count());

        return $ids;
    }

    private function path(string $uri, int $id): string
    {
        return '/api/'.preg_replace('/\{\w+\}/', (string) $id, $uri);
    }
}
