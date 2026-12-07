<?php

namespace App\Actions\Freelancers;

use App\Audit\AuditLogger;
use App\Enums\FreelancerStatus;
use App\Models\FreelancerProfile;
use App\Models\JobRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * An agency's own list of freelancers (employees) as an Excel or CSV file, in and out.
 *
 * For agencies that do not take sign-ups from a website: they export the list, edit it in Excel and import it back,
 * or import the list they already keep. Rows are matched on email, then phone, so importing twice does not duplicate.
 */
final class FreelancerListFile
{
    public const MAX_ROWS = 2000;

    /** File heading => field. The export uses the first heading of each field; the import also accepts the others. */
    private const HEADINGS = [
        'first_name' => ['First name', 'firstname', 'prénom', 'prenom'],
        'last_name' => ['Last name', 'lastname', 'surname', 'nom de famille', 'nom'],
        'full_name' => ['Full name', 'name', 'nom complet'],
        'email' => ['Email', 'e-mail', 'mail', 'courriel'],
        'phone' => ['Phone', 'telephone', 'téléphone', 'mobile', 'tel'],
        'whatsapp' => ['WhatsApp'],
        'city' => ['City', 'ville'],
        'country_code' => ['Country', 'pays', 'country code'],
        'positions' => ['Positions', 'position', 'roles', 'role', 'postes', 'poste', 'job'],
        'status' => ['Status', 'statut'],
    ];

    private const EXPORT_FIELDS = ['first_name', 'last_name', 'email', 'phone', 'whatsapp', 'city', 'country_code', 'positions', 'status'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{created: int, updated: int, skipped: list<string>}
     */
    public function import(string $path, string $extension): array
    {
        $rows = $this->read($path, strtolower($extension));
        $header = array_shift($rows) ?? [];
        $map = $this->mapHeader($header);

        if (! isset($map['first_name']) && ! isset($map['full_name'])) {
            return ['created' => 0, 'updated' => 0, 'skipped' => [__('The first row must hold the column names, with at least "First name" or "Full name".')]];
        }

        if (count($rows) > self::MAX_ROWS) {
            return ['created' => 0, 'updated' => 0, 'skipped' => [__('The file has more than :max rows. Split it into smaller files.', ['max' => self::MAX_ROWS])]];
        }

        $result = ['created' => 0, 'updated' => 0, 'skipped' => []];
        $roles = [];

        DB::transaction(function () use ($rows, $map, &$result, &$roles): void {
            foreach ($rows as $i => $cells) {
                $line = $i + 2; // row 1 is the header
                $get = fn (string $field): ?string => isset($map[$field]) ? (trim((string) ($cells[$map[$field]] ?? '')) ?: null) : null;

                [$first, $last] = $get('first_name') !== null
                    ? [$get('first_name'), $get('last_name') ?? '']
                    : $this->splitName($get('full_name') ?? '');

                if (blank($first)) {
                    if (array_filter(array_map(fn ($c) => trim((string) $c), $cells)) !== []) {
                        $result['skipped'][] = __('Row :line: no name.', ['line' => $line]);
                    }

                    continue;
                }

                $email = $get('email') !== null ? Str::lower($get('email')) : null;
                if ($email !== null && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $result['skipped'][] = __('Row :line: ":email" is not a valid email.', ['line' => $line, 'email' => $email]);

                    continue;
                }

                $phone = $get('phone');
                $profile = ($email ? FreelancerProfile::query()->where('email', $email)->first() : null)
                    ?? ($phone ? FreelancerProfile::query()->where('phone', $phone)->first() : null)
                    ?? new FreelancerProfile(['source' => 'import', 'status' => FreelancerStatus::Approved]);
                $isNew = ! $profile->exists;

                $profile->fill(array_filter([
                    'first_name' => $first,
                    'last_name' => $last,
                    'email' => $email,
                    'phone' => $phone,
                    'whatsapp' => $get('whatsapp'),
                    'city' => $get('city'),
                    'country_code' => $this->country($get('country_code')),
                    'status' => $this->status($get('status')),
                ], fn ($v) => $v !== null))->save();

                if ($get('positions') !== null) {
                    $ids = collect(preg_split('/\s*[,;\/]\s*/', $get('positions')) ?: [])->filter()->map(function (string $name) use (&$roles) {
                        $slug = Str::slug($name);

                        return $roles[$slug] ??= JobRole::query()->firstOrCreate(['slug' => $slug], ['name_en' => Str::headline($name), 'name_fr' => Str::headline($name)])->id;
                    });
                    $profile->jobRoles()->syncWithoutDetaching($ids->mapWithKeys(fn ($id) => [$id => ['tenant_id' => $profile->tenant_id]])->all());
                }

                $result[$isNew ? 'created' : 'updated']++;
            }

            $this->audit->log('freelancers.imported', null, ['created' => $result['created'], 'updated' => $result['updated'], 'skipped' => count($result['skipped'])]);
        });

        return $result;
    }

    /** Writes the whole list to an .xlsx file and returns its path. The caller deletes it after sending. */
    public function export(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'opopo-list-').'.xlsx';
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($this->exportHeadings()));

