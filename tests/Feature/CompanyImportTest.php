<?php

namespace Tests\Feature;

use App\Models\Company;
use PHPUnit\Framework\Attributes\Test;

/** Clients from a CSV file: a preview first, then only the lines without a problem. */
class CompanyImportTest extends CrmTestCase
{
    #[Test]
    public function the_preview_explains_every_line_and_saves_nothing(): void
    {
        $this->company(attributes: ['name' => 'Cedar', 'phone' => '+961 1 234 567']);
        $before = $this->snapshot();

        $rows = $this->as($this->rep)->preview(<<<'CSV'
            Name,City,Email,Phone
            Atlas,Amman,info@atlas.example,
            cedar,Beirut,,
            Other name,,,961-1-234567
            Atlas,,,
            ,Cairo,,
            Delta,,not an email,
            CSV)->assertOk()->json('data');

        $this->assertSame([2, 3, 4, 5, 6, 7], array_column($rows, 'line'));
        $this->assertSame('Atlas', $rows[0]['data']['name']);
        $this->assertNull($rows[0]['problem']);
        foreach ([1, 2, 3] as $duplicate) {
            $this->assertSame(__('messages.companies.import_duplicate'), $rows[$duplicate]['problem']);
        }
        $this->assertStringContainsString('name', $rows[4]['problem']);
        $this->assertStringContainsString('email', $rows[5]['problem']);
        $this->assertSame($before, $this->snapshot());
    }

    #[Test]
    public function saving_adds_the_good_lines_as_leads_of_the_user(): void
    {
        $this->as($this->rep)->postJson('/api/companies/import', ['csv' => "\u{FEFF}الاسم;المدينة;الموقع;عمود آخر\r\nأطلس;عمّان;atlas.example;x\r\n;حلب;;\r\n\"دلتا; فرع 2\";;;\r\n"])
            ->assertCreated()->assertJsonPath('data.added', 2);

        [$atlas, $delta] = Company::orderBy('id')->get()->all();
        $this->assertSame(['أطلس', 'عمّان', 'https://atlas.example', 'lead', $this->rep->id], [$atlas->name, $atlas->city, $atlas->website, $atlas->type, $atlas->owner_id]);
        $this->assertSame('دلتا; فرع 2', $delta->name);
    }

    #[Test]
    public function somebody_elses_client_is_not_given_away(): void
    {
        $this->company($this->outsider, ['name' => 'Cedar']);

        $this->as($this->rep)->preview("Name\nCedar")->assertJsonPath('data.0.problem', null);
    }

    #[Test]
    public function a_file_without_a_name_column_or_with_too_many_lines_is_refused(): void
    {
        $this->as($this->rep);

        $this->preview("City,Phone\nHoms,1")->assertJsonValidationErrors('csv');
        $this->preview("Name\n".implode("\n", range(1, 1001)))->assertJsonValidationErrors('csv');
        $this->assertDatabaseEmpty('companies');
    }

    private function preview(string $csv)
    {
        return $this->postJson('/api/companies/import/preview', ['csv' => $csv]);
    }
}
