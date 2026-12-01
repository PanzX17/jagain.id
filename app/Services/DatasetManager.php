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
            $fail('Label harus 0 (normal) atau 1 (serangan). Nilai tidak valid di ' . implode(', ', $badRows) . '.');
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

    public function create(UploadedFile $file, array $attrs, ?int $userId): Dataset
    {
        $stats = $this->analyze($file->getRealPath(), $attrs['text_column'], $attrs['label_column']);
        $filename = $this->uniqueFilename($attrs['name']);
        $file->move($this->dir(), $filename);

        $dataset = Dataset::create($attrs + $stats + ['filename' => $filename, 'uploaded_by' => $userId]);
        $this->writeManifest();

        return $dataset;
    }

    public function update(Dataset $dataset, array $attrs, ?UploadedFile $file, ?int $userId): Dataset
    {
        if ($file) {
            $stats = $this->analyze($file->getRealPath(), $attrs['text_column'], $attrs['label_column']);
            $old = $dataset->path();
            $filename = $this->uniqueFilename($attrs['name']);
            $file->move($this->dir(), $filename);
            if (is_file($old)) {
                @unlink($old);
            }
            $attrs += $stats + ['filename' => $filename, 'uploaded_by' => $userId];
        } elseif ($attrs['text_column'] !== $dataset->text_column || $attrs['label_column'] !== $dataset->label_column) {
            $attrs += $this->analyze($dataset->path(), $attrs['text_column'], $attrs['label_column'], 'text_column');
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
