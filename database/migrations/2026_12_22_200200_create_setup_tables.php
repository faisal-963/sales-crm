<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What makes the CRM fit a line of work: its stages, types, extra fields and business details.
 * An admin edits all of it on the Customize page. The rows added here are a general starting point.
 *
 * Every `name` is JSON, {"en": "…", "ar": "…"}. Records refer to the `key`, which never changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->json('name');
            $table->unsignedTinyInteger('probability'); // percent
            $table->boolean('on_quote_sent')->default(false); // sending a quote brings an earlier deal here
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes(); // the history of a deal still names the stages it went through
        });

        Schema::create('choices', function (Blueprint $table) {
            $table->id();
            $table->string('list', 20); // App\Models\Choice::LISTS
            $table->string('key', 20);
            $table->json('name');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['list', 'key']);
        });

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 20); // App\Models\CustomField::ENTITIES
            $table->string('key', 40);
            $table->json('name');
            $table->string('type', 10); // App\Models\CustomField::TYPES
            $table->json('options')->nullable(); // [{ key, name }], for type "choice"
            $table->boolean('required')->default(false);
            $table->boolean('from_template')->default(false); // another template may remove it while it is empty
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['entity', 'key']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 40)->primary(); // a key of config/crm.php; the row replaces its value
            $table->text('value')->nullable();
        });

        // The values of the custom fields: { field key: value }
        foreach (['companies', 'contacts', 'deals'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('custom')->nullable());
        }

        $this->addDefaults();
    }

    private function addDefaults(): void
    {
        $add = fn (string $table, array $rows) => DB::table($table)->insert(array_map(
            fn (array $row, int $position) => ['name' => json_encode($row['name'], JSON_UNESCAPED_UNICODE), 'position' => $position, 'created_at' => now(), 'updated_at' => now()] + $row,
            $rows, array_keys($rows),
        ));
        $stage = fn (string $key, string $en, string $ar, int $probability) => [
            'key' => $key, 'name' => ['en' => $en, 'ar' => $ar], 'probability' => $probability, 'on_quote_sent' => $key === 'proposal',
        ];
        $choice = fn (string $list, string $key, string $en, string $ar) => ['list' => $list, 'key' => $key, 'name' => ['en' => $en, 'ar' => $ar]];

        $add('stages', [
            $stage('new', 'New', 'جديدة', 10),
            $stage('qualified', 'Qualified', 'مؤهلة', 25),
            $stage('proposal', 'Proposal', 'عرض سعر', 50),
            $stage('negotiation', 'Negotiation', 'تفاوض', 75),
            $stage('won', 'Won', 'تم البيع', 100),
            $stage('lost', 'Lost', 'خاسرة', 0),
        ]);
        $add('choices', [
            $choice('company_types', 'lead', 'Lead', 'عميل محتمل'),
            $choice('company_types', 'customer', 'Customer', 'عميل حالي'),
            $choice('company_types', 'partner', 'Partner', 'شريك'),
            $choice('activity_types', 'call', 'Call', 'مكالمة'),
            $choice('activity_types', 'meeting', 'Meeting', 'اجتماع'),
            $choice('activity_types', 'email', 'Email', 'بريد'),
            $choice('activity_types', 'task', 'Task', 'مهمة'),
        ]);
    }

    public function down(): void
    {
        foreach (['companies', 'contacts', 'deals'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('custom'));
        }
        foreach (['settings', 'custom_fields', 'choices', 'stages'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
