<?php

namespace Tests\Feature;

use App\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Discounts above the submitter's limit need someone with a higher one: rep 10%, manager 25%, admin 100%. */
class QuoteApprovalTest extends CrmTestCase
{
    public static function submissions(): array
    {
        return [
            'rep without discount' => ['rep', '0', 'approved'],
            'rep at the limit' => ['rep', '10', 'approved'],
            'rep just above' => ['rep', '10.01', 'pending_approval'],
            'manager at the limit' => ['manager', '25', 'approved'],
            'manager just above' => ['manager', '25.01', 'pending_approval'],
            'admin gives everything' => ['admin', '100', 'approved'],
        ];
    }

    #[Test]
    #[DataProvider('submissions')]
    public function a_discount_within_the_submitters_limit_is_approved_at_once(string $by, string $discount, string $status): void
    {
        $this->freezeSecond();
        $quote = $this->draft($this->deal(), $this->{$by}, ['discount_percent' => $discount]);

        $this->postJson("/api/quotes/{$quote['id']}/submit")->assertOk()
            ->assertJsonPath('data.status', $status)
            ->assertJsonPath('data.submitted_by.id', $this->{$by}->id)
            ->assertJsonPath('data.approved_by', null)
            ->assertJsonPath('data.approved_at', $status === 'approved' ? now()->toIso8601String() : null);
    }

    #[Test]
    public function the_limit_of_the_submitter_counts_not_of_the_author(): void
    {
        $quote = $this->draft($this->deal(), $this->rep, ['discount_percent' => '20']);

        $this->as($this->manager)->postJson("/api/quotes/{$quote['id']}/submit")->assertJsonPath('data.status', 'approved');
    }

    #[Test]
    public function limits_with_decimals_are_not_cut_off(): void
    {
        // 19.99 × 100 is 1998.9999… as a float, which must not become 19.98%.
        config(['crm.discount_limits.manager' => 19.99]);

        $this->assertSame(1999, Role::Manager->discountLimit());
        $this->as($this->manager)->getJson('/api/me')->assertJsonPath('data.discount_limit', 19.99);
    }

    /** A rep's request: may the manager and the admin decide on it? */
    public static function approvals(): array
    {
        return [
            'within the managers limit' => ['25', true],
            'just above the managers limit' => ['25.01', false],
        ];
    }

    #[Test]
    #[DataProvider('approvals')]
    public function managers_decide_up_to_their_own_limit_and_admins_on_everything(string $discount, bool $managerMayDecide): void
    {
        $this->freezeSecond();
        foreach (['approve', 'reject'] as $action) {
            $url = fn () => '/api/quotes/'.$this->quoteIn('pending_approval', discount: $discount)['id']."/{$action}";
            $first = $url();

            $this->as($this->rep)->postJson($first, ['reason' => 'x'])->assertForbidden();
            $this->as($this->manager)->postJson($first, ['reason' => 'x'])->assertStatus($managerMayDecide ? 200 : 403);

            $second = $url();
            $this->as($this->admin)->postJson($second, ['reason' => 'x'])->assertOk()
                ->assertJsonPath('data.status', $action === 'approve' ? 'approved' : 'draft')
                ->assertJsonPath('data.approved_by.id', $action === 'approve' ? $this->admin->id : null)
                ->assertJsonPath('data.approved_at', $action === 'approve' ? now()->toIso8601String() : null);
        }
    }

    #[Test]
    public function nobody_decides_on_their_own_request(): void
    {
        $quote = $this->quoteIn('pending_approval');
        // Promoted in the meantime: 15% is now within their limit, but it is still their own request.
        $this->rep->update(['role' => Role::Manager, 'manager_id' => null]);
        $before = $this->snapshot();

        $this->as($this->rep);
        $this->postJson("/api/quotes/{$quote['id']}/approve")->assertForbidden();
        $this->postJson("/api/quotes/{$quote['id']}/reject", ['reason' => 'x'])->assertForbidden();
        $this->getJson('/api/quotes?awaiting_me=1')->assertJsonPath('meta.total', 0);
        $this->assertSame($before, $this->snapshot());
    }

    #[Test]
    public function a_manager_above_their_limit_needs_an_admin(): void
    {
        $quote = $this->draft($this->deal($this->company($this->manager)), $this->manager, ['discount_percent' => '30']);
        $this->postJson("/api/quotes/{$quote['id']}/submit")->assertJsonPath('data.status', 'pending_approval');

        $this->postJson("/api/quotes/{$quote['id']}/approve")->assertForbidden();
        $this->as($this->admin)->postJson("/api/quotes/{$quote['id']}/approve")->assertOk();
    }

    #[Test]
    public function the_rejection_reason_stays_until_the_next_submit(): void
    {
        $quote = $this->quoteIn('pending_approval');
        $url = "/api/quotes/{$quote['id']}";

        $this->as($this->manager);
        $this->postJson("{$url}/reject")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("{$url}/reject", ['reason' => 'Offer 12% instead'])->assertOk()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.rejection_reason', 'Offer 12% instead');

        $this->as($this->rep);
        $this->putJson($url, self::quotePayload(['discount_percent' => 12]))->assertOk()
            ->assertJsonPath('data.rejection_reason', 'Offer 12% instead');
        $this->postJson("{$url}/submit")->assertOk()
            ->assertJsonPath('data.status', 'pending_approval')->assertJsonPath('data.rejection_reason', null);
    }

    #[Test]
    public function awaiting_me_lists_only_what_the_user_can_decide_now(): void
    {
        $forManager = $this->quoteIn('pending_approval', discount: '25');
        $forAdmin = $this->quoteIn('pending_approval', discount: '30');
        $this->quoteIn('draft');
        $this->quoteIn('approved');
        $onLostDeal = $this->quoteIn('pending_approval');
        $this->postJson("/api/deals/{$onLostDeal['deal']['id']}/move", ['stage' => 'lost', 'lost_reason' => 'Price'])->assertOk();

        $awaiting = fn ($user) => $this->as($user)->getJson('/api/quotes?awaiting_me=1')->assertOk()->json('data.*.id');

        $this->assertSame([$forManager['id']], $awaiting($this->manager));
        $this->assertSame([$forAdmin['id'], $forManager['id']], $awaiting($this->admin));
        $this->assertSame([], $awaiting($this->rep));
        $this->assertSame([], $awaiting($this->otherManager));
    }
}
