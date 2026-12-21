<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PropertyType;
use App\Services\Audit\AuditLogger;
use App\Support\RealEstateCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Property types (villa, apartment, land, ...): their names in every language, whether they have
 * rooms, their order and whether they are offered. Every list, search and form reads them. A type
 * used by a property cannot be deleted: switch it off instead.
 */
class PropertyTypeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $types = PropertyType::query()->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.property-types.index', ['types' => $types, 'usage' => $types->mapWithKeys(fn (PropertyType $type) => [$type->id => $type->usage()])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = PropertyType::query()->create([...$this->validated($request), 'code' => $request->validate(['code' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('property_types', 'code')]])['code']]);
        $this->saved('property_types.created', $type);

        return redirect()->route('admin.property-types.index')->with('status', 'created');
    }

    public function update(Request $request, PropertyType $type): RedirectResponse
    {
        $type->update($this->validated($request));
        $this->saved('property_types.updated', $type);

        return redirect()->route('admin.property-types.index')->with('status', 'saved');
    }

    public function destroy(PropertyType $type): RedirectResponse
    {
        if ($type->usage() > 0) {
            return redirect()->route('admin.property-types.index')->with('status', 'in-use');
        }
        $type->delete();
        $this->saved('property_types.deleted', $type);

        return redirect()->route('admin.property-types.index')->with('status', 'deleted');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            ...PropertyType::localizedRules('name', max: 80),
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return [
            'name' => array_filter($data['name'], 'filled'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'has_rooms' => $request->boolean('has_rooms'),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function saved(string $action, PropertyType $type): void
    {
        RealEstateCatalog::forget();
        $this->audit->record($action, $type, ['code' => $type->code]);
    }
}
