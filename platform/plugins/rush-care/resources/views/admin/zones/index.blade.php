@extends(BaseHelper::getAdminMasterLayoutTemplate())

@php
    $colorNames = ['#0F766E' => trans('plugins/rush-care::delivery.teal'), '#2563EB' => trans('plugins/rush-care::delivery.blue'), '#C2410C' => trans('plugins/rush-care::delivery.orange'), '#7C3AED' => trans('plugins/rush-care::delivery.violet'), '#BE123C' => trans('plugins/rush-care::delivery.rose'), '#4D7C0F' => trans('plugins/rush-care::delivery.olive'), '#A16207' => trans('plugins/rush-care::delivery.amber'), '#0E7490' => trans('plugins/rush-care::delivery.cyan')];
    $old = $errors->any() && old('_zone') ? [
        'zone' => old('_zone'), 'name' => old('name'), 'keywords' => old('keywords'), 'eta' => old('eta_text'),
        'color' => old('color'), 'area' => old('area'), 'cold' => (bool) old('cold_chain_ok'),
    ] : null;
    $pageData = [
        'zones' => $mapZones, 'colors' => $colors, 'selected' => $selected, 'old' => $old,
        'store' => route('rush-care.zones.store'),
        'text' => [
            'new' => trans('plugins/rush-care::delivery.new_zone'), 'none' => trans('plugins/rush-care::delivery.nothing_drawn_yet_tap_draw_then_place_the_corner'),
            'parts' => trans('plugins/rush-care::delivery.drawn_part_s_tap_reshape_to_drag_the_corners'), 'editing' => trans('plugins/rush-care::delivery.drag_a_corner_to_move_it_drag_a_middle_point_to'),
            'leave' => trans('plugins/rush-care::delivery.you_have_changes_that_are_not_saved_leave_withou'), 'off' => trans('plugins/rush-care::delivery.switch_off'), 'on' => trans('plugins/rush-care::delivery.switch_on'),
            'clear' => trans('plugins/rush-care::delivery.remove_the_drawn_area_for_this_zone'),
        ],
    ];
@endphp

