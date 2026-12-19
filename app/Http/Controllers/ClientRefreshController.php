<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Polirium\Core\UI\Support\AssetVersion;

class ClientRefreshController extends Controller
{
    public function refresh(): Response
    {
        $epoch = (string) \Illuminate\Support\Str::uuid();
        session()->put('client.asset_epoch', $epoch);
        session()->put('client.diagnostic_trace', strtoupper(bin2hex(random_bytes(4))));
        session()->put('client.diagnostics_until', now()->addMinutes(15)->timestamp);

        return response()->view('system.client-refresh', [
            'target' => route('products.payment', ['_client_refresh' => $epoch]),
        ])->withHeaders([
            'Clear-Site-Data' => '"cache"',
            'Cache-Control' => 'private, no-store, no-cache, max-age=0, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function version(): JsonResponse
    {
        return response()->json(['version' => AssetVersion::clientVersion()])
            ->withHeaders(['Cache-Control' => 'private, no-store, no-cache, max-age=0, must-revalidate']);
    }
}
