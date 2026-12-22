<?php

namespace App\Services\Setup;

use App\Exceptions\ConflictException;
use App\Models\Choice;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Setting;
use App\Models\Stage;
use App\Models\User;
use App\Services\Deals\DealService;
use App\Support\Setup;
use Illuminate\Support\Facades\DB;

/** Changes to the setup. Nothing here leaves a record without a valid stage or type: what is deleted is replaced first. */
class SetupService
{
    /** The names of the business form and the settings behind them. */
    private const BUSINESS = [
        'seller_name' => 'seller.name',
        'seller_details' => 'seller.details',
        'currency' => 'currency',
        'discount_rep' => 'discount_limits.rep',
        'discount_manager' => 'discount_limits.manager',
    ];

    public function __construct(private readonly Setup $setup, private readonly DealService $deals) {}

    // ---- Stages

    public function saveStage(array $data, ?Stage $stage = null): void
    {
        DB::transaction(function () use ($data, $stage) {
            $stage ??= new Stage([
                'key' => Stage::newKey($data['name'], Stage::withTrashed()->pluck('key')->all()),
                'position' => (int) Stage::max('position') + 1,
            ]);
            $stage->fill(['name' => Stage::names($data['name'], $stage->name)] + $data)->save();

            // A sent quote can bring a deal to one stage only.
            if ($stage->on_quote_sent) {
                Stage::whereKeyNot($stage->id)->update(['on_quote_sent' => false]);
                $this->setup->forget();
            }
        });
    }

    /** @param  string|null  $moveTo  key of the stage that takes over the deals */
    public function deleteStage(Stage $stage, ?string $moveTo, User $user): void
    {
        if (! $stage->isOpen()) {
            throw new ConflictException(__('messages.setup.fixed', ['name' => $stage->text()]));
        }
        if ($this->setup->openStages()->count() === 1) {
            throw new ConflictException(__('messages.setup.last_stage'));
        }

        DB::transaction(function () use ($stage, $moveTo, $user) {
            if (Deal::where('stage', $stage->key)->exists()) {
                $target = $this->setup->openStages()->where('key', '!=', $stage->key)->firstWhere('key', $moveTo)
                    ?? throw new ConflictException(__('messages.setup.in_use', ['name' => $stage->text()]));
                $this->moveDeals($stage, $target, $user);
            }
            $stage->delete();
        });
    }

    /** Through the deal service, so the history of each deal shows what happened. */
    public function moveDeals(Stage $from, Stage $to, User $user): void
    {
        Deal::where('stage', $from->key)->eachById(fn (Deal $deal) => $this->deals->move($deal, $to->key, $user));
    }

    // ---- Types of clients and follow-ups

    public function saveChoice(array $data, ?Choice $choice = null): void
    {
        $choice ??= new Choice([
            'list' => $data['list'],
            'key' => Choice::newKey($data['name'], $this->setup->choices($data['list'])->pluck('key')->all()),
            'position' => (int) Choice::max('position') + 1,
        ]);
        $choice->fill(['name' => Choice::names($data['name'], $choice->name)])->save();
    }

    public function deleteChoice(Choice $choice, ?string $moveTo): void
    {
        $others = $this->setup->choices($choice->list)->where('key', '!=', $choice->key);

        if ($choice->isFixed() || $others->isEmpty()) {
            throw new ConflictException(__('messages.setup.fixed', ['name' => $choice->text()]));
        }

        DB::transaction(function () use ($choice, $others, $moveTo) {
            if ($choice->records()->exists()) {
                $target = $others->firstWhere('key', $moveTo) ?? throw new ConflictException(__('messages.setup.in_use', ['name' => $choice->text()]));
                $choice->records()->update(['type' => $target->key]);
            }
            $choice->delete();
        });
    }

    // ---- Custom fields

    public function saveField(array $data, ?CustomField $field = null): void
    {
        $field ??= new CustomField([
            'entity' => $data['entity'],
            'type' => $data['type'],
            'key' => CustomField::newKey($data['name'], $this->setup->fields($data['entity'])->pluck('key')->all(), 40),
            'position' => (int) CustomField::max('position') + 1,
        ]);

        $field->fill([
            'name' => CustomField::names($data['name'], $field->name),
            'required' => $data['required'] ?? $field->required,
            'options' => $field->type === 'choice' ? $this->options($data['options'], $field->options ?? []) : null,
            'from_template' => false, // somebody looked after it, so no template may take it away
        ])->save();
    }

    /** Known options keep their key, so records follow a changed name. */
    private function options(array $typed, array $current): array
    {
        $known = array_column($current, 'name', 'key');
        $taken = array_keys($known);

        return array_map(function (array $option) use ($known, &$taken) {
            $key = $option['key'] ?? null;
            if (! isset($known[$key])) {
                $taken[] = $key = CustomField::newKey($option['name'], $taken, 40);
            }

            return ['key' => $key, 'name' => CustomField::names($option['name'], $known[$key] ?? null)];
        }, array_values($typed));
    }

    /** Deletes the field together with everything that was entered in it. */
    public function deleteField(CustomField $field): void
    {
        DB::transaction(function () use ($field) {
            $field->records()->eachById(function ($record) use ($field) {
                $record->timestamps = false;
                $record->update(['custom' => array_diff_key($record->custom, [$field->key => true]) ?: null]);
            });
            $field->delete();
        });
    }

    // ---- Order, for all three

    /** @param  class-string<Stage|Choice|CustomField>  $model */
    public function reorder(string $model, array $ids): void
    {
        DB::transaction(function () use ($model, $ids) {
            foreach (array_values($ids) as $position => $id) {
                $model::whereKey($id)->update(['position' => $position]);
            }
        });
        $this->setup->forget();
    }

    // ---- Business details

    public function saveBusiness(array $data): void
    {
        foreach (self::BUSINESS as $name => $key) {
            Setting::updateOrCreate(['key' => $key], ['value' => (string) ($data[$name] ?? '')]);
        }
        $this->setup->forget();
    }

    // ---- What the Customize page shows on top of the setup itself

    public function details(): array
    {
        $openStages = $this->setup->openStages()->pluck('key')->all();

        return [
            'usage' => [
                'stages' => (object) Deal::selectRaw('stage, COUNT(*) as total')->groupBy('stage')->toBase()->pluck('total', 'stage')->all(),
                ...array_map(fn (string $model) => (object) $model::selectRaw('type, COUNT(*) as total')->groupBy('type')->toBase()->pluck('total', 'type')->all(), Choice::LISTS),
                'fields' => (object) CustomField::all()->mapWithKeys(fn (CustomField $field) => [$field->id => $field->records()->count()])->all(),
            ],
            'business' => array_map(fn (string $key) => $this->setup->setting($key), self::BUSINESS),
            'templates' => collect(config('templates'))->map(fn (array $template, string $key) => [
                'key' => $key,
                'active' => $openStages === array_keys($template['stages']),
                'name' => $template['name'],
                'about' => $template['about'],
                'stages' => array_values(array_map(fn (array $stage) => $stage['name'], $template['stages'])),
                'fields' => collect($template['fields'])->flatten(1)->pluck('name')->all(),
            ])->values()->all(),
        ];
    }
}