@push('header')
    {{-- Admin page only. Leaflet 1.9.4 and Geoman free 2.20.9 (both MIT), pinned with integrity hashes. --}}
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
    <link rel="stylesheet" href="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.20.9/dist/leaflet-geoman.css" integrity="sha384-++juJE6hRzkkV4Ri9H2C+3yjCTdEk4PaZxptm3cpgKKjuMcAHErn35Q/0sGitZCR" crossorigin="anonymous">
    <style>
        .rc-zones { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); }
        .rc-zones__map { order: -1; overflow: hidden; position: relative; }
        #rc-zone-map { height: 55vh; min-height: 320px; background: #eef1f4; }
        @media (min-width: 992px) {
            .rc-zones { grid-template-columns: 360px minmax(0, 1fr); align-items: start; }
            .rc-zones__map { order: 0; position: sticky; top: 16px; }
            #rc-zone-map { height: calc(100vh - 210px); min-height: 520px; }
        }
        /* Quiet the base map so the zone colours carry the page. */
        #rc-zone-map .leaflet-tile-pane { filter: saturate(.35) contrast(.92) brightness(1.04); }

        .rc-zone-item { display: flex; align-items: center; gap: 12px; min-height: 56px; text-align: left; }
        .rc-zone-item__name { font-weight: 600; display: block; overflow-wrap: anywhere; }
        .rc-zone-item__meta { display: block; font-size: .8125rem; color: var(--bb-secondary-color, #5f6b7a); }
        .rc-swatch { flex: none; width: 14px; height: 14px; border-radius: 4px; background: var(--c); box-shadow: inset 0 0 0 1px rgb(0 0 0 / .15); }
        .rc-zone-item.is-off .rc-swatch { background: repeating-linear-gradient(45deg, #9ca3af 0 3px, #e5e7eb 3px 6px); }

        .rc-colors { display: grid; grid-template-columns: repeat(8, minmax(0, 44px)); gap: 6px; border: 0; padding: 0; margin: 0; }
        .rc-colors input { position: absolute; opacity: 0; pointer-events: none; }
        .rc-colors label { aspect-ratio: 1; min-height: 32px; border-radius: 8px; background: var(--c); cursor: pointer; display: grid; place-items: center; box-shadow: inset 0 0 0 1px rgb(0 0 0 / .15); }
        .rc-colors input:checked + label { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--c); }
        .rc-colors input:checked + label::after { content: ""; width: 10px; height: 10px; border-radius: 50%; background: #fff; }
        .rc-colors input:focus-visible + label { outline: 2px solid #111827; outline-offset: 4px; }

        .rc-shape { border: 1px solid var(--bb-border-color, #e6e7e9); border-radius: 10px; padding: 12px; }
        .rc-shape__tools { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 10px; }
        .rc-shape__tools .btn { min-height: 44px; }
        .rc-shape__tools .btn[aria-pressed="true"] { background: var(--c, #0F766E); border-color: var(--c, #0F766E); color: #fff; }

        .rc-map-hint { position: absolute; z-index: 500; left: 50%; bottom: 32px; transform: translateX(-50%); max-width: calc(100% - 24px);
            background: #111827; color: #fff; font-size: .875rem; padding: 8px 14px; border-radius: 999px; box-shadow: 0 4px 16px rgb(0 0 0 / .18); text-align: center; }
        .rc-map-fit { position: absolute; z-index: 500; right: 12px; top: 12px; min-height: 36px; }
        .rc-zone-tip { font-weight: 600; }
        @media (prefers-reduced-motion: reduce) { #rc-zone-map * { transition: none !important; } }
    </style>
@endpush

@section('content')
    @include('plugins/rush-care::admin._flash')

    <div class="rc-zones">
        <div class="card rc-zones__side">
            {{-- List of zones --}}
            <div id="rc-zone-list">
                <div class="card-header d-flex align-items-center gap-2">
                    <h3 class="card-title mb-0">{{ trans('plugins/rush-care::delivery.zones') }} <span class="text-muted fw-normal">{{ $zones->count() }}</span></h3>
                    <button type="button" class="btn btn-primary ms-auto" id="rc-zone-new">{{ trans('plugins/rush-care::delivery.new_zone') }}</button>
                </div>
                @if ($zones->isEmpty())
                    <div class="card-body text-center py-4">
                        <p class="text-muted">{{ trans('plugins/rush-care::delivery.no_zones_yet_draw_your_first_one_on_the_map_or_s') }}</p>
                        <form method="POST" action="{{ route('rush-care.zones.defaults') }}">@csrf<button class="btn btn-outline-primary">{{ trans('plugins/rush-care::delivery.add_kampala_and_wakiso_zones') }}</button></form>
                    </div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach ($mapZones as $z)
                            <button type="button" class="list-group-item list-group-item-action rc-zone-item @unless ($z['active']) is-off @endunless" data-zone="{{ $z['id'] }}">
                                <span class="rc-swatch" style="--c: {{ $z['color'] }}" aria-hidden="true"></span>
                                <span>
                                    <span class="rc-zone-item__name">{{ $z['name'] }} @unless ($z['active'])<span class="badge bg-secondary text-secondary-fg ms-1">{{ trans('plugins/rush-care::delivery.off') }}</span>@endunless</span>
                                    <span class="rc-zone-item__meta">
                                        {{ trans_choice(':count area name|:count area names', count($z['keywords']), ['count' => count($z['keywords'])]) }}
                                        · {{ $z['area'] ? trans('plugins/rush-care::delivery.drawn_on_map') : trans('plugins/rush-care::delivery.not_drawn_yet') }}
                                        @if ($z['eta']) · {{ $z['eta'] }} @endif
                                        @if ($z['cold']) · {{ trans('plugins/rush-care::delivery.keep_cold_ok') }} @endif
                                    </span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endif
                <div class="card-footer small text-muted">
                    {{ trans('plugins/rush-care::delivery.an_order_goes_to_the_first_switched_on_zone_whos') }}
                </div>
            </div>

            {{-- One zone, opened from the list or the map --}}
            <form id="rc-zone-form" method="POST" action="{{ route('rush-care.zones.store') }}" hidden>
                @csrf
                <input type="hidden" name="_zone" id="rc-z-id">
                <input type="hidden" name="area" id="rc-z-area">
                <div class="card-header d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-ghost-secondary btn-sm" id="rc-zone-back">← {{ trans('plugins/rush-care::delivery.all_zones') }}</button>
                    <h3 class="card-title mb-0 ms-1 text-truncate" id="rc-z-title">{{ trans('plugins/rush-care::delivery.new_zone') }}</h3>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="rc-z-name">{{ trans('plugins/rush-care::delivery.name') }}</label>
                        <input class="form-control" id="rc-z-name" name="name" required maxlength="120" autocomplete="off">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="rc-z-kw">{{ trans('plugins/rush-care::delivery.area_names_separated_by_commas') }}</label>
                        <textarea class="form-control" id="rc-z-kw" name="keywords" rows="3" required maxlength="1000" placeholder="Ntinda, Kiwatule, Naguru" aria-describedby="rc-z-kw-help"></textarea>
                        <div class="form-hint" id="rc-z-kw-help">{{ trans('plugins/rush-care::delivery.these_names_are_matched_against_the_customer_s_a') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="rc-z-eta">{{ trans('plugins/rush-care::delivery.timing_optional') }}</label>
                        <input class="form-control" id="rc-z-eta" name="eta_text" maxlength="120" placeholder="{{ trans('plugins/rush-care::delivery.same_day') }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-check"><input type="hidden" name="cold_chain_ok" value="0"><input class="form-check-input" type="checkbox" name="cold_chain_ok" value="1" id="rc-z-cold" aria-describedby="rc-z-cold-help"><span class="form-check-label">{{ trans('plugins/rush-care::delivery.keep_cold_medicines_can_be_delivered_here') }}</span></label>
                        <div class="form-hint" id="rc-z-cold-help">{{ trans('plugins/rush-care::delivery.tick_only_if_riders_carry_a_cool_box_and_reach_t') }}</div>
                    </div>
                    <fieldset class="mb-3">
                        <legend class="form-label">{{ trans('plugins/rush-care::delivery.colour_on_the_map') }}</legend>
                        <div class="rc-colors">
                            @foreach ($colors as $i => $c)
                                <input type="radio" name="color" value="{{ $c }}" id="rc-z-c{{ $i }}">
                                <label for="rc-z-c{{ $i }}" style="--c: {{ $c }}" title="{{ $colorNames[$c] }}"><span class="visually-hidden">{{ $colorNames[$c] }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="rc-shape" id="rc-shape">
                        <div class="fw-semibold">{{ trans('plugins/rush-care::delivery.area_on_the_map') }}</div>
                        <div class="small text-muted" id="rc-shape-status" aria-live="polite"></div>
                        <div class="rc-shape__tools">
                            <button type="button" class="btn btn-outline-secondary" id="rc-draw" aria-pressed="false">{{ trans('plugins/rush-care::delivery.draw') }}</button>
                            <button type="button" class="btn btn-outline-secondary" id="rc-edit" aria-pressed="false">{{ trans('plugins/rush-care::delivery.reshape') }}</button>
                            <button type="button" class="btn btn-outline-danger" id="rc-clear">{{ trans('plugins/rush-care::delivery.clear') }}</button>
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex gap-2">
                    <button class="btn btn-primary flex-fill" id="rc-save">{{ trans('plugins/rush-care::delivery.save_zone') }}</button>
                    <button type="submit" form="rc-zone-toggle" class="btn btn-outline-secondary" id="rc-toggle"></button>
                </div>
            </form>
            <form id="rc-zone-toggle" method="POST" hidden>@csrf</form>
        </div>

        <div class="card rc-zones__map">
            <div id="rc-zone-map" aria-label="{{ trans('plugins/rush-care::delivery.map_of_delivery_zones') }}"></div>
            <div class="rc-map-hint" id="rc-map-hint" role="status" hidden>{{ trans('plugins/rush-care::delivery.tap_the_map_to_place_corners_tap_the_first_corne') }}</div>
            <button type="button" class="btn btn-light btn-sm rc-map-fit" id="rc-fit">{{ trans('plugins/rush-care::delivery.show_all_zones') }}</button>
        </div>
    </div>

    <script type="application/json" id="rc-zones-data">@json($pageData)</script>
@endsection

@push('footer')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
    <script src="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.20.9/dist/leaflet-geoman.js" integrity="sha384-qfjIOOX77M9SsdLoiaIOi5WwZRdSmmoI1ENKzjHA/Fwn+If+lo+6jLE1Jfy45MZ7" crossorigin="anonymous"></script>
    <script>
    (() => {
        if (!window.L) { document.getElementById('rc-zone-map').textContent = 'The map could not load. Check the internet connection; you can still edit names and area names.'; }
        const data = JSON.parse(document.getElementById('rc-zones-data').textContent);
        const t = data.text;
        const $ = (id) => document.getElementById(id);
        const form = $('rc-zone-form'), list = $('rc-zone-list'), hint = $('rc-map-hint');
        const KAMPALA = [0.3476, 32.5825];
        const zones = Object.fromEntries(data.zones.map((z) => [z.id, z]));
        const groups = {};
        let current = null, dirty = false, editing = false;

        const map = window.L ? L.map('rc-zone-map', { zoomControl: true }).setView(KAMPALA, 12) : null;
        if (map) {
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
            map.pm.setGlobalOptions({ allowSelfIntersection: false, snappable: true, snapDistance: 15 });
        }

        const style = (z, focus, dim) => ({
            color: z.active ? z.color : '#6b7280', fillColor: z.active ? z.color : '#9ca3af',
            weight: focus ? 3 : 1.5, opacity: dim ? .45 : 1, fillOpacity: focus ? .3 : (dim ? .06 : .16),
            dashArray: z.active ? null : '6 6',
        });
        const parts = (area) => !area ? [] : (area.type === 'MultiPolygon' ? area.coordinates : [area.coordinates])
            .map((rings) => L.GeoJSON.coordsToLatLngs(rings, 1));

        function fillGroup(z) {
            const g = groups[z.id] || (groups[z.id] = L.featureGroup().addTo(map));
            g.clearLayers();
            parts(z.area).forEach((ll) => addPart(g, L.polygon(ll), z));
            return g;
        }
        function addPart(g, layer, z) {
            layer.on('click', (e) => { L.DomEvent.stopPropagation(e); if (!current || current.id !== z.id) select(z.id); });
            layer.on('pm:edit', sync);
            layer.bindTooltip(() => (current && current.id === z.id ? ($('rc-z-name').value || z.name) : z.name) || t.new, { sticky: true, className: 'rc-zone-tip' });
            g.addLayer(layer);
            if (editing) layer.pm.enable();
        }
        function geometry(g) {
            const polys = g ? g.getLayers().map((l) => l.toGeoJSON().geometry.coordinates) : [];
            if (!polys.length) return '';
            return JSON.stringify(polys.length === 1 ? { type: 'Polygon', coordinates: polys[0] } : { type: 'MultiPolygon', coordinates: polys });
        }
        function restyle() {
            Object.entries(groups).forEach(([id, g]) => {
                const z = id === 'new' ? current : zones[id];
                if (z) g.setStyle(style(z, current && current.id === id, current && current.id !== id));
            });
        }
        function fitAll() {
            if (!map) return;
            const b = L.latLngBounds([]);
            Object.values(groups).forEach((g) => g.getLayers().length && b.extend(g.getBounds()));
            b.isValid() ? map.fitBounds(b, { padding: [32, 32], maxZoom: 15 }) : map.setView(KAMPALA, 12);
        }
        function status() {
            const n = groups[current.id] ? groups[current.id].getLayers().length : 0;
            $('rc-shape-status').textContent = editing ? t.editing : (n ? t.parts.replace(':count', n) : t.none);
            $('rc-edit').disabled = !n; $('rc-clear').disabled = !n; $('rc-draw').disabled = !map;
        }
        function sync() {
            $('rc-z-area').value = geometry(groups[current.id]);
            dirty = true; status();
        }
        function setEditing(on) {
            editing = on && !!current;
            $('rc-edit').setAttribute('aria-pressed', String(editing));
            Object.values(groups).forEach((g) => g.eachLayer((l) => l.pm && l.pm.disable()));
            if (editing && groups[current.id]) groups[current.id].eachLayer((l) => l.pm.enable());
            if (current) status();
        }
        function stopDrawing() {
            if (map) map.pm.disableDraw();
            hint.hidden = true; $('rc-draw').setAttribute('aria-pressed', 'false');
        }

        function select(id, old) {
            if (dirty && !confirm(t.leave)) return;
            closeZone(true);
            const z = id === 'new'
                ? { id: 'new', name: '', keywords: [], eta: '', cold: false, active: true, area: null, color: data.colors[data.zones.length % data.colors.length] }
                : zones[id];
            if (!z) return;
            current = z;
            if (old) Object.assign(z, { name: old.name || '', keywords: (old.keywords || '').split(','), eta: old.eta || '', cold: !!old.cold, color: old.color || z.color, area: old.area ? JSON.parse(old.area) : null });
            if (map) fillGroup(z);

            form.action = id === 'new' ? data.store : z.update;
            $('rc-z-id').value = id;
            $('rc-z-title').textContent = z.name || t.new;
            $('rc-z-name').value = z.name; $('rc-z-kw').value = z.keywords.map((k) => k.trim()).filter(Boolean).join(', '); $('rc-z-eta').value = z.eta || ''; $('rc-z-cold').checked = !!z.cold;
            form.querySelectorAll('input[name=color]').forEach((r) => { r.checked = r.value === z.color; });
            // Without the map, keep the stored area untouched.
            $('rc-z-area').value = map ? geometry(groups[id]) : (z.area ? JSON.stringify(z.area) : '');
            $('rc-shape').style.setProperty('--c', z.color);
            $('rc-toggle').hidden = id === 'new';
            if (id !== 'new') { $('rc-zone-toggle').action = z.toggle; $('rc-toggle').textContent = z.active ? t.off : t.on; }

            list.hidden = true; form.hidden = false;
            history.replaceState(null, '', id === 'new' ? location.pathname : location.pathname + '?zone=' + id);
            dirty = !!old; restyle(); status();
            if (map) {
                const g = groups[id];
                if (g && g.getLayers().length) map.fitBounds(g.getBounds(), { padding: [48, 48], maxZoom: 16 });
                else startDrawing(); // nothing drawn yet: go straight to drawing
            }
            $('rc-z-name').focus({ preventScroll: true });
        }
        function closeZone(silent) {
            if (!current) return;
            stopDrawing(); setEditing(false);
            if (current.id === 'new') { if (groups.new) { map.removeLayer(groups.new); delete groups.new; } }
            else if (map && dirty) { fillGroup(zones[current.id]); }
            current = null; dirty = false;
            if (!silent) {
                form.hidden = true; list.hidden = false;
                history.replaceState(null, '', location.pathname);
                restyle();
            }
        }
        function startDrawing() {
            if (!map || !current) return;
            setEditing(false);
            groups[current.id] || (groups[current.id] = L.featureGroup().addTo(map));
            map.pm.enableDraw('Polygon', {
                pathOptions: style(current, true), templineStyle: { color: current.color }, hintlineStyle: { color: current.color, dashArray: '5 5' },
            });
            hint.hidden = false; $('rc-draw').setAttribute('aria-pressed', 'true');
        }

        if (map) {
            map.on('pm:create', (e) => {
                map.removeLayer(e.layer);
                if (!current) return;
                addPart(groups[current.id], e.layer, current);
                stopDrawing(); restyle(); sync();
            });
            map.on('pm:drawend', () => { hint.hidden = true; $('rc-draw').setAttribute('aria-pressed', 'false'); });
            data.zones.forEach(fillGroup);
            restyle(); fitAll();
        }

        document.querySelectorAll('.rc-zone-item').forEach((b) => b.addEventListener('click', () => select(b.dataset.zone)));
        $('rc-zone-new').addEventListener('click', () => select('new'));
        $('rc-zone-back').addEventListener('click', () => { if (!dirty || confirm(t.leave)) { dirty = false; closeZone(false); } });
        $('rc-draw').addEventListener('click', () => (map && map.pm.globalDrawModeEnabled() ? stopDrawing() : startDrawing()));
        $('rc-edit').addEventListener('click', () => { stopDrawing(); setEditing(!editing); });
        $('rc-clear').addEventListener('click', () => {
            if (!groups[current.id] || !confirm(t.clear)) return;
            setEditing(false); groups[current.id].clearLayers(); sync();
        });
        $('rc-fit').addEventListener('click', fitAll);
        $('rc-z-name').addEventListener('input', (e) => { dirty = true; $('rc-z-title').textContent = e.target.value || t.new; });
        ['rc-z-kw', 'rc-z-eta'].forEach((id) => $(id).addEventListener('input', () => { dirty = true; }));
        $('rc-z-cold').addEventListener('change', () => { dirty = true; });
        form.querySelectorAll('input[name=color]').forEach((r) => r.addEventListener('change', () => {
            current.color = r.value; dirty = true; $('rc-shape').style.setProperty('--c', r.value); restyle();
        }));
        form.addEventListener('submit', () => { if (map) { stopDrawing(); setEditing(false); $('rc-z-area').value = geometry(groups[current.id]); } dirty = false; });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && map && map.pm.globalDrawModeEnabled()) stopDrawing(); });
        window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

        if (data.old && (zones[data.old.zone] || data.old.zone === 'new')) select(data.old.zone, data.old);
        else if (data.selected && zones[data.selected]) select(data.selected);
        if (map) setTimeout(() => map.invalidateSize(), 0);
    })();
    </script>
@endpush
