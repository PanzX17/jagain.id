<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LandingController extends Controller
{
    private const ICONS = ['globe', 'shield-check', 'plug', 'chart-column', 'database', 'code-xml'];
    private const THUMBS = ['#d6efe3', '#fbd9c8', '#cfe3f5', '#dcefc6'];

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
            'testimonials' => array_values($stored['testimonials'] ?? []),
            'projects' => array_values($stored['projects'] ?? []),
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
            'testimonials' => $content['testimonials'],
            'projects' => $content['projects'],
        ]);
    }

    // ── Dashboard CMS API (requires landing.manage gate) ─────────────

    public function show(): JsonResponse
    {
        $content = self::loadContent();

        return response()->json([
            'contact' => $content['contact'],
            'testimonials' => $content['testimonials'],
            'projects' => $content['projects'],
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

    public function storeTestimonial(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'string', 'max:40'],
            'quote' => ['required', 'string', 'min:10', 'max:600'],
            'name' => ['required', 'string', 'max:100'],
            'role' => ['required', 'string', 'max:120'],
        ], [
            'quote.required' => 'Isi kutipan testimoni.',
            'quote.min' => 'Testimoni minimal 10 karakter.',
            'name.required' => 'Isi nama pemberi testimoni.',
            'role.required' => 'Isi jabatan atau organisasi.',
        ]);

        $content = self::loadContent();
        $item = [
            'id' => !empty($data['id']) ? $data['id'] : 't_' . Str::lower(Str::random(10)),
            'quote' => trim($data['quote']),
            'name' => trim($data['name']),
            'role' => trim($data['role']),
        ];

        $updated = false;
        foreach ($content['testimonials'] as $i => $existing) {
            if (($existing['id'] ?? '') === $item['id']) {
                $content['testimonials'][$i] = $item;
                $updated = true;
                break;
            }
        }
        if (!$updated) {
            $content['testimonials'][] = $item;
        }
        $this->saveContent($content);

        return response()->json([
            'message' => 'Testimoni disimpan.',
            'data' => $item,
            'testimonials' => $content['testimonials'],
        ]);
    }

    public function destroyTestimonial(string $id): JsonResponse
    {
        $content = self::loadContent();
        $content['testimonials'] = array_values(array_filter(
            $content['testimonials'],
            fn ($t) => ($t['id'] ?? '') !== $id
        ));
        $this->saveContent($content);

        return response()->json([
            'message' => 'Testimoni dihapus.',
            'testimonials' => $content['testimonials'],
        ]);
    }

    public function storeProject(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:100'],
            'year' => ['required', 'string', 'max:20'],
            'icon' => ['nullable', 'string', 'in:' . implode(',', self::ICONS)],
        ], [
            'name.required' => 'Isi nama proyek atau website.',
            'category.required' => 'Isi kategori proyek.',
            'year.required' => 'Isi tahun proyek.',
        ]);

        $content = self::loadContent();
        $idx = count($content['projects']);
        $item = [
            'id' => !empty($data['id']) ? $data['id'] : 'p_' . Str::lower(Str::random(10)),
            'name' => trim($data['name']),
            'category' => trim($data['category']),
            'year' => trim($data['year']),
            'icon' => $data['icon'] ?? self::ICONS[$idx % count(self::ICONS)],
            'thumb' => self::THUMBS[$idx % count(self::THUMBS)],
        ];

        $updated = false;
        foreach ($content['projects'] as $i => $existing) {
            if (($existing['id'] ?? '') === $item['id']) {
                $item['thumb'] = $existing['thumb'] ?? $item['thumb'];
                $content['projects'][$i] = $item;
                $updated = true;
                break;
            }
        }
        if (!$updated) {
            $content['projects'][] = $item;
        }
        $this->saveContent($content);

        return response()->json([
            'message' => 'Proyek disimpan.',
            'data' => $item,
            'projects' => $content['projects'],
        ]);
    }

    public function destroyProject(string $id): JsonResponse
    {
        $content = self::loadContent();
        $content['projects'] = array_values(array_filter(
            $content['projects'],
            fn ($p) => ($p['id'] ?? '') !== $id
        ));
        $this->saveContent($content);

        return response()->json([
            'message' => 'Proyek dihapus.',
            'projects' => $content['projects'],
        ]);
    }

    public function destroyMessage(ContactMessage $message): JsonResponse
    {
        $message->delete();

        return response()->json(['message' => 'Pesan kontak dihapus.']);
    }
}
