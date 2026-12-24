<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Deal;
use App\Models\Product;
use App\Models\User;
use App\Services\Deals\DealService;
use App\Services\Quotes\QuoteService;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Fictional demo data. Deals and quotes go through the real services with the clock set back,
 * so their history, dates and totals are exactly what the app itself would have produced.
 */
class DatabaseSeeder extends Seeder
{
    /** The price list, in cents. */
    private const PRODUCTS = [
        'Reception desk, curved' => 480000,
        'Waiting chair' => 21500,
        'Office desk, 160 cm' => 34000,
        'Meeting table, 8 seats' => 92000,
        'Filing cabinet' => 18500,
        'Shelf unit, 5 levels' => 14500,
        'Terrace table' => 32000,
        'Outdoor armchair' => 11500,
        'Parasol, 3 m' => 28000,
        'Modular office unit' => 720000,
        'Delivery and assembly' => 65000,
        'Installation' => 95000,
    ];

    private DealService $deals;

    private QuoteService $quotes;

    public function run(DealService $deals, QuoteService $quotes): void
    {
        // Safe to run again (the Docker container seeds on every start).
        if (User::where('email', 'admin@example.com')->exists()) {
            return;
        }

        $this->deals = $deals;
        $this->quotes = $quotes;

        foreach (self::PRODUCTS as $name => $price) {
            Product::create(['name' => $name, 'unit_price' => $price]);
        }

        // One account per role; every password is "password".
        $admin = $this->user('Demo Admin', 'admin@example.com', 'admin');
        $manager = $this->user('Mona Manager', 'manager@example.com', 'manager');
        $rep = $this->user('Rami Rep', 'rep@example.com', 'rep', $manager);
        $rep2 = $this->user('Sara Sales', 'rep2@example.com', 'rep', $manager);

        $cedar = $this->company($rep, 'Cedar Interiors', 'Interior design', 'Beirut', 'Nadia Haddad', 'Purchasing manager');
        $atlas = $this->company($rep, 'Atlas Office Supplies', 'Retail', 'Amman', 'Omar Saleh', 'Owner');
        $delta = $this->company($rep, 'Delta Clinics', 'Healthcare', 'Cairo', 'Dr. Hala Nour', 'Operations director');
        $north = $this->company($rep2, 'Northwind Hotels', 'Hospitality', 'Dubai', 'Karim Aziz', 'Procurement lead');
        $olive = $this->company($rep2, 'Olive Grove Foods', 'Food production', 'Homs', 'Lama Issa', 'General manager');
        $harbor = $this->company($rep2, 'Harbor Logistics', 'Logistics', 'Latakia', 'Fadi Mansour', 'IT manager');
        $summit = $this->company($manager, 'Summit Construction', 'Construction', 'Riyadh', 'Yousef Al-Amin', 'CEO');
        $this->company($admin, 'Bluebird Partners', 'Consulting', 'Istanbul', 'Elif Kaya', 'Partner manager', 'partner');

        // Closed over the last months: the dashboard's history.
        $this->closedDeal($atlas, 'Shop shelving, phase 1', 6200, 150, 118, 'won');
        $this->closedDeal($north, 'Lobby furniture', 14800, 140, 92, 'won');
        $this->closedDeal($olive, 'Packing line spare parts', 3900, 95, 66, 'won');
        $this->closedDeal($delta, 'Waiting room refit', 8700, 80, 45, 'lost', 'Chose a cheaper supplier');
        $this->closedDeal($cedar, 'Showroom samples', 2100, 60, 33, 'won');
        $this->closedDeal($harbor, 'Warehouse scanners', 11200, 55, 20, 'lost', 'Project postponed to next year');
        $this->closedDeal($atlas, 'Shop shelving, phase 2', 7400, 40, 6, 'won');

        // Open pipeline.
        $this->openDeal($cedar, 'Hotel suite furnishing', 18500, 30, ['qualified'], closesIn: 25);
        $this->openDeal($atlas, 'Back office desks', 5600, 9, [], closesIn: 40);
        $clinic = $this->openDeal($delta, 'New branch reception', 12400, 26, ['qualified', 'proposal'], closesIn: 12);
        $resort = $this->openDeal($north, 'Resort terrace set', 32000, 45, ['qualified', 'proposal', 'negotiation'], closesIn: -4);
        $this->openDeal($olive, 'Cold room upgrade', 9800, 14, ['qualified'], closesIn: 30);
        $this->openDeal($harbor, 'Dispatch office fit-out', 7300, 5, [], closesIn: 50);
        $tower = $this->openDeal($summit, 'Site office package', 27500, 22, ['qualified', 'proposal'], closesIn: 18);

        // One quote in each interesting state.
        $sent = $this->quote($clinic, $rep, 5, [['Reception desk, curved', 1, 480000], ['Waiting chair', 24, 21500], ['Installation', 1, 95000]]);
        $this->quotes->submit($sent, $rep);
        $this->quotes->send($sent, $rep);

        // 18% is above a rep's limit: this one waits for the manager.
        $pending = $this->quote($resort, $rep2, 18, [['Terrace table', 40, 32000], ['Outdoor armchair', 160, 11500], ['Parasol, 3 m', 20, 28000]]);
        $this->quotes->submit($pending, $rep2);

        $this->quote($tower, $manager, 0, [['Modular office unit', 3, 720000], ['Delivery and assembly', 3, 65000]]);

        $this->activities($cedar, $atlas, $clinic, $resort, $tower, $olive);
    }

