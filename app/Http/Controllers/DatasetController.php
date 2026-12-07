<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Services\DatasetManager;
use App\Services\ModelTrainer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DatasetController extends Controller
{
    public function __construct(private DatasetManager $manager, private ModelTrainer $trainer)
    {
    }

    public function index(): JsonResponse
    {
        $metricsPath = config('waf.metrics_path');
        $metrics = is_file($metricsPath) ? json_decode((string) file_get_contents($metricsPath), true) : null;

        return response()->json([
            'data' => Dataset::with('uploader:id,name')->orderBy('id')->get()->map->toApiArray(),
            'needs_retrain' => ($metrics['manifest_hash'] ?? null) !== $this->manager->currentHash(),
            'trained_at' => $metrics['generated_at'] ?? null,
            'training' => $this->trainer->status(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, fileRequired: true);
        $file = $request->file('file');
        unset($data['file']);

        $data['name'] ??= $this->nameFrom($file->getClientOriginalName());

        $dataset = $this->manager->create($file, $data, $request->user()->id, $request->input('default_label'), $request->boolean('merge_labels'));

        return response()->json(['status' => 'success', 'data' => $dataset->toApiArray(), 'label_counts' => (object) $this->manager->mergedLabels], 201);
    }

    public function update(Request $request, Dataset $dataset): JsonResponse
    {
        $data = $this->validated($request, fileRequired: false);
        $file = $request->file('file');
        unset($data['file']);

        $data['name'] ??= $dataset->name;

        $dataset = $this->manager->update($dataset, $data, $file, $request->user()->id, $request->input('default_label'), $request->boolean('merge_labels'));

        return response()->json(['status' => 'success', 'data' => $dataset->toApiArray(), 'label_counts' => (object) $this->manager->mergedLabels]);
    }

    public function destroy(Dataset $dataset): JsonResponse
    {
        if ($this->trainer->isRunning()) {
            return response()->json(['status' => 'error', 'message' => 'Tunggu pelatihan selesai sebelum menghapus dataset.'], 409);
        }
        $this->manager->delete($dataset);

        return response()->json(['status' => 'success']);
    }

    public function preview(Dataset $dataset): JsonResponse
    {
        abort_unless(is_file($dataset->path()), 404, 'File dataset tidak ditemukan.');

        return response()->json([
            'data' => $this->manager->preview($dataset),
            'text_column' => $dataset->text_column,
            'label_column' => $dataset->label_column,
        ]);
    }

    public function download(Dataset $dataset): BinaryFileResponse
    {
        abort_unless(is_file($dataset->path()), 404);

        return response()->download($dataset->path(), $dataset->filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function train(Request $request): JsonResponse
    {
        try {
            return response()->json(['status' => 'success', 'training' => $this->trainer->start($request->user()->name)], 202);
        } catch (\RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 409);
        }
    }

    public function trainingStatus(): JsonResponse
    {
        return response()->json($this->trainer->status());
    }

    private function nameFrom(string $filename): string
    {
        $name = trim(preg_replace('/[_-]+/', ' ', pathinfo($filename, PATHINFO_FILENAME)));

        return mb_substr($name !== '' ? $name : 'Dataset', 0, 120);
    }

    private function validated(Request $request, bool $fileRequired): array
    {
        $maxKb = config('waf.dataset_max_mb') * 1024;

        $data = $request->validate([
            'file' => [$fileRequired ? 'required' : 'nullable', 'file', 'extensions:csv,txt', "max:{$maxKb}"],
            'name' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'text_column' => ['nullable', 'string', 'max:120'],
            'label_column' => ['nullable', 'string', 'max:120'],
            'default_label' => ['nullable', 'in:0,1'],
            'merge_labels' => ['nullable', 'boolean'],
            'enabled' => ['nullable', 'boolean'],
        ], [
            'file.max' => 'Ukuran file maksimal ' . config('waf.dataset_max_mb') . ' MB.',
            'file.extensions' => 'File harus berformat .csv.',
        ]);
        // An upload without the field is meant to be trained on.
        $data['enabled'] = $request->boolean('enabled', true);
        unset($data['default_label'], $data['merge_labels']);

        return $data;
    }
}
