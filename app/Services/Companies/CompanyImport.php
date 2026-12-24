<?php

namespace App\Services\Companies;

use App\Http\Requests\CompanyRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * New clients from a CSV file: the first line names the columns, every other line is one client.
 *
 * read() decides about each line and saves nothing, so the screen can show it first. save() reads
 * the file again and stores the lines without a problem.
 */
class CompanyImport
{
    public const MAX_ROWS = 1000;

    /** The headings a column may have, in lower case. */
    private const COLUMNS = [
        'name' => ['name', 'client', 'company', 'الاسم', 'العميل', 'الشركة'],
        'industry' => ['industry', 'القطاع'],
        'city' => ['city', 'المدينة'],
        'email' => ['email', 'e-mail', 'البريد الإلكتروني', 'البريد'],
        'phone' => ['phone', 'mobile', 'رقم الهاتف', 'الهاتف', 'الموبايل'],
        'website' => ['website', 'الموقع الإلكتروني', 'الموقع'],
        'notes' => ['notes', 'ملاحظات'],
    ];

    /** @return list<array{line: int, data: array<string, ?string>, problem: ?string}> */
    public function read(string $csv, User $user): array
    {
        $taken = $this->existingClients($user);
        $rows = [];

        foreach ($this->parse($csv) as $line => $data) {
            $problem = Validator::make($data, CompanyRequest::DETAILS)->errors()->first() ?: null;
            $marks = $this->marks($data);

            if (! $problem && array_intersect_key($taken, $marks)) {
                $problem = __('messages.companies.import_duplicate');
            }
            if (! $problem) {
                $taken += $marks; // the same client twice in the file
            }
            $rows[] = ['line' => $line, 'data' => $data, 'problem' => $problem];
        }

        return $rows;
    }

    /** @return int how many clients were added */
    public function save(string $csv, User $user): int
    {
        $new = array_filter($this->read($csv, $user), fn (array $row) => $row['problem'] === null);

        DB::transaction(function () use ($new, $user) {
            foreach ($new as $row) {
                Company::create($row['data'] + ['type' => 'lead', 'owner_id' => $user->id]);
            }
        });

        return count($new);
    }

    /** @return array<int, array<string, ?string>> line in the file => the values by field name */
    private function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv); // the mark Excel puts in front of a UTF-8 file
        $firstLine = strtok($csv, "\r\n") ?: '';
        $separator = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ','; // Excel uses either, by country

        $file = fopen('php://temp', 'r+');
        fwrite($file, $csv);
        rewind($file);

        $fields = array_map($this->fieldOf(...), fgetcsv($file, null, $separator, escape: '') ?: []);
        if (! in_array('name', $fields, true)) {
            throw ValidationException::withMessages(['csv' => __('messages.companies.import_no_name')]);
        }

        $rows = [];
        for ($line = 2; ($cells = fgetcsv($file, null, $separator, escape: '')) !== false; $line++) {
            $data = [];
            foreach ($fields as $index => $field) {
                if ($field !== null) {
                    $data[$field] = trim($cells[$index] ?? '') ?: null;
                }
            }
            if (array_filter($data)) {
                $rows[$line] = $this->tidy($data);
            }
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['csv' => __('messages.companies.import_too_long', ['max' => self::MAX_ROWS])]);
        }

        return $rows;
    }

    private function fieldOf(?string $heading): ?string
    {
        $heading = mb_strtolower(trim((string) $heading));

        return array_find_key(self::COLUMNS, fn (array $names) => in_array($heading, $names, true));
    }

    /** People write "example.com"; the app stores links that can be opened. */
    private function tidy(array $data): array
    {
        if (isset($data['website']) && ! str_contains($data['website'], '://')) {
            $data['website'] = "https://{$data['website']}";
        }

        return $data;
    }

    /**
     * What the clients of this user are recognised by. Only the ones the user may see:
     * "this client exists already" must not give away the clients of somebody else.
     */
    private function existingClients(User $user): array
    {
        $marks = [];
        foreach (Company::query()->visibleTo($user)->get(['name', 'email', 'phone']) as $company) {
            $marks += $this->marks($company->only(['name', 'email', 'phone']));
        }

        return $marks;
    }

    /** Two clients are the same if they share a name, an email or a phone number. */
    private function marks(array $data): array
    {
        $marks = array_filter([
            mb_strtolower($data['name'] ?? ''),
            mb_strtolower($data['email'] ?? ''),
            'phone '.preg_replace('/\D/', '', $data['phone'] ?? ''),
        ], fn (string $mark) => ! in_array($mark, ['', 'phone '], true));

        return array_fill_keys($marks, true);
    }
}
