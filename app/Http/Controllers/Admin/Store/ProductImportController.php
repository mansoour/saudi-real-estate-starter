<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Store\Catalog\ProductImport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catalog → Products → Import: a CSV file read and shown row by row (what each will add or
 * change, and any problem), then applied when staff confirm. The checked rows wait in the
 * cache (plain arrays) for half an hour, for the staff member who sent the file only.
 */
class ProductImportController extends Controller
{
    private const MINUTES = 30;

    public function __construct(private readonly ProductImport $import) {}

    public function show(): View
    {
        return view('admin.store.products.import', ['columns' => ProductImport::COLUMNS, 'preview' => null]);
    }

    public function template(): Response
    {
        return response($this->import->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="products-template.csv"',
        ]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:csv,txt']]);
        $result = $this->import->read((string) $request->file('file')->getRealPath());
        if ($result['error'] !== null) {
            return back()->withErrors(['file' => __('store.admin.import.file_errors.'.$result['error'], ['max' => ProductImport::MAX_ROWS])]);
        }
        $token = Str::random(32);
        Cache::put($this->key($request, $token), $result['rows'], now()->addMinutes(self::MINUTES));

        return view('admin.store.products.import', ['columns' => ProductImport::COLUMNS, 'preview' => [...$result, 'token' => $token]]);
    }

    public function run(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:32', 'alpha_num']]);
        $rows = Cache::pull($this->key($request, $data['token']));
        if (! is_array($rows)) {
            return redirect()->route('admin.store.products.import')->withErrors(['file' => __('store.admin.import.file_errors.expired')]);
        }
        $counts = $this->import->apply($rows, $request->user());

        return redirect()->route('admin.store.products.index')->with('status', 'imported')->with('imported', $counts);
    }

    private function key(Request $request, string $token): string
    {
        return 'saas.store.import.'.$request->user()->id.'.'.$token;
    }
}
