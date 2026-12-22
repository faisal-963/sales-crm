<?php

namespace Tests\Feature;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;
use App\Support\Bidi;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The API answers in the language of Accept-Language; stored data and codes stay as they are. */
class LocalizationTest extends CrmTestCase
{
    #[Test]
    public function validation_messages_follow_the_requested_language(): void
    {
        $this->as($this->rep)->arabic()->postJson('/api/companies', ['email' => 'nobody'])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'حقل الاسم مطلوب.')
            ->assertJsonPath('errors.email.0', 'صيغة البريد الإلكتروني غير صحيحة.');

        $this->arabic()->postJson('/api/quotes', self::quotePayload(['deal_id' => $this->deal()->id, 'items' => [['quantity' => 0]]]))
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'items.0.description' => ['حقل البيان مطلوب.'],
                'items.0.quantity' => ['يجب ألا تقل قيمة الكمية عن 1.'],
                'items.0.unit_price' => ['حقل سعر الوحدة مطلوب.'],
            ]);

        $this->withHeader('Accept-Language', 'en')->postJson('/api/contacts', [])->assertUnprocessable()
            ->assertJsonPath('errors.company_id.0', 'The client field is required.');
    }

    #[Test]
    public function refusals_follow_the_requested_language(): void
    {
        $deal = $this->deal();
        $this->draft($deal);

        $this->as($this->rep)->arabic()->deleteJson("/api/deals/{$deal->id}")->assertConflict()
            ->assertJsonPath('message', __('messages.deals.has_quotes', locale: 'ar'));
        $this->arabic()->postJson("/api/deals/{$deal->id}/move", ['stage' => 'lost'])->assertUnprocessable()
            ->assertJsonPath('errors.lost_reason.0', 'يرجى ذكر سبب خسارة الصفقة.');

        $quote = $this->quoteIn('sent');
        $this->as($this->rep)->arabic()->postJson("/api/quotes/{$quote['id']}/submit")->assertConflict()
            ->assertJsonPath('message', 'لا يمكن تنفيذ هذا الإجراء لأن حالة العرض: مُرسل.');
    }

    #[Test]
    public function login_errors_follow_the_requested_language(): void
    {
        $this->arabic()->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'البريد الإلكتروني أو كلمة المرور غير صحيحة.');

        User::factory()->create(['email' => 'left@example.com', 'password' => Hash::make('secret123'), 'is_active' => false]);
        $this->arabic()->postJson('/api/login', ['email' => 'left@example.com', 'password' => 'secret123'])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'تم إيقاف هذا الحساب.');
    }

    /** @return iterable<string, array{string}> */
    public static function otherLanguages(): iterable
    {
        yield 'a language we do not have' => ['fr-FR,fr;q=0.9'];
        yield 'nonsense' => ['???'];
        yield 'nothing' => [''];
    }

    #[Test, DataProvider('otherLanguages')]
    public function an_unknown_language_falls_back_to_english(string $header): void
    {
        $this->as($this->rep)->withHeader('Accept-Language', $header)->postJson('/api/companies', [])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name field is required.');
    }

    #[Test]
    public function browser_language_lists_are_understood(): void
    {
        $this->as($this->rep)->withHeader('Accept-Language', 'ar-SY,ar;q=0.9,en;q=0.8')->postJson('/api/companies', [])
            ->assertJsonPath('errors.name.0', 'حقل الاسم مطلوب.');
    }

    #[Test]
    public function both_languages_have_exactly_the_same_messages_and_placeholders(): void
    {
        [$en, $ar] = array_map(fn (string $locale) => Arr::dot(require lang_path("{$locale}/messages.php")), ['en', 'ar']);

        $this->assertSame(array_keys($en), array_keys($ar));

        foreach ($en as $key => $text) {
            $placeholders = fn (string $text) => tap(preg_match_all('/:[a-z_]+/', $text, $m) ? $m[0] : [], sort(...));
            $this->assertSame($placeholders($text), $placeholders($ar[$key]), $key);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar[$key], $key);
        }

        foreach (QuoteStatus::cases() as $status) {
            $this->assertArrayHasKey("quotes.status.{$status->value}", $en);
        }
    }

    #[Test]
    public function codes_in_the_api_do_not_depend_on_the_language(): void
    {
        $this->deal(stage: 'negotiation');

        $english = $this->as($this->rep)->getJson('/api/deals/board')->assertOk()->json();

        $this->assertSame($english, $this->arabic()->getJson('/api/deals/board')->assertOk()->json());
    }

    #[Test]
    public function the_pdf_follows_the_requested_language(): void
    {
        $quote = $this->quoteIn('draft');

        foreach (['en', 'ar'] as $locale) {
            $response = $this->as($this->rep)->withHeader('Accept-Language', $locale)->get("/api/quotes/{$quote['id']}/pdf")
                ->assertOk()->assertHeader('content-type', 'application/pdf')->assertDownload("{$quote['number']}.pdf");

            // The text itself is compressed, but the document title is not: "Quote" or "عرض سعر", in UTF-16.
            $title = "\xFE\xFF".mb_convert_encoding(__('messages.pdf.quote', locale: $locale), 'UTF-16BE', 'UTF-8');
            $this->assertStringContainsString($title, $response->getContent());
            // Only the used characters are embedded.
            $this->assertLessThan(60_000, strlen($response->getContent()));
        }
    }

    #[Test]
    public function the_arabic_pdf_is_laid_out_in_arabic_and_keeps_customer_data(): void
    {
        $company = $this->company(attributes: ['name' => 'شركة الأفق للتجارة', 'city' => 'Dubai']);
        $quote = $this->quoteIn('draft', $this->deal($company));
        $model = Quote::with(['items', 'company', 'deal.contact', 'creator'])->find($quote['id']);

        app()->setLocale('ar');
        $view = $this->view('pdf.quote', ['quote' => $model]);

        $view->assertSeeInOrder(['عرض سعر', $quote['number'], 'مسودة', 'مقدَّم إلى', 'شركة الأفق للتجارة', 'Dubai', 'البيان', 'Desk', '200.00', 'الخصم', '15.00%', '-30.00', 'الإجمالي', '170.00']);
        $view->assertDontSee('DRAFT')->assertDontSee('messages.pdf');
    }

    #[Test]
    public function brackets_and_full_stops_stay_on_their_side_in_mixed_text(): void
    {
        [$ltr, $rtl] = ["\u{200E}", "\u{200F}"];

        $this->assertSame("{$ltr}Demo Co.{$ltr}", Bidi::text('Demo Co.'));
        $this->assertSame("{$rtl}مكتب Desk (160 cm){$ltr} أبيض{$rtl}", Bidi::text('مكتب Desk (160 cm) أبيض'));
        $this->assertSame("{$ltr}Chair لارا (أسود){$rtl} XL{$ltr}", Bidi::text('Chair لارا (أسود) XL'));
        $this->assertSame($ltr.$ltr, Bidi::text(null));
    }

    private function arabic(): static
    {
        return $this->withHeader('Accept-Language', 'ar');
    }
}
