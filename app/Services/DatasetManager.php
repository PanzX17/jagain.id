<?php

namespace App\Services;

use App\Models\Dataset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages the training CSV files in Dataset/ and the manifest.json that backend/train.py reads.
 *
 * File format accepted (same as pandas.read_csv defaults used by train.py):
 *   UTF-8, comma separated, first row is a header, one text column and one label column with 0 (normal) / 1 (attack).
 */
class DatasetManager
{
    // Header names recognised without asking the uploader, in priority order.
    private const TEXT_NAMES = ['payload', 'payloads', 'sentence', 'query', 'text', 'teks', 'kalimat', 'content', 'request', 'input', 'url', 'data'];

    private const LABEL_NAMES = ['label', 'labels', 'attack_type', 'class', 'classification', 'target', 'is_attack', 'is_malicious', 'y'];

    // Label values meaning "not an attack" when labels are merged into 0/1.
    private const NORMAL_VALUES = ['0', '0.0', 'normal', 'norm', 'benign', 'safe', 'legitimate', 'aman'];

    /** @var array<string, int> Rows per original label of the last file whose labels were merged. */
    public array $mergedLabels = [];

    public function dir(): string
    {
        $dir = rtrim(config('waf.dataset_dir'), '/\\');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * Header row of a CSV file (BOM stripped).
     */
    public function header(string $path): array
    {
        $fh = fopen($path, 'r');
        $header = fgetcsv($fh, 0, ',', '"', '');
        fclose($fh);
        if (!$header) {
            return [];
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);

        return array_map(fn ($h) => trim((string) $h), $header);
    }

    /**
     * Validate the file and count rows per label. Throws ValidationException with a readable message.
     */
    public function analyze(string $path, string $textColumn, string $labelColumn, string $field = 'file'): array
    {
        $fail = fn (string $msg) => throw ValidationException::withMessages([$field => $msg]);

        $sample = file_get_contents($path, false, null, 0, 1024 * 1024);
        if ($sample === false || $sample === '') {
            $fail('File kosong.');
        }
        if (!mb_check_encoding($sample, 'UTF-8')) {
            // A 1 MB cut can split a multibyte character; drop the last few bytes before judging.
            if (!mb_check_encoding(substr($sample, 0, -4), 'UTF-8')) {
                $fail('File bukan UTF-8. Simpan ulang sebagai "CSV UTF-8 (Comma delimited)".');
            }
        }

        $header = $this->header($path);
        if (count($header) < 2) {
            $fail(str_contains($header[0] ?? '', ';')
                ? 'Pemisah kolom harus koma (,), bukan titik koma (;).'
                : 'File harus memiliki header dengan minimal dua kolom.');
        }

        $textIdx = array_search($textColumn, $header, true);
        $labelIdx = array_search($labelColumn, $header, true);
        if ($textIdx === false || $labelIdx === false) {
            $fail('Kolom "' . ($textIdx === false ? $textColumn : $labelColumn) . '" tidak ada di header. Kolom tersedia: ' . implode(', ', array_filter($header)));
        }
        if ($textIdx === $labelIdx) {
            $fail('Kolom teks dan kolom label harus berbeda.');
        }

        $stats = ['rows' => 0, 'normal_rows' => 0, 'attack_rows' => 0, 'empty_rows' => 0];
        $badRows = [];
        $fh = fopen($path, 'r');
        fgetcsv($fh, 0, ',', '"', ''); // header
        $line = 1;
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $line++;
            if ($row === [null]) {
                continue; // blank line
            }
            $stats['rows']++;
            $text = trim((string) ($row[$textIdx] ?? ''));
            $label = trim((string) ($row[$labelIdx] ?? ''));

            if ($text === '' || $label === '') {
                $stats['empty_rows']++;
                continue;
            }
            if (in_array($label, ['0', '0.0'], true)) {
                $stats['normal_rows']++;
            } elseif (in_array($label, ['1', '1.0'], true)) {
                $stats['attack_rows']++;
            } elseif (count($badRows) < 3) {
                $badRows[] = "baris {$line} (\"" . Str::limit($label, 20) . '")';
            }
        }
        fclose($fh);

        if ($badRows) {
            $fail('Label harus 0 (normal) atau 1 (serangan). Nilai tidak valid di ' . implode(', ', $badRows) . '. Bila itu jenis serangan, centang "Label selain normal dianggap serangan".');
        }
        if ($stats['normal_rows'] + $stats['attack_rows'] === 0) {
            $fail('Tidak ada baris data yang valid.');
        }

        return $stats + [
            'columns' => $header,
            'size_bytes' => filesize($path),
            'sha256' => hash_file('sha256', $path),
        ];
    }

