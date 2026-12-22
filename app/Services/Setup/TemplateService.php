<?php

namespace App\Services\Setup;

use App\Models\Choice;
use App\Models\CustomField;
use App\Models\Stage;
use App\Models\User;
use App\Support\Setup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sets the CRM up for a line of work from config/templates.php. No record and no entered value is lost:
 * open deals move along to the new stages, and types and fields that are in use stay.
 */
class TemplateService
{
    public function __construct(private readonly Setup $setup, private readonly SetupService $service) {}

    public function apply(string $key, User $user): void
    {
        $template = config('templates')[$key];

        DB::transaction(function () use ($template, $user) {
            $this->applyStages($template['stages'], $user);
            $this->applyActivityTypes($template['activity_types']);
            $this->applyFields($template['fields']);
        });
        $this->setup->forget();
    }

    private function applyStages(array $stages, User $user): void
    {
        $old = $this->setup->openStages();

        $new = collect($stages)->map(function (array $data, string $key) use (&$position) {
            // A stage used before comes back instead of getting a twin.
            $stage = Stage::withTrashed()->firstOrNew(['key' => $key]);
            $stage->fill($data + ['on_quote_sent' => false, 'position' => $position = ($position ?? 0) + 1]);
            $stage->deleted_at = null;
            $stage->save();

            return $stage;
        })->values();

        // A deal two thirds of the way through the old pipeline continues two thirds of the way through the new one.
        foreach ($old as $index => $stage) {
            if (! $new->contains('key', $stage->key)) {
                $this->service->moveDeals($stage, $new[intdiv($index * $new->count(), $old->count())], $user);
                $stage->delete();
            }
        }
    }

    private function applyActivityTypes(array $types): void
    {
        $this->setup->choices(Choice::ACTIVITY_TYPES)
            ->reject(fn (Choice $choice) => isset($types[$choice->key]) || $choice->records()->exists())
            ->each->delete();

        $position = 0;
        foreach ($types as $key => $name) {
            Choice::updateOrCreate(['list' => Choice::ACTIVITY_TYPES, 'key' => $key], ['name' => $name, 'position' => $position++]);
        }
    }

    private function applyFields(array $byEntity): void
    {
        // Fields of the template before this one, as long as nobody has used or edited them.
        $this->templateFields()->reject(fn (CustomField $field) => $field->records()->exists())->each->delete();

        foreach ($byEntity as $entity => $fields) {
            foreach ($fields as $position => $field) {
                CustomField::firstOrCreate(
                    ['entity' => $entity, 'key' => $field['key']],
                    $field + ['from_template' => true, 'position' => $position],
                );
            }
        }
    }

    private function templateFields(): Collection
    {
        return CustomField::where('from_template', true)->get();
    }
}
