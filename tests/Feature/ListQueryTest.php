<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Support\Setup;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** What all lists have in common: odd query strings, paging and a constant number of queries. */
class ListQueryTest extends CrmTestCase
{
    public static function filters(): array
    {
        return [
            'companies' => ['/api/companies', ['search', 'type', 'owner_id', 'page']],
            'contacts' => ['/api/contacts', ['search', 'company_id', 'page']],
            'deals' => ['/api/deals', ['search', 'stage', 'owner_id', 'company_id', 'page']],
            'board' => ['/api/deals/board', ['search', 'owner_id']],
            'activities' => ['/api/activities', ['status', 'type', 'company_id', 'deal_id', 'user_id', 'page']],
            'quotes' => ['/api/quotes', ['status', 'deal_id', 'search', 'awaiting_me', 'page']],
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function strange_filter_values_do_not_break_a_list(string $url, array $filters): void
    {
        $this->draft($this->deal());

        foreach ($filters as $filter) {
            foreach (["{$filter}[]=x", "{$filter}[a][b]=x", "{$filter}=", "{$filter}=%27%22%25_%5C", "{$filter}=-1"] as $query) {
                $this->assertSame(200, $this->getJson("{$url}?{$query}")->status(), "{$url}?{$query}");
            }
        }
    }

    #[Test]
    public function lists_have_25_rows_per_page_and_keep_the_filter_in_the_links(): void
    {
        $company = $this->company();
        Contact::factory()->count(26)->create(['company_id' => $company->id]);

        $first = $this->as($this->rep)->getJson("/api/contacts?company_id={$company->id}")->assertOk()
            ->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26);
        $this->getJson($first->json('links.next'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 26);
    }

    public static function lists(): array
    {
        return [['/api/companies'], ['/api/contacts'], ['/api/deals'], ['/api/deals/board'], ['/api/activities'], ['/api/quotes'], ['/api/reports/team']];
    }

    #[Test]
    #[DataProvider('lists')]
    public function the_number_of_queries_does_not_grow_with_the_number_of_rows(string $url): void
    {
        $this->addRows(2);
        $few = $this->countQueries($url);
        $this->addRows(10);

        $this->assertSame($few, $this->countQueries($url));
    }

    /** Companies with different owners and one of everything, so that no relation is shared between rows. */
    private function addRows(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $owner = [$this->rep, $this->colleague, $this->manager][$i % 3];
            $company = $this->company($owner);
            $contact = Contact::factory()->create(['company_id' => $company->id]);
            $deal = $this->deal($company, attributes: ['contact_id' => $contact->id]);
            $this->activity($company, ['deal_id' => $deal->id]);
            $quote = $this->draft($deal, $owner, ['discount_percent' => 15]);
            $this->postJson("/api/quotes/{$quote['id']}/submit")->assertOk();
        }
    }

    private function countQueries(string $url): int
    {
        $this->as($this->manager);
        app(Setup::class)->forget(); // every real request starts without it
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
