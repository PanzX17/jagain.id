<?php

namespace App\Services;

use App\Models\ApiClient;
use App\Models\HealthCheck;
use App\Services\SiteScan\TargetGuard;
use App\Services\SiteScan\TargetRejected;
use Illuminate\Support\Facades\Http;

/** Cek apakah website terhubung masih bisa diakses. */
class SiteHealth
{
    public function check(ApiClient $client): ?HealthCheck
    {
        $domain = trim((string) $client->domain);
        if ($domain === '') {
            return null;
        }

        $options = ['allow_redirects' => false];
        if (app()->environment('local')) {
            $url = preg_match('#^https?://#i', $domain) ? $domain : "http://{$domain}";
        } else {
            // Alamat diisi pengguna: tolak target internal (SSRF) dan kunci ke IP hasil pemeriksaan.
            try {
                $target = TargetGuard::resolve($domain);
            } catch (TargetRejected) {
                return null;
            }
            $url = $target['url'];
            $options['curl'] = [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$target['ips'][0]}"]];
        }

        $started = microtime(true);
        try {
            $status = Http::timeout(8)->connectTimeout(5)->withOptions($options)
                ->withUserAgent('jagain.id health check')->get($url)->status();
        } catch (\Throwable) {
            $status = null;
        }

        return HealthCheck::create([
            'api_client_id' => $client->id,
            'up' => $status !== null && $status < 500,
            'status_code' => $status,
            'response_ms' => $status === null ? null : (int) round((microtime(true) - $started) * 1000),
            'checked_at' => now(),
        ]);
    }
}
