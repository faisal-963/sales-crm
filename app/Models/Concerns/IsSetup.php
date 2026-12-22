<?php

namespace App\Models\Concerns;

use App\Support\Setup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Stages, choices and custom fields: rows an admin edits, with a name in both languages and a fixed key.
 *
 * @mixin Model
 */
trait IsSetup
{
    protected static function bootIsSetup(): void
    {
        // Setup keeps these rows in memory during a request.
        static::saved(fn () => app(Setup::class)->forget());
        static::deleted(fn () => app(Setup::class)->forget());
    }

    /** The name in the language of the request. */
    public function text(): string
    {
        return $this->name[app()->getLocale()];
    }

    /**
     * People type one name, in their own language, and it then counts for both. A name that was
     * not changed keeps its translation.
     */
    public static function names(string $typed, ?array $current = null): array
    {
        return $current && $current[app()->getLocale()] === $typed ? $current : ['en' => $typed, 'ar' => $typed];
    }

    /** A readable key made from the name, e.g. "site_visit". It never changes, also when the name does. */
    public static function newKey(string $name, array $taken, int $length = 20): string
    {
        $base = substr(Str::slug($name, '_') ?: 'item', 0, $length - 3);

        for ($key = $base, $n = 2; in_array($key, $taken, true); $n++) {
            $key = "{$base}_{$n}";
        }

        return $key;
    }
}