        $query = FreelancerProfile::query()->with('jobRoles')->orderBy('last_name')->orderBy('first_name')->orderBy('id');
        foreach ($query->lazy(500) as $f) {
            $writer->addRow(Row::fromValues([
                $f->first_name, $f->last_name, $f->email, $f->phone, $f->whatsapp, $f->city, $f->country_code,
                $f->jobRoles->map->name()->implode(', '), $f->status->getLabel(),
            ]));
        }

        $writer->close();
        $this->audit->log('freelancers.exported');

        return $path;
    }

    /** An empty file with the right columns and one example row. */
    public function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'opopo-template-').'.xlsx';
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($this->exportHeadings()));
        $writer->addRow(Row::fromValues(['Brenda', 'Nkeng', 'brenda@example.com', '+237 6 70 00 00 00', '+237 6 70 00 00 00', 'Douala', 'CM', 'Waiter, Hostess', 'Approved']));
        $writer->close();

        return $path;
    }

    /** @return list<string> */
    private function exportHeadings(): array
    {
        return array_map(fn (string $field) => self::HEADINGS[$field][0], self::EXPORT_FIELDS);
    }

    /** @return list<list<mixed>> */
    private function read(string $path, string $extension): array
    {
        if ($extension === 'xlsx') {
            $reader = new XlsxReader;
        } else {
            $options = new CsvOptions;
            $options->FIELD_DELIMITER = $this->guessDelimiter($path);
            $reader = new CsvReader($options);
        }

        $rows = [];
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $row->toArray());
                if (count($rows) > self::MAX_ROWS + 1) {
                    break 2;
                }
            }
            break; // first sheet only
        }
        $reader->close();

        return $rows;
    }

    private function guessDelimiter(string $path): string
    {
        $first = (string) fgets(fopen($path, 'r') ?: throw new \RuntimeException('Cannot read file.'));

        return substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    }

    /**
     * @param  list<mixed>  $header
     * @return array<string, int> field => column index
     */
    private function mapHeader(array $header): array
    {
        $normalise = fn (string $s) => Str::of($s)->replace("\u{FEFF}", '')->lower()->replace(['_', '-'], ' ')->squish()->toString();
        $lookup = [];
        foreach (self::HEADINGS as $field => $names) {
            foreach ([$field, ...$names] as $name) {
                $lookup[$normalise($name)] = $field;
            }
        }

        $map = [];
        foreach ($header as $index => $cell) {
            $field = $lookup[$normalise((string) $cell)] ?? null;
            if ($field !== null && ! isset($map[$field])) {
                $map[$field] = $index;
            }
        }

        return $map;
    }

    private function status(?string $value): ?FreelancerStatus
    {
        if ($value === null) {
            return null;
        }

        foreach (FreelancerStatus::cases() as $case) {
            if (in_array(Str::lower($value), [$case->value, Str::lower($case->getLabel())], true)) {
                return $case;
            }
        }

        return null;
    }

    private function country(?string $value): ?string
    {
        return $value !== null && preg_match('/^[A-Za-z]{2}$/', $value) ? strtoupper($value) : null;
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $full): array
    {
        $parts = preg_split('/\s+/', trim($full)) ?: [];
        $first = array_shift($parts) ?? '';

        return [$first, implode(' ', $parts)];
    }
}
