<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class ClientDiagnosticController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless((int) $request->session()->get('client.diagnostics_until', 0) > now()->timestamp, 404);
        $data = $request->validate([
            'event' => ['required', Rule::in(['boot', 'ready', 'search', 'js-error', 'request-error'])],
            'livewire' => ['sometimes', 'boolean'],
            'alpine' => ['sometimes', 'boolean'],
            'fetch' => ['sometimes', 'boolean'],
            'promise' => ['sometimes', 'boolean'],
            'translated' => ['sometimes', 'boolean'],
            'bound' => ['sometimes', 'boolean'],
            'focused' => ['sometimes', 'boolean'],
            'composing' => ['sometimes', 'boolean'],
            'hit' => ['sometimes', 'boolean'],
            'clipped' => ['sometimes', 'boolean'],
            'visibility_hidden' => ['sometimes', 'boolean'],
            'width' => ['sometimes', 'integer', 'between:0,10000'],
            'height' => ['sometimes', 'integer', 'between:0,10000'],
            'viewport_width' => ['sometimes', 'integer', 'between:0,10000'],
            'viewport_height' => ['sometimes', 'integer', 'between:0,10000'],
            'input_count' => ['sometimes', 'integer', 'between:0,1000'],
            'length' => ['sometimes', 'integer', 'between:0,1000'],
            'model_length' => ['sometimes', 'integer', 'between:0,1000'],
            'results' => ['sometimes', 'integer', 'between:0,1000'],
            'status' => ['sometimes', 'integer', 'between:0,599'],
            'line' => ['sometimes', 'integer', 'between:0,1000000'],
            'menu' => ['sometimes', Rule::in(['visible', 'hidden', 'missing'])],
            'code' => ['sometimes', Rule::in(['snapshot-missing', 'syntax-error', 'reference-error', 'alpine-error', 'network-error', 'js-error'])],
            'file' => ['sometimes', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_.-]*$/'],
            'build' => ['required', 'regex:/^[a-f0-9]{20}$/'],
        ]);
        Log::info('POS client diagnostic', [
            'trace' => $request->session()->get('client.diagnostic_trace'),
            'user_id' => $request->user()->getAuthIdentifier(),
            'agent' => mb_substr((string) $request->userAgent(), 0, 240),
            'data' => $data,
        ]);

        return response()->noContent();
    }
}
