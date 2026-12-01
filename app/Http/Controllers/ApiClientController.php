<?php

namespace App\Http\Controllers;

use App\Models\ApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiClientController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => ApiClient::orderBy('id')->get()->map->toApiArray()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'domain' => ['nullable', 'string', 'max:190'],
        ]);

        [$client, $key] = ApiClient::issue($data['name'], $data['domain'] ?? null, $request->user()->id);

        // The plain key is returned only in this response; afterwards only its hash exists.
        return response()->json(['status' => 'success', 'data' => $client->toApiArray(), 'api_key' => $key], 201);
    }

    public function update(Request $request, ApiClient $client): JsonResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $client->update($data);

        return response()->json(['status' => 'success', 'data' => $client->toApiArray()]);
    }

    public function destroy(ApiClient $client): JsonResponse
    {
        $client->delete();

        return response()->json(['status' => 'success']);
    }
}
