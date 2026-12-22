@php
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $mapsKey = config('services.google_maps.key');
    $districts = $realEstate->districtsByCity();
    $title = $project->exists ? $project->localized('title') : __('projects.admin.new');
    $number = fn ($value) => \Illuminate\Support\Number::format((float) $value, locale: app()->getLocale());
@endphp
<x-layouts.admin :title="$title">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.projects.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>
        @if ($project->exists && $project->isPublic())
            <a href="{{ $project->url() }}" target="_blank" rel="noopener" class="text-sm font-medium text-brand-700 underline">{{ __('projects.admin.view') }}</a>
        @endif
    </div>
    @php($flash = ['saved' => 'projects.admin.saved', 'plots-saved' => 'projects.admin.plots_saved', 'plots-added' => 'projects.admin.bulk.added'][session('status')] ?? null)
    @if ($flash)
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __($flash) }}</p>
    @endif

    {{-- The project itself: texts, type, status, place, plan picture and brochure. --}}
    <form method="POST" action="{{ $project->exists ? route('admin.projects.update', $project) : route('admin.projects.store') }}" enctype="multipart/form-data" class="mt-4 grid gap-6 lg:grid-cols-3" data-test="project-form"
          x-data="{ city: @js(old('city', $project->city)), district: @js(old('district', $project->district)), districts: @js($districts) }">
        @csrf
        @if ($project->exists) @method('PUT') @endif

        <div class="space-y-6 lg:col-span-2">
            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('projects.admin.sections.details') }}</h2>
                <x-admin.language-tabs :values="['title' => $project->title ?? [], 'description' => $project->description ?? [], 'features' => $project->features ?? []]" :fields="[
                    ['title', __('projects.admin.fields.title'), 'input', 150, 1],
                    ['description', __('projects.admin.fields.description'), 'textarea', 5000, 6],
                    ['features', __('projects.admin.fields.features'), 'textarea', 3000, 6],
                ]" />
            </section>

            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('projects.admin.sections.location') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="city" :value="__('projects.admin.fields.city')" />
                        <select id="city" name="city" class="{{ $field }}" x-model="city" @change="district = ''">
                            <option value="">—</option>
                            @foreach ($realEstate->cityCodes() as $city)
                                <option value="{{ $city }}" @selected(old('city', $project->city) === $city)>{{ $realEstate->cityName($city) }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('city')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="district" :value="__('projects.admin.fields.district')" />
                        <select id="district" name="district" class="{{ $field }}" x-model="district">
                            <option value="">—</option>
                            <template x-for="item in (districts[city] || [])" :key="city + item.code">
                                <option :value="item.code" x-text="item.name" :selected="item.code === district"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div x-data="locationPicker(@js(['key' => (string) $mapsKey, 'lat' => (string) old('latitude', $project->latitude !== null ? (float) $project->latitude : ''), 'lng' => (string) old('longitude', $project->longitude !== null ? (float) $project->longitude : ''), 'center' => config('real_estate.map_center')]))">
                    @if ($mapsKey)
                        <div x-ref="canvas" class="h-64 w-full overflow-hidden rounded-xl border border-gray-200 bg-gray-100"></div>
                    @endif
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="latitude" :value="__('projects.admin.fields.latitude')" />
                            <input id="latitude" name="latitude" type="text" inputmode="decimal" dir="ltr" x-model="lat" class="{{ $field }}">
                            <x-input-error :messages="$errors->get('latitude')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="longitude" :value="__('projects.admin.fields.longitude')" />
                            <input id="longitude" name="longitude" type="text" inputmode="decimal" dir="ltr" x-model="lng" class="{{ $field }}">
                        </div>
                    </div>
                </div>
            </section>

            {{-- The plan template: a grid painted cell by cell with plots, streets and amenities (resources/js/plan-editor.ts). --}}
            @php($grid = \App\Models\Project::normaliseGrid(json_decode((string) old('layout', ''), true)) ?? ($project->exists ? $project->planGrid() : \App\Models\Project::gridFromBlocks([], 0)))
            @php($lineButton = 'inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-40')
            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="plan-layout"
                     x-data="planEditor({ cells: @js($grid['cells']), plots: @js($project->exists ? $project->plots->count() : 0), max: {{ \App\Models\Project::GRID_MAX }}, widths: @js(\App\Models\Project::STREET_WIDTHS) })"
                     @pointerup.window="stop()" @pointercancel.window="stop()">
                <input type="hidden" name="layout" :value="json">
                <div>
                    <h2 class="font-semibold">{{ __('projects.admin.layout.title') }}</h2>
                    <p class="mt-1 text-xs text-gray-500">{{ __('projects.admin.layout.hint') }}</p>
                </div>
                <x-input-error :messages="$errors->get('layout')" />

                {{-- The tools: plot, street and road with their width, every amenity, and the eraser. --}}
                <div class="space-y-3 rounded-xl bg-gray-50 p-3">
                    <p class="text-xs font-semibold text-gray-700">{{ __('projects.admin.layout.tools') }}</p>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('projects.admin.layout.tools') }}">
                        @foreach (['p' => __('projects.admin.layout.plot'), 'street' => __('projects.admin.layout.street'), 'road' => __('projects.admin.layout.road')] + collect(\App\Models\Project::AMENITIES)->mapWithKeys(fn ($amenity) => [$amenity => __('projects.plan.amenities.'.$amenity)])->all() + ['' => __('projects.admin.layout.ground')] as $tool => $label)
                            @php($swatch = match ((string) $tool) { 'p' => 'is-plot', 'street' => 'is-street', 'road' => 'is-road', '' => 'is-ground', default => 'is-'.$tool })
                            <button type="button" role="radio" @click="tool = @js((string) $tool)" :aria-checked="tool === @js((string) $tool)"
                                    :class="tool === @js((string) $tool) ? 'border-brand-700 ring-2 ring-brand-600/30 bg-white' : 'border-gray-300 bg-white hover:bg-gray-50'"
                                    class="inline-flex items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs font-medium text-gray-800" data-tool="{{ $tool }}">
                                <span class="plan-cell {{ $swatch }} h-4 w-4 rounded-sm" aria-hidden="true"></span>{{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center gap-3" x-show="tool === 'street' || tool === 'road'" x-cloak>
                        <label for="plan-width" class="text-xs font-medium text-gray-700">{{ __('projects.admin.layout.width') }}</label>
                        <select id="plan-width" x-model.number="width" class="rounded-md border-gray-300 py-1 text-xs">
                            @foreach (\App\Models\Project::STREET_WIDTHS as $width)
                                <option value="{{ $width }}">{{ __('projects.admin.layout.metres', ['width' => $width]) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Whole lines and history. --}}
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="{{ $lineButton }}" @click="insert('after', 'row')" :disabled="rows >= max">@svg('lucide-rows-3', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('projects.admin.layout.add_row') }}</button>
                    <button type="button" class="{{ $lineButton }}" @click="insert('after', 'col')" :disabled="cols >= max">@svg('lucide-columns-3', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('projects.admin.layout.add_column') }}</button>
                    <button type="button" class="{{ $lineButton }}" @click="undo()" :disabled="!history.length">@svg('lucide-undo-2', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('projects.admin.layout.undo') }}</button>
                    <button type="button" class="{{ $lineButton }}" @click="clear(@js(__('projects.admin.layout.clear_confirm')))">@svg('lucide-eraser', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('projects.admin.layout.clear') }}</button>
                    <span class="ms-auto text-xs text-gray-500" x-text="@js(__('projects.admin.layout.size', ['cols' => '__c__', 'rows' => '__r__'])).replace('__c__', cols).replace('__r__', rows)"></span>
                </div>
                <div x-show="line" x-cloak class="flex flex-wrap items-center gap-2 rounded-lg border border-brand-200 bg-brand-50 px-3 py-2" data-test="plan-line">
                    <span class="text-xs font-semibold text-brand-900" x-text="line && (line.type === 'row' ? @js(__('projects.admin.layout.row', ['number' => '__n__'])) : @js(__('projects.admin.layout.column', ['number' => '__n__']))).replace('__n__', line.index + 1)"></span>
                    <button type="button" class="{{ $lineButton }}" @click="insert('before')">{{ __('projects.admin.layout.insert_before') }}</button>
                    <button type="button" class="{{ $lineButton }}" @click="insert('after')">{{ __('projects.admin.layout.insert_after') }}</button>
                    <button type="button" class="{{ $lineButton }}" @click="fill()">{{ __('projects.admin.layout.fill') }}</button>
                    <button type="button" class="{{ $lineButton }} text-red-700" @click="remove()">{{ __('projects.admin.layout.delete') }}</button>
                </div>

                {{-- The grid, laid out like the drawn plan (left to right). --}}
                <div class="overflow-x-auto pb-1" dir="ltr">
                    <div class="inline-grid gap-px select-none" :style="'grid-template-columns: 1.75rem repeat(' + cols + ', 1.6rem)'" style="touch-action: none;" @pointermove="move($event)" data-test="plan-grid">
                        <span></span>
                        <template x-for="(_, c) in cells[0]" :key="'c' + c">
                            <button type="button" class="h-6 rounded-sm text-[10px] font-semibold tabular-nums" :class="isPicked('col', c) ? 'bg-brand-700 text-white' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'" @click="pick('col', c)" x-text="c + 1"></button>
                        </template>
                        <template x-for="(row, r) in cells" :key="'r' + r">
                            <div class="contents">
                                <button type="button" class="h-6 rounded-sm text-[10px] font-semibold tabular-nums" :class="isPicked('row', r) ? 'bg-brand-700 text-white' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'" @click="pick('row', r)" x-text="r + 1"></button>
                                <template x-for="(cell, c) in row" :key="r + '-' + c">
                                    <span class="plan-cell flex h-6 items-center justify-center text-[9px] font-semibold tabular-nums" :class="[cellClass(cell), (isPicked('row', r) || isPicked('col', c)) && 'is-picked']"
                                          :data-row="r" :data-col="c" @pointerdown="start($event, r, c)" x-text="cellText(cell)"></span>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
                <p class="text-sm" :class="capacity < plots ? 'text-amber-700' : 'text-gray-600'" x-text="@js(__('projects.admin.layout.capacity', ['capacity' => '__c__', 'count' => '__p__'])).replace('__c__', capacity).replace('__p__', plots)"></p>

                {{-- Start again from blocks. --}}
                <details class="rounded-xl border border-gray-200 p-3">
                    <summary class="cursor-pointer text-sm font-medium text-gray-800">{{ __('projects.admin.layout.generate') }}</summary>
                    <p class="mt-2 text-xs text-gray-500">{{ __('projects.admin.layout.generate_hint') }}</p>
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        @foreach (['across', 'down', 'perRow' => 'per_row'] as $field => $key)
                            @php([$field, $key] = is_int($field) ? [$key, $key] : [$field, $key])
                            <label class="text-xs text-gray-600">{{ __('projects.admin.layout.'.$key) }}
                                <input type="number" min="1" max="8" x-model.number="generator.{{ $field }}" class="mt-1 block w-24 rounded-md border-gray-300 text-sm">
                            </label>
                        @endforeach
                        <button type="button" class="{{ $lineButton }}" @click="generate(@js(__('projects.admin.layout.generate_confirm')))">{{ __('projects.admin.layout.generate_button') }}</button>
                    </div>
                </details>
            </section>
        </div>

        <div class="space-y-6">
            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <div>
                    <x-input-label for="kind" :value="__('projects.admin.fields.kind')" />
                    <select id="kind" name="kind" class="{{ $field }}">
                        @foreach (\App\Models\Project::KINDS as $kind)
                            <option value="{{ $kind }}" @selected(old('kind', $project->kind) === $kind)>{{ __('projects.kinds.'.$kind) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="status" :value="__('projects.admin.fields.status')" />
                    <select id="status" name="status" class="{{ $field }}">
                        @foreach (\App\Models\Project::STATUSES as $status)
                            <option value="{{ $status }}" @selected(old('status', $project->status) === $status)>{{ __('projects.admin.statuses.'.$status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="sort_order" :value="__('projects.admin.fields.sort_order')" />
                    <input id="sort_order" name="sort_order" type="number" min="0" value="{{ old('sort_order', $project->sort_order ?? 0) }}" class="{{ $field }}">
                </div>
            </section>

            <section id="media" class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('projects.admin.sections.media') }}</h2>
                <div>
                    <x-input-label for="plan" :value="__('projects.admin.fields.plan')" />
                    @if ($project->plan_path)
                        <img src="{{ $project->planUrl() }}" alt="" class="mt-2 max-h-40 w-full rounded-lg border border-gray-200 object-contain">
                        <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_plan" value="1" class="rounded border-gray-300"> {{ __('projects.admin.remove_plan') }}</label>
                    @endif
                    <input id="plan" type="file" name="plan" accept="image/png,image/jpeg,image/webp" class="mt-2 block w-full text-sm">
                    <p class="mt-1 text-xs text-gray-500">{{ __('projects.admin.plan_hint') }}</p>
                    <x-input-error :messages="$errors->get('plan')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="brochure" :value="__('projects.admin.fields.brochure')" />
                    @if ($project->brochure_path)
                        <a href="{{ $project->brochureUrl() }}" class="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 underline">@svg('lucide-file-text', 'h-4 w-4', ['aria-hidden' => 'true']) PDF</a>
                        <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_brochure" value="1" class="rounded border-gray-300"> {{ __('projects.admin.remove_brochure') }}</label>
                    @endif
                    <input id="brochure" type="file" name="brochure" accept="application/pdf" class="mt-2 block w-full text-sm">
                    <p class="mt-1 text-xs text-gray-500">{{ __('projects.admin.brochure_hint') }}</p>
                    <x-input-error :messages="$errors->get('brochure')" class="mt-1" />
                </div>
            </section>

            <x-primary-button class="w-full justify-center">{{ __('ui.actions.save') }}</x-primary-button>
        </div>
    </form>

    @if (! $project->exists)
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white px-4 py-6 text-center text-sm text-gray-500">{{ __('projects.admin.save_first') }}</p>
    @else
        {{-- Pictures. --}}
        <section class="mt-6 space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="project-images">
            <h2 class="font-semibold">{{ __('projects.admin.fields.images') }}</h2>
            @if ($project->images->isNotEmpty())
                <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($project->images as $image)
                        <li class="relative overflow-hidden rounded-xl border border-gray-200">
                            <img src="{{ $image->url(480) }}" alt="" class="aspect-[4/3] w-full object-cover">
                            <form method="POST" action="{{ route('admin.projects.images.destroy', [$project, $image]) }}" class="absolute end-1.5 top-1.5">@csrf @method('DELETE')<button type="submit" class="rounded-md bg-white/90 px-2 py-1 text-xs font-semibold text-red-700 shadow-sm">{{ __('projects.admin.remove_image') }}</button></form>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('admin.projects.images.store', $project) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                @csrf
                <input type="file" name="images[]" accept="image/png,image/jpeg,image/webp" multiple class="text-sm">
                <x-secondary-button type="submit">{{ __('ui.actions.save') }}</x-secondary-button>
                <p class="w-full text-xs text-gray-500">{{ __('projects.admin.images_hint') }}</p>
                <x-input-error :messages="$errors->get('images')" />
            </form>
        </section>

        {{-- Plots: add in bulk, then edit them all in one table. --}}
        <section id="plots" class="mt-6 space-y-5 rounded-2xl border border-gray-200 bg-white p-5" data-test="project-plots-admin">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ __('projects.admin.sections.plots') }}</h2>
                @php($counts = $project->counts())
                <p class="text-sm text-gray-600">{{ __('projects.admin.counts', ['available' => $number($counts['available']), 'reserved' => $number($counts['reserved']), 'sold' => $number($counts['sold'])]) }}</p>
            </div>
            <form method="POST" action="{{ route('admin.projects.plots.store', $project) }}" class="flex flex-wrap items-end gap-3 rounded-xl bg-gray-50 p-4" data-test="plots-bulk">
                @csrf
                <p class="w-full text-sm font-medium text-gray-800">{{ __('projects.admin.bulk.title') }}</p>
                <div><x-input-label for="bulk-from" :value="__('projects.admin.bulk.from')" /><input id="bulk-from" name="from" type="number" min="1" value="{{ ($project->plots->max(fn ($plot) => (int) $plot->number) ?? 0) + 1 }}" class="{{ $field }} w-28"></div>
                <div><x-input-label for="bulk-count" :value="__('projects.admin.bulk.count')" /><input id="bulk-count" name="count" type="number" min="1" max="300" value="10" class="{{ $field }} w-28"></div>
                <div><x-input-label for="bulk-area" :value="__('projects.admin.bulk.area')" /><input id="bulk-area" name="area" type="number" min="1" step="0.01" class="{{ $field }} w-32"></div>
                <x-secondary-button type="submit">{{ __('projects.admin.bulk.add') }}</x-secondary-button>
            </form>

            @if ($project->plots->isEmpty())
                <p class="text-sm text-gray-500">{{ __('projects.admin.no_plots') }}</p>
            @else
                <form method="POST" action="{{ route('admin.projects.plots.update', $project) }}" data-test="plots-table">
                    @csrf @method('PUT')
                    <div class="overflow-x-auto rounded-xl border border-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-xs font-medium text-gray-500">
                                <tr>
                                    <th class="px-3 py-2 text-start">{{ __('projects.admin.fields.number') }}</th>
                                    <th class="px-3 py-2 text-start">{{ __('projects.admin.fields.area') }}</th>
                                    <th class="px-3 py-2 text-start">{{ __('projects.admin.fields.price') }}</th>
                                    <th class="px-3 py-2 text-start">{{ __('projects.admin.fields.status') }}</th>
                                    <th class="px-3 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($project->plots as $plot)
                                    <tr>
                                        <td class="px-3 py-1.5"><input name="plots[{{ $plot->id }}][number]" value="{{ $plot->number }}" maxlength="20" required class="w-20 rounded-md border-gray-300 text-sm" dir="ltr"></td>
                                        <td class="px-3 py-1.5"><input name="plots[{{ $plot->id }}][area]" type="number" step="0.01" min="0" value="{{ $plot->area !== null ? (float) $plot->area : '' }}" class="w-28 rounded-md border-gray-300 text-sm"></td>
                                        <td class="px-3 py-1.5"><input name="plots[{{ $plot->id }}][price]" type="number" step="1" min="0" value="{{ $plot->price !== null ? (float) $plot->price : '' }}" class="w-36 rounded-md border-gray-300 text-sm"></td>
                                        <td class="px-3 py-1.5">
                                            <select name="plots[{{ $plot->id }}][status]" class="rounded-md border-gray-300 text-sm">
                                                @foreach (\App\Models\ProjectPlot::STATUSES as $status)
                                                    <option value="{{ $status }}" @selected($plot->status === $status)>{{ __('projects.statuses.'.$status) }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="px-3 py-1.5 text-end"><button type="submit" form="delete-plot-{{ $plot->id }}" class="text-xs font-semibold text-red-700 hover:underline">{{ __('projects.admin.delete_plot') }}</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 flex justify-end"><x-primary-button>{{ __('projects.admin.save_plots') }}</x-primary-button></div>
                </form>
                @foreach ($project->plots as $plot)
                    <form id="delete-plot-{{ $plot->id }}" method="POST" action="{{ route('admin.projects.plots.destroy', [$project, $plot]) }}" class="hidden">@csrf @method('DELETE')</form>
                @endforeach
            @endif
        </section>

        {{-- Drawing the plots on the plan picture: choose a plot, click its corners, finish. --}}
        @if ($project->plots->isNotEmpty())
            <section class="mt-6 space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="plots-draw"
                     x-data="{
                        plots: @js($project->plots->map(fn ($plot) => ['id' => $plot->id, 'number' => $plot->number, 'shape' => $plot->shape ?? []])->values()),
                        current: @js($project->plots->first()->id), points: [], saved: false,
                        url: @js(route('admin.projects.plots.shape', [$project, '__plot__'])),
                        get drawn() { return this.plots.filter((plot) => plot.shape.length >= 3).length },
                        add(event) { const box = event.currentTarget.getBoundingClientRect(); this.points.push([+(((event.clientX - box.left) / box.width) * 100).toFixed(2), +(((event.clientY - box.top) / box.height) * 100).toFixed(2)]); this.saved = false },
                        save(points) { fetch(this.url.replace('__plot__', this.current), { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ points }) })
                            .then((r) => { if (r.ok) { this.plots.find((plot) => plot.id === this.current).shape = points; this.points = []; this.saved = true; const next = this.plots.find((plot) => plot.shape.length < 3); if (next && points.length) { this.current = next.id } } }) },
                        poly(shape) { return shape.map((point) => point.join(',')).join(' ') }
                     }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">{{ __('projects.admin.draw.title') }}</h2>
                    <p class="text-sm text-gray-600" x-text="@js(__('projects.admin.draw.drawn', ['count' => '__c__', 'total' => $project->plots->count()])).replace('__c__', drawn)"></p>
                </div>
                @if (! $project->plan_path)
                    <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('projects.admin.draw.need_plan') }}</p>
                @else
                    <p class="text-sm text-gray-600">{{ __('projects.admin.draw.hint') }}</p>
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <x-input-label for="draw-plot" :value="__('projects.admin.draw.plot')" />
                            <select id="draw-plot" x-model.number="current" @change="points = []" class="{{ $field }} w-40">
                                <template x-for="plot in plots" :key="plot.id"><option :value="plot.id" x-text="plot.number + (plot.shape.length >= 3 ? ' · ' + @js(__('projects.admin.draw.done')) : '')"></option></template>
                            </select>
                        </div>
                        <button type="button" class="rounded-md bg-brand-800 px-3 py-2 text-sm font-semibold text-white disabled:opacity-40" :disabled="points.length < 3" @click="save(points)">{{ __('projects.admin.draw.finish') }}</button>
                        <button type="button" class="rounded-md px-3 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 disabled:opacity-40" :disabled="!points.length" @click="points.pop()">{{ __('projects.admin.draw.undo') }}</button>
                        <button type="button" class="rounded-md px-3 py-2 text-sm font-semibold text-red-700 ring-1 ring-red-200" @click="save([])">{{ __('projects.admin.draw.clear') }}</button>
                        <span x-show="saved" x-cloak class="text-sm font-medium text-green-700">{{ __('projects.admin.draw.saved') }}</span>
                    </div>
                    <div class="relative cursor-crosshair select-none overflow-hidden rounded-xl border border-gray-200" @click="add($event)">
                        <img src="{{ $project->planUrl() }}" alt="" class="block w-full" draggable="false">
                        <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="pointer-events-none absolute inset-0 h-full w-full">
                            <template x-for="plot in plots" :key="'s' + plot.id">
                                <polygon x-show="plot.shape.length >= 3" :points="poly(plot.shape)" :fill="plot.id === current ? 'rgba(9,79,51,.45)' : 'rgba(52,163,107,.3)'" stroke="#094F33" stroke-width=".3" vector-effect="non-scaling-stroke"></polygon>
                            </template>
                            <polyline :points="poly(points)" fill="rgba(205,170,113,.35)" stroke="#CDAA71" stroke-width="2" vector-effect="non-scaling-stroke"></polyline>
                        </svg>
                    </div>
                @endif
            </section>
        @endif

        <form method="POST" action="{{ route('admin.projects.destroy', $project) }}" class="mt-6" onsubmit="return confirm(@js(__('projects.admin.delete_confirm')))">
            @csrf @method('DELETE')
            <button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('projects.admin.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
