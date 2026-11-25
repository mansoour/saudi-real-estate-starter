<?php

namespace App\Http\Controllers;

use App\Services\Account\DataExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Download my data" for the signed-in member (web session or API).
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request, DataExportService $exports): StreamedResponse
    {
        $data = $exports->export($request->user());

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'saas-my-data-'.now()->format('Ymd').'.json',
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }
}
