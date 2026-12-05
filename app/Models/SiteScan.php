<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteScan extends Model
{
    public const ACTIVE = ['queued', 'running'];
    public const SCOPES = [
        'headers' => 'Header & konfigurasi keamanan', 'tls' => 'TLS/SSL', 'nuclei' => 'Fingerprint & CVE publik (nuclei)', 'ports' => 'Port terbuka (nmap)',
        'cookies' => 'Cookie & sesi', 'cors' => 'Konfigurasi CORS', 'clickjacking' => 'Perlindungan clickjacking', 'open_redirect' => 'Open redirect',
        'error_verbose' => 'Error verbose', 'csrf' => 'CSRF token pada form', 'jwt' => 'JWT (jika ditemukan)', 'login_enum' => 'Enumerasi username login (hanya kedalaman Menyeluruh)',
        'http_methods' => 'Metode HTTP berisiko (OPTIONS)', 'page_content' => 'Isi halaman: mixed content, SRI, CSP lemah',
        'subdomain' => 'Subdomain (pasif)', 'dns_email' => 'DNS & email (SPF/DKIM/DMARC)', 'exposed_files' => 'File/endpoint terekspos',
    ];
    public const GROUPS = [
        'Dasar' => ['headers', 'tls', 'nuclei', 'ports'],
        'Aplikasi & Sesi' => ['cookies', 'cors', 'clickjacking', 'open_redirect', 'error_verbose', 'csrf', 'jwt', 'login_enum', 'http_methods', 'page_content'],
        'Infrastruktur & OSINT' => ['subdomain', 'dns_email', 'exposed_files'],
    ];
    public const DEPTHS = ['standar', 'menyeluruh'];

    protected $fillable = [
        'user_id', 'domain', 'target_url', 'scopes', 'depth', 'scan_count', 'previous_summary', 'status', 'stage', 'progress', 'consented_at', 'ip_address',
        'findings', 'summary', 'tool_versions', 'error', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'findings' => 'array',
            'summary' => 'array',
            'previous_summary' => 'array',
            'scan_count' => 'integer',
            'tool_versions' => 'array',
            'progress' => 'integer',
            'consented_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toApiArray(bool $withFindings = false): array
    {
        $row = [
            'id' => $this->id,
            'domain' => $this->domain,
            'scopes' => $this->scopes,
            'depth' => $this->depth,
            'status' => $this->status,
            'stage' => $this->stage,
            'progress' => $this->progress,
            'summary' => $this->summary,
            'previous_summary' => $this->previous_summary,
            'scan_count' => $this->scan_count ?: 1,
            'error' => $this->error,
            'by' => $this->user?->name,
            'created_at' => $this->created_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
        if ($withFindings) {
            $row['findings'] = $this->findings ?? [];
            $row['tool_versions'] = $this->tool_versions ?? [];
            $row['target_url'] = $this->target_url;
            $row['consented_at'] = $this->consented_at?->toIso8601String();
        }

        return $row;
    }
}
