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
        $clients = ApiClient::when(!$user->isAdmin(), fn ($q) => $q->where('created_by', $user->id))->orderBy('id')->get();

        return response()->json(['data' => $clients->map->toApiArray()]);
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
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $client->update($data);

        return response()->json(['status' => 'success', 'data' => $client->toApiArray()]);
    }

    public function destroy(Request $request, ApiClient $client): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        $client->delete();

        return response()->json(['status' => 'success']);
    }

    /**
     * 404 (bukan 403) supaya Pengguna tidak bisa menebak website milik orang lain.
     */
    private function authorizeOwner(Request $request, ApiClient $client): void
    {
        abort_unless($request->user()->isAdmin() || $client->created_by === $request->user()->id, 404);
    }
}
