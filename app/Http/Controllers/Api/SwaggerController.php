<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SwaggerController extends Controller
{
    public function ui(): View
    {
        return view('api.swagger', [
            'specUrl' => url('/api/docs/openapi.json'),
        ]);
    }

    public function spec(Request $request): JsonResponse
    {
        $path = public_path('docs/openapi.json');
        abort_unless(file_exists($path), 404, 'OpenAPI specification not found.');

        $spec = json_decode((string) file_get_contents($path), true);
        if (! is_array($spec)) {
            abort(500, 'Invalid OpenAPI specification JSON.');
        }

        // Dynamically set the current server URL so Swagger "Try it out" works out of the box
        $spec['servers'] = [
            [
                // 'url' => $request->getSchemeAndHttpHost(),
                'url' => config('app.url'),
                'description' => 'Current Server',
            ],
        ];

        return response()->json($spec, 200, [], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
