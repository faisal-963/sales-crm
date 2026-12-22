<?php

namespace App\Support;

use App\Models\Choice;
use App\Models\CustomField;
use App\Models\Setting;
use App\Models\Stage;
use Illuminate\Support\Collection;

/**
 * How this CRM is set up: stages, types, custom fields and business details. Almost every request needs
 * some of it, so each part is read once per request. The models call forget() when they change.
 */
class Setup
{
    private array $loaded = [];

    public function forget(): void
    {
        $this->loaded = [];
    }

    /** The stages in use, in order: the open ones first, then won and lost. @return Collection<int, Stage> */
    public function stages(): Collection
    {
        return $this->allStages()->reject(fn (Stage $stage) => $stage->trashed())->values();
    }

    /** @return Collection<int, Stage> */
    public function openStages(): Collection
    {
        return $this->stages()->filter(fn (Stage $stage) => $stage->isOpen())->values();
    }

    public function stage(string $key): Stage
    {
        return $this->allStages()->firstOrFail('key', $key);
    }

    /** @return Collection<int, Choice> */
    public function choices(string $list): Collection
    {
        return $this->once('choices', fn () => Choice::orderBy('position')->orderBy('id')->get()->groupBy('list'))->get($list, collect());
    }

    /** @return Collection<int, CustomField> */
    public function fields(string $entity): Collection
    {
        return $this->once('fields', fn () => CustomField::orderBy('position')->orderBy('id')->get()->groupBy('entity'))->get($entity, collect());
    }

    /** A value of config/crm.php, or what an admin replaced it with: setting('seller.name'). */
    public function setting(string $key): mixed
    {
        return $this->once('settings', fn () => Setting::pluck('value', 'key'))->get($key) ?? config("crm.{$key}");
    }

    /** What the screens need to draw labels, lists and forms. */
    public function toArray(): array
    {
        $choice = fn (Choice $choice) => $choice->only(['id', 'key', 'name']) + ['fixed' => $choice->isFixed()];

        return [
            'stages' => $this->allStages()->map(fn (Stage $stage) => $stage->only(['id', 'key', 'name', 'probability', 'on_quote_sent']) + [
                'open' => $stage->isOpen(),
                'deleted' => $stage->trashed(), // still needed to name it in the history of a deal
            ])->all(),
            'company_types' => $this->choices(Choice::COMPANY_TYPES)->map($choice)->all(),
            'activity_types' => $this->choices(Choice::ACTIVITY_TYPES)->map($choice)->all(),
            'fields' => collect(CustomField::ENTITIES)->map(
                fn (string $model, string $entity) => $this->fields($entity)->map->only(['id', 'key', 'name', 'type', 'options', 'required'])->all()
            )->all(),
            'currency' => $this->setting('currency'),
        ];
    }

    /** Deleted stages included. */
    private function allStages(): Collection
    {
        return $this->once('stages', fn () => Stage::withTrashed()->orderBy('position')->orderBy('id')->get()
            ->sortBy(fn (Stage $stage) => (int) array_search($stage->key, ['', ...Stage::CLOSED], true))->values());
    }

    private function once(string $part, callable $load): Collection
    {
        return $this->loaded[$part] ??= $load();
    }
}
