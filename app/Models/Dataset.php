<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dataset extends Model
{
    protected $fillable = [
        'name', 'filename', 'text_column', 'label_column', 'category', 'description', 'enabled',
        'rows', 'normal_rows', 'attack_rows', 'empty_rows', 'size_bytes', 'sha256', 'columns', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'columns' => 'array',
            'rows' => 'integer',
            'normal_rows' => 'integer',
            'attack_rows' => 'integer',
            'empty_rows' => 'integer',
            'size_bytes' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function path(): string
    {
        return rtrim(config('waf.dataset_dir'), '/\\') . DIRECTORY_SEPARATOR . $this->filename;
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'filename' => $this->filename,
            'text_column' => $this->text_column,
            'label_column' => $this->label_column,
            'category' => $this->category,
            'description' => $this->description,
            'enabled' => $this->enabled,
            'rows' => $this->rows,
            'normal_rows' => $this->normal_rows,
            'attack_rows' => $this->attack_rows,
            'empty_rows' => $this->empty_rows,
            'size_bytes' => $this->size_bytes,
            'columns' => $this->columns ?? [],
            'file_exists' => is_file($this->path()),
            'uploaded_by' => $this->uploader?->name,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
