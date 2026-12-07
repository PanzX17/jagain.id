<?php

namespace App\Http\Controllers;

use App\Models\ApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $clients = ApiClient::ownedBy($user)->orderBy('id')->get();

        return response()->json(['data' => $clients->map->toApiArray(), 'meta' => $this->quota($user)]);
    }

    /** Kuota website sesuai paket aktif (admin: tanpa batas). Dipakai UI agar angkanya selalu mengikuti paket. */
    private function quota($user): array
    {
        $own = ApiClient::where('created_by', $user->id);

        return [
            'plan' => $user->isAdmin() ? null : $user->planInfo()['label'],
            'limit' => $user->isAdmin() ? null : $user->planInfo()['sites'],
            'used' => (clone $own)->count(),
            'active' => (clone $own)->where('enabled', true)->count(),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'domain' => ['nullable', 'string', 'max:190'],
        ]);

        $user = $request->user();
        $limit = $user->planInfo()['sites'];
        if (!$user->isAdmin() && ApiClient::where('created_by', $user->id)->count() >= $limit) {
            return response()->json(['status' => 'error', 'message' => "Paket {$user->planInfo()['label']} dibatasi {$limit} website. Hapus salah satu atau ganti paket."], 422);
        }

        [$client, $key] = ApiClient::issue($data['name'], $data['domain'] ?? null, $request->user()->id);

        // The plain key is returned only in this response; afterwards only its hash exists.
        return response()->json(['status' => 'success', 'data' => $client->toApiArray(), 'api_key' => $key], 201);
    }

    public function update(Request $request, ApiClient $client): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        $data = $request->validate([
            'enabled' => ['required_without:domain', 'boolean'],
            'domain' => ['nullable', 'string', 'max:190'],
        ]);
        $user = $request->user();
        if (($data['enabled'] ?? false) && !$client->enabled && !$user->isAdmin()) {
            $limit = $user->planInfo()['sites'];
            if (ApiClient::where('created_by', $user->id)->where('enabled', true)->count() >= $limit) {
                return response()->json(['status' => 'error', 'message' => "Paket {$user->planInfo()['label']} hanya boleh mengaktifkan {$limit} website. Nonaktifkan yang lain atau naikkan paket."], 422);
            }
        }
        $client->update(array_key_exists('enabled', $data) ? $data + ['plan_locked' => false] : $data);

        return response()->json(['status' => 'success', 'data' => $client->toApiArray()]);
    }

    public function destroy(Request $request, ApiClient $client): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        $client->delete();

        return response()->json(['status' => 'success']);
    }

    /**
     * 404 (bukan 403) supaya akun lain (termasuk admin) tidak bisa menebak website milik orang lain.
     */
    private function authorizeOwner(Request $request, ApiClient $client): void
    {
        abort_unless($client->isOwnedBy($request->user()), 404);
    }
}
