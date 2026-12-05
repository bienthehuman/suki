<?php

declare(strict_types=1);

namespace App\Actions\Imports;

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\UpdateProduct;
use App\Domain\Imports\ImportStatus;
use App\Domain\Money;
use App\Models\ImportRun;
use App\Models\Product;
use App\Models\User;
use Generator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileObject;

/**
 * Imports a product CSV, row by row, through the same actions as the admin screens, so each
 * row is validated, audited and given its stock rows. A row whose SKU exists updates that
 * product (keeping whether it is for sale); any other row adds one. Later rows win.
 *
 * A bad row is skipped and listed in a CSV error report with its line and what was wrong.
 * A file that can't be read as a product CSV fails the whole run, and nothing is imported.
 */
final class ImportProducts
{
    /** The header must name these; their order is free and other columns are ignored. */
    public const array COLUMNS = ['sku', 'barcode', 'name', 'unit', 'base_price', 'reorder_point'];

    public const int MAX_ROWS = 10_000;

    /** How often the counts are saved, for the progress the screen shows. */
    private const int EVERY = 250;

    /** @var list<string> The file's own header, repeated in the error report. */
    private array $header = [];

    public function __construct(private readonly CreateProduct $create, private readonly UpdateProduct $update) {}

    public function handle(int $runId): ImportRun
    {
        $run = ImportRun::query()->findOrFail($runId);
        if ($run->status->finished()) {
            return $run;
        }

        $path = Storage::disk('local')->path($run->file_path);
        try {
            $total = 0;
            foreach ($this->rows($path) as $_) {
                if (++$total > self::MAX_ROWS) {
                    throw new InvalidImportFile('The file has more than '.number_format(self::MAX_ROWS).' rows. Split it and import each part.');
                }
            }
        } catch (InvalidImportFile $e) {
            return $this->finish($run, ImportStatus::Failed, $e->getMessage());
        }

        $run->forceFill(['status' => ImportStatus::Running, 'total_rows' => $total, 'imported_rows' => 0, 'failed_rows' => 0, 'started_at' => now()])->save();
        $actor = $run->creator;
        $errors = [];

        foreach ($this->rows($path) as [$line, $values, $raw]) {
            try {
                if ($values === null) {
                    throw ValidationException::withMessages(['row' => 'This row has fewer columns than the header.']);
                }
                $this->import($values, $actor);
                $run->imported_rows++;
            } catch (ValidationException $e) {
                $run->failed_rows++;
                $errors[] = [$line, implode(' ', array_merge(...array_values($e->errors()))), ...$raw];
            }
            if (($run->imported_rows + $run->failed_rows) % self::EVERY === 0) {
                $run->save();
            }
        }

        if ($errors !== []) {
            $run->error_report_path = $this->report($run, $errors);
        }

        return $this->finish($run, ImportStatus::Completed);
    }

    /** @param array<string, string> $values */
    private function import(array $values, User $actor): void
    {
        $data = $this->validated($values);
        $existing = Product::query()->where('sku', $data['sku'])->first(['id', 'is_active']);

        if ($existing === null) {
            $this->create->handle($data, $actor);

            return;
        }

        $this->update->handle($existing->id, [...$data, 'is_active' => $existing->is_active], $actor);
    }

    /**
     * @param  array<string, string>  $values
     * @return array{sku: string, barcode: string, name: string, unit: string, base_price: Money, reorder_point: int}
     */
    private function validated(array $values): array
    {
        $values = array_map(trim(...), $values);
        Validator::make($values, [
            'sku' => ['required', 'string', 'max:50'],
            'barcode' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:20'],
            // Pesos, as people write them: 283.20, 1500, 0.5. At most ₱10,000,000.
            'base_price' => ['bail', 'required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'max:10000000'],
            'reorder_point' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [
            'base_price.regex' => 'The base price must be in pesos, like 283.20.',
        ])->validate();

        [$pesos, $cents] = array_pad(explode('.', $values['base_price']), 2, '');

        return [
            'sku' => Str::upper($values['sku']),
            'barcode' => Str::upper($values['barcode']),
            'name' => $values['name'],
            'unit' => $values['unit'],
            'base_price' => Money::centavos((int) $pesos * 100 + (int) str_pad($cents, 2, '0')),
            'reorder_point' => (int) $values['reorder_point'],
        ];
    }

    /**
     * The data rows: [line number, values by column (null when the row is too short), the raw cells].
     * Blank lines are skipped.
     *
     * @return Generator<int, array{int, array<string, string>|null, list<string>}>
     *
     * @throws InvalidImportFile
     */
    private function rows(string $path): Generator
    {
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $file->setCsvControl(',', '"', '');
        $header = null;

        foreach ($file as $index => $cells) {
            /** @var list<string|null> $cells */
            if ($cells === [null] || $cells === []) {
                continue;
            }
            $cells = array_map(fn (?string $c): string => (string) $c, $cells);

            if ($header === null) {
                if (! mb_check_encoding(implode('', $cells), 'UTF-8')) {
                    throw new InvalidImportFile('The file must be UTF-8 text. Save it from your spreadsheet as "CSV UTF-8".');
                }
                $this->header = $cells;
                $header = array_map(fn (string $c): string => Str::lower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $c) ?? $c)), $cells);
                $missing = array_diff(self::COLUMNS, $header);
                if ($missing !== []) {
                    throw new InvalidImportFile('The first row must name the columns. Missing: '.implode(', ', $missing).'.');
                }

                continue;
            }

            if (count($cells) < count($header)) {
                yield [(int) $index + 1, null, $cells];

                continue;
            }
            $values = [];
            foreach (self::COLUMNS as $column) {
                $values[$column] = $cells[(int) array_search($column, $header, true)];
            }
            yield [(int) $index + 1, $values, $cells];
        }

        if ($header === null) {
            throw new InvalidImportFile('The file is empty.');
        }
    }

    /** @param list<list<int|string>> $errors */
    private function report(ImportRun $run, array $errors): string
    {
        $path = Str::beforeLast($run->file_path, '.csv').'-errors.csv';
        $out = fopen('php://temp', 'r+');
        assert($out !== false);
        fputcsv($out, ['line', 'error', ...$this->header], escape: '');
        foreach ($errors as $row) {
            fputcsv($out, array_map($this->safe(...), $row), escape: '');
        }
        rewind($out);
        Storage::disk('local')->put($path, (string) stream_get_contents($out));
        fclose($out);

        return $path;
    }

    /** A spreadsheet runs a cell starting with = + - @ as a formula; a leading quote keeps it text. */
    private function safe(int|string $cell): string
    {
        $cell = (string) $cell;

        return preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'".$cell : $cell;
    }

    private function finish(ImportRun $run, ImportStatus $status, ?string $error = null): ImportRun
    {
        $run->forceFill(['status' => $status, 'error' => $error, 'finished_at' => now()])->save();

        return $run;
    }
}
