<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LandingController extends Controller
{
    /**
     * Read persisted landing content from JSON storage, falling back to config('landing').
     */
    public static function loadContent(): array
    {
        $path = (string) config('landing.storage_path', storage_path('app/landing.json'));
        $stored = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];

        return [
            'contact' => [
                'email' => (string) ($stored['contact']['email'] ?? config('landing.email', '')),
                'location' => (string) ($stored['contact']['location'] ?? config('landing.location', '')),
                'phone' => (string) ($stored['contact']['phone'] ?? config('landing.phone', '')),
            ],
        ];
    }

    private function saveContent(array $content): void
    {
        $path = (string) config('landing.storage_path', storage_path('app/landing.json'));
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($path, json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    // Public page. Numbers shown come only from models/metrics.json (no traffic data is exposed).
    public function index()
    {
        $path = config('waf.metrics_path');
        $metrics = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $content = self::loadContent();

        return view('landing', [
            'metrics' => $metrics,
            'contact' => $content['contact'],
        ]);
    }

    // ── Dashboard CMS API (requires landing.manage gate) ─────────────

    public function show(): JsonResponse
    {
        $content = self::loadContent();

        return response()->json([
            'contact' => $content['contact'],
            'messages' => ContactMessage::latest('id')->limit(100)->get()->map(fn (ContactMessage $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
                'message' => $m->message,
                'ip_address' => $m->ip_address,
                'created_at' => $m->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function updateContact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:150'],
            'location' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:50'],
        ], [
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $content = self::loadContent();
        $content['contact'] = [
            'email' => trim((string) ($data['email'] ?? '')),
            'location' => trim((string) ($data['location'] ?? '')),
            'phone' => trim((string) ($data['phone'] ?? '')),
        ];
        $this->saveContent($content);

        return response()->json([
            'message' => 'Kontak & alamat beranda disimpan.',
            'contact' => $content['contact'],
        ]);
    }

    public function destroyMessage(ContactMessage $message): JsonResponse
    {
        $message->delete();

        return response()->json(['message' => 'Pesan kontak dihapus.']);
    }
}