    /**
     * Work out the text and label columns of an uploaded file. A file without a label column (a plain
     * payload list) is rewritten as payload,label using $defaultLabel for every row.
     *
     * @return array{path: string, text_column: string, label_column: string}
     */
    private function prepare(string $path, ?string $text, ?string $label, ?string $defaultLabel): array
    {
        $fail = fn (string $msg) => throw ValidationException::withMessages(['file' => $msg]);

        // Only the first line: a payload starting with a stray quote would make fgetcsv swallow the file.
        $fh = fopen($path, 'r');
        $first = preg_replace('/^\xEF\xBB\xBF/', '', rtrim((string) fgets($fh), "\r\n"));
        fclose($fh);
        $header = array_map(fn ($h) => trim((string) $h), str_getcsv($first, ',', '"', ''));
        $lower = array_map('mb_strtolower', $header);
        $named = function (array $names, ?int $skip = null) use ($lower): ?int {
            foreach ($names as $name) {
                $i = array_search($name, $lower, true);
                if ($i !== false && $i !== $skip) {
                    return $i;
                }
            }

            return null;
        };

        $sample = [];
        if (count($header) > 1) {
            $fh = fopen($path, 'r');
            fgetcsv($fh, 0, ',', '"', '');
            while (count($sample) < 200 && ($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
                if ($row !== [null]) {
                    $sample[] = $row;
                }
            }
            fclose($fh);
        }

        $labelIdx = $named(self::LABEL_NAMES);
        if ($labelIdx === null) {
            foreach ($header as $i => $name) {
                $values = array_filter(array_map(fn ($r) => trim((string) ($r[$i] ?? '')), $sample), fn ($v) => $v !== '');
                if ($name !== '' && $values && !array_diff($values, ['0', '1', '0.0', '1.0'])) {
                    $labelIdx = $i;
                    break;
                }
            }
        }

        // Columns chosen by hand, or a label column exists: keep the file as it is.
        if ($label !== null || $labelIdx !== null) {
            if ($label === null && in_array($header[$labelIdx], ['0', '1'], true)) {
                $fail('Baris pertama harus berisi nama kolom, misalnya: payload,label');
            }
            $label ??= $header[$labelIdx];
            if ($text === null) {
                $skip = array_search($label, $header, true);
                $textIdx = $named(self::TEXT_NAMES, $skip === false ? null : $skip);
                if ($textIdx === null) {
                    // No familiar name: take the column holding the longest values.
                    $best = -1;
                    foreach ($header as $i => $name) {
                        $length = array_sum(array_map(fn ($r) => mb_strlen((string) ($r[$i] ?? '')), $sample));
                        if ($i !== $skip && $name !== '' && $length > $best) {
                            [$textIdx, $best] = [$i, $length];
                        }
                    }
                }
                $text = $textIdx === null ? '' : $header[$textIdx];
            }

            return ['path' => $path, 'text_column' => $text, 'label_column' => $label];
        }

        $found = $text !== null ? array_search($text, $header, true) : $named(self::TEXT_NAMES);
        $textIdx = is_int($found) ? $found : null;
        if (count($header) > 1 && $textIdx === null) {
            $fail('Kolom payload tidak dikenali. Beri nama kolom "payload" (dan "label" bila ada), atau kirim file satu payload per baris dengan baris pertama "payload".');
        }
        if ($defaultLabel === null) {
            $fail('File tidak punya kolom label. Pilih apakah isinya serangan atau teks normal.');
        }

        return [
            'path' => $this->labelled($path, count($header) > 1 ? $textIdx : null, $textIdx !== null, $defaultLabel),
            'text_column' => 'payload',
            'label_column' => 'label',
        ];
    }

    /**
     * Write a temporary payload,label CSV. With $column null every line is one payload, so commas and
     * unbalanced quotes inside a payload survive.
     */
    private function labelled(string $path, ?int $column, bool $hasHeader, string $label): string
    {
        $out = tempnam(sys_get_temp_dir(), 'ds');
        $to = fopen($out, 'w');
        fputcsv($to, ['payload', 'label'], ',', '"', '');

        $from = fopen($path, 'r');
        if ($column !== null) {
            fgetcsv($from, 0, ',', '"', '');
            while (($row = fgetcsv($from, 0, ',', '"', '')) !== false) {
                if (trim((string) ($row[$column] ?? '')) !== '') {
                    fputcsv($to, [$row[$column], $label], ',', '"', '');
                }
            }
        } else {
            for ($n = 0; ($line = fgets($from)) !== false; $n++) {
                $line = rtrim($line, "\r\n");
                if ($n === 0) {
                    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
                    if ($hasHeader) {
                        continue;
                    }
                }
                // A fully quoted CSV field: remove the quoting.
                if (preg_match('/^"((?:[^"]|"")*)"$/', $line, $m)) {
                    $line = str_replace('""', '"', $m[1]);
                }
                if (trim($line) !== '') {
                    fputcsv($to, [$line, $label], ',', '"', '');
                }
            }
        }
        fclose($from);
        fclose($to);

        return $out;
    }

    /**
     * Write a temporary payload,label CSV where normal values become 0 and every other label becomes 1.
     */
    private function mergeLabels(string $path, int $textIdx, int $labelIdx): string
    {
        $out = tempnam(sys_get_temp_dir(), 'ds');
        $to = fopen($out, 'w');
        fputcsv($to, ['payload', 'label'], ',', '"', '');

        $counts = [];
        $from = fopen($path, 'r');
        fgetcsv($from, 0, ',', '"', '');
        while (($row = fgetcsv($from, 0, ',', '"', '')) !== false) {
            $label = trim((string) ($row[$labelIdx] ?? ''));
            if ($row === [null] || $label === '') {
                continue;
            }
            $key = mb_substr($label, 0, 30);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            // Many distinct values means this is not a label column (an id, free text, ...).
            if (count($counts) > 20) {
                fclose($from);
                fclose($to);
                @unlink($out);
                throw ValidationException::withMessages(['file' => 'Kolom label berisi lebih dari 20 nilai berbeda. Pilih kolom label yang benar di Pengaturan lanjutan.']);
            }
            $normal = in_array(mb_strtolower($label), self::NORMAL_VALUES, true);
            fputcsv($to, [(string) ($row[$textIdx] ?? ''), $normal ? '0' : '1'], ',', '"', '');
        }
        fclose($from);
        fclose($to);
        $this->mergedLabels = $counts;

        return $out;
    }

    /**
     * Prepare, validate and store an uploaded file. Returns the dataset attributes that describe it.
     */
    private function store(UploadedFile $file, array $attrs, ?string $defaultLabel, bool $merge): array
    {
        $original = $file->getRealPath();
        $source = $this->prepare($original, $attrs['text_column'] ?? null, $attrs['label_column'] ?? null, $defaultLabel);
        $this->mergedLabels = [];
        if ($merge && $source['path'] === $original) {
            $header = $this->header($original);
            $textIdx = array_search($source['text_column'], $header, true);
            $labelIdx = array_search($source['label_column'], $header, true);
            if ($textIdx !== false && $labelIdx !== false && $textIdx !== $labelIdx) {
                $source = ['path' => $this->mergeLabels($original, $textIdx, $labelIdx), 'text_column' => 'payload', 'label_column' => 'label'];
            }
        }
        $converted = $source['path'] !== $original;
        try {
            $stats = $this->analyze($source['path'], $source['text_column'], $source['label_column']);
            $filename = $this->uniqueFilename($attrs['name']);
            if ($converted) {
                copy($source['path'], $this->dir() . DIRECTORY_SEPARATOR . $filename);
            } else {
                $file->move($this->dir(), $filename);
            }
        } finally {
            if ($converted) {
                @unlink($source['path']);
            }
        }

        return $stats + [
            'filename' => $filename,
            'text_column' => $source['text_column'],
            'label_column' => $source['label_column'],
        ];
    }

    public function create(UploadedFile $file, array $attrs, ?int $userId, ?string $defaultLabel = null, bool $merge = false): Dataset
    {
        $attrs = array_merge($attrs, $this->store($file, $attrs, $defaultLabel, $merge), ['uploaded_by' => $userId]);

        $dataset = Dataset::create($attrs);
        $this->writeManifest();

        return $dataset;
    }

    public function update(Dataset $dataset, array $attrs, ?UploadedFile $file, ?int $userId, ?string $defaultLabel = null, bool $merge = false): Dataset
    {
        if ($file) {
            $old = $dataset->path();
            $attrs = array_merge($attrs, $this->store($file, $attrs, $defaultLabel, $merge), ['uploaded_by' => $userId]);
            if (is_file($old)) {
                @unlink($old);
            }
        } else {
            $attrs['text_column'] ??= $dataset->text_column;
            $attrs['label_column'] ??= $dataset->label_column;
            if ($attrs['text_column'] !== $dataset->text_column || $attrs['label_column'] !== $dataset->label_column) {
                $attrs = array_merge($attrs, $this->analyze($dataset->path(), $attrs['text_column'], $attrs['label_column'], 'text_column'));
            }
        }

        $dataset->update($attrs);
        $this->writeManifest();

        return $dataset->fresh();
    }

    public function delete(Dataset $dataset): void
    {
        $path = $dataset->path();
        DB::transaction(fn () => $dataset->delete());
        if (is_file($path)) {
            @unlink($path);
        }
        $this->writeManifest();
    }

    public function preview(Dataset $dataset, int $limit = 25): array
    {
        $header = $this->header($dataset->path());
        $textIdx = array_search($dataset->text_column, $header, true);
        $labelIdx = array_search($dataset->label_column, $header, true);
        $rows = [];

        $fh = fopen($dataset->path(), 'r');
        fgetcsv($fh, 0, ',', '"', '');
        while (count($rows) < $limit && ($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $rows[] = ['text' => (string) ($row[$textIdx] ?? ''), 'label' => trim((string) ($row[$labelIdx] ?? ''))];
        }
        fclose($fh);

        return $rows;
    }

    /**
     * Rewrite Dataset/manifest.json with every enabled dataset. backend/train.py trains on exactly this list.
     */
    public function writeManifest(): array
    {
        $datasets = Dataset::where('enabled', true)->orderBy('id')->get()->map(fn (Dataset $d) => [
            'id' => $d->id,
            'name' => $d->name,
            'file' => $d->filename,
            'text_column' => $d->text_column,
            'label_column' => $d->label_column,
            'category' => $d->category,
            'sha256' => $d->sha256,
        ])->values()->all();

        $manifest = [
            'generated_at' => now()->toIso8601String(),
            'hash' => $this->hashOf($datasets),
            'datasets' => $datasets,
        ];
        file_put_contents(config('waf.dataset_manifest'), json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $manifest;
    }

    public function currentHash(): string
    {
        $datasets = Dataset::where('enabled', true)->orderBy('id')->get()
            ->map(fn (Dataset $d) => [
                'id' => $d->id, 'name' => $d->name, 'file' => $d->filename, 'text_column' => $d->text_column,
                'label_column' => $d->label_column, 'category' => $d->category, 'sha256' => $d->sha256,
            ])->values()->all();

        return $this->hashOf($datasets);
    }

    /**
     * Must match manifest_hash() in backend/dataset_loader.py: sha256 over "file|text|label|sha256" lines.
     * Only fields that change the training data count; renaming a dataset does not require retraining.
     */
    private function hashOf(array $datasets): string
    {
        $lines = array_map(fn ($d) => implode('|', [$d['file'], $d['text_column'], $d['label_column'], $d['sha256'] ?? '']), $datasets);

        return hash('sha256', implode("\n", $lines));
    }

    /**
     * Used by the migration to register the datasets that already exist in Dataset/.
     */
    public function registerExisting(array $items): void
    {
        foreach ($items as $item) {
            $path = $this->dir() . DIRECTORY_SEPARATOR . $item['file'];
            if (!is_file($path) || Dataset::where('filename', $item['file'])->exists()) {
                continue;
            }
            $stats = $this->analyze($path, $item['text'], $item['label']);
            Dataset::create($stats + [
                'name' => $item['name'],
                'filename' => $item['file'],
                'text_column' => $item['text'],
                'label_column' => $item['label'],
                'category' => $item['category'],
                'enabled' => true,
            ]);
        }
        $this->writeManifest();
    }

    private function uniqueFilename(string $name): string
    {
        $slug = Str::slug($name) ?: 'dataset';

        return Str::limit($slug, 60, '') . '-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(4)) . '.csv';
    }
}