    private function user(string $name, string $email, string $role, ?User $manager = null): User
    {
        return User::create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'manager_id' => $manager?->id,
        ]);
    }

    private function company(User $owner, string $name, string $industry, string $city, string $contact, string $jobTitle, string $type = 'lead'): Company
    {
        $domain = str($name)->slug().'.example';

        $company = Company::create([
            'owner_id' => $owner->id, 'name' => $name, 'type' => $type, 'industry' => $industry, 'city' => $city,
            'email' => "info@{$domain}", 'website' => "https://{$domain}",
        ]);
        $company->contacts()->create([
            'name' => $contact, 'job_title' => $jobTitle,
            'email' => str($contact)->replace('Dr. ', '')->before(' ')->lower()."@{$domain}",
        ]);

        return $company;
    }

    /** @param  list<string>  $stages  stages passed through after "new", a few days apart */
    private function openDeal(Company $company, string $title, int $value, int $createdDaysAgo, array $stages, int $closesIn): Deal
    {
        $deal = $this->daysAgo($createdDaysAgo, fn () => $this->deals->create($company, [
            'title' => $title,
            'value' => $value * 100,
            'contact_id' => $company->contacts()->value('id'),
            'expected_close_date' => today()->addDays($createdDaysAgo + $closesIn),
        ], $company->owner));

        foreach ($stages as $i => $stage) {
            $daysAgo = intdiv($createdDaysAgo * (count($stages) - $i), count($stages) + 1);
            $deal = $this->daysAgo($daysAgo, fn () => $this->deals->move($deal, $stage, $company->owner));
        }

        return $deal;
    }

    private function closedDeal(Company $company, string $title, int $value, int $createdDaysAgo, int $closedDaysAgo, string $result, ?string $reason = null): void
    {
        $deal = $this->daysAgo($createdDaysAgo, fn () => $this->deals->create($company, [
            'title' => $title,
            'value' => $value * 100,
            'expected_close_date' => today()->addDays($createdDaysAgo - $closedDaysAgo),
        ], $company->owner));

        $middle = intdiv($createdDaysAgo + $closedDaysAgo, 2);
        $deal = $this->daysAgo($middle, fn () => $this->deals->move($deal, 'proposal', $company->owner));
        $this->daysAgo($closedDaysAgo, fn () => $this->deals->move($deal, $result, $company->owner, $reason));
    }

    /** @param  list<array{string, int, int}>  $items  description, quantity, unit price in cents */
    private function quote(Deal $deal, User $user, int $discountPercent, array $items)
    {
        return $this->quotes->create($deal, [
            'discount_bp' => $discountPercent * 100,
            'tax_bp' => 500,
            'valid_until' => today()->addDays(30)->toDateString(),
            'notes' => "Prices include delivery.\n50% on order, 50% on completion.",
            'items' => array_map(fn (array $item) => array_combine(['description', 'quantity', 'unit_price'], $item), $items),
        ], $user);
    }

    private function activities(Company $cedar, Company $atlas, Deal $clinic, Deal $resort, Deal $tower, Company $olive): void
    {
        $add = fn (Company $company, string $type, string $subject, Carbon $due, ?Deal $deal = null, ?string $outcome = null) => $company->activities()->create([
            'user_id' => $company->owner_id, 'deal_id' => $deal?->id, 'type' => $type, 'subject' => $subject, 'due_at' => $due,
            'completed_at' => $outcome ? $due : null, 'outcome' => $outcome,
        ]);

        $add($cedar, 'call', 'Confirm fabric samples arrived', now()->subDays(2)->setTime(10, 0));
        $add($resort->company, 'email', 'Send revised terrace layout', now()->subDay()->setTime(15, 30), $resort);
        $add($clinic->company, 'call', 'Follow up on the reception quote', today()->setTime(23, 0), $clinic);
        $add($olive, 'meeting', 'Site visit: cold room', today()->setTime(23, 30));
        $add($atlas, 'task', 'Prepare desk catalogue', now()->addDays(2)->setTime(9, 0));
        $add($tower->company, 'meeting', 'Review the office package with the CEO', now()->addDays(4)->setTime(11, 0), $tower);
        $add($clinic->company, 'meeting', 'Measured the new branch', now()->subDays(8)->setTime(12, 0), $clinic, 'Measurements done. They want a curved desk.');
        $add($cedar, 'call', 'Introduction call', now()->subDays(20)->setTime(14, 0), null, 'Interested in a full suite. Sent the catalogue.');
    }

    /** Runs something with the clock set back. */
    private function daysAgo(int $days, Closure $callback): mixed
    {
        Carbon::setTestNow(now()->subDays($days));

        try {
            return $callback();
        } finally {
            Carbon::setTestNow();
        }
    }
}
