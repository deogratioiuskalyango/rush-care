@php $t = fn ($k) => trans('plugins/rush-care::delivery.pin.'.$k); @endphp
{{-- Optional delivery pin. Leaflet loads only after the customer taps the button. --}}
<div class="rc-pin" data-rc-pin>
    <input type="hidden" name="rc_pin_lat" value="">
    <input type="hidden" name="rc_pin_lng" value="">
    <div class="rc-pin__row">
        <button type="button" class="btn btn-outline-primary rc-pin__btn" data-rc-pin-locate>{{ $t('use_location') }}</button>
        <button type="button" class="btn btn-link rc-pin__clear" data-rc-pin-clear hidden>{{ $t('clear') }}</button>
    </div>
    <p class="rc-pin__hint" data-rc-pin-status aria-live="polite">{{ $t('hint') }}</p>
    <div class="rc-pin__map" data-rc-pin-map role="region" aria-label="{{ $t('map_label') }}" hidden></div>
</div>
<style>
    .rc-pin { margin: 12px 0 16px; }
    .rc-pin__row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .rc-pin__btn { min-height: 48px; }
    .rc-pin__clear { min-height: 44px; }
    .rc-pin__hint { margin: 6px 0 0; font-size: 14px; color: #475569; }
    .rc-pin__map { height: 240px; margin-top: 10px; border-radius: 8px; border: 1px solid #cbd5e1; }
</style>
<script>
(function () {
    var box = document.querySelector('[data-rc-pin]');
    if (!box || box.dataset.ready) return;
    box.dataset.ready = '1';
    var lat = box.querySelector('[name=rc_pin_lat]'), lng = box.querySelector('[name=rc_pin_lng]');
    var status = box.querySelector('[data-rc-pin-status]'), mapEl = box.querySelector('[data-rc-pin-map]');
    var clearBtn = box.querySelector('[data-rc-pin-clear]'), map, marker;
    var text = @json(['finding' => $t('finding'), 'set' => $t('set'), 'denied' => $t('denied'), 'hint' => $t('hint')]);

    function set(p) { lat.value = p.lat.toFixed(6); lng.value = p.lng.toFixed(6); clearBtn.hidden = false; status.textContent = text.set; }
    function load(src, attrs) {
        return new Promise(function (ok, fail) {
            var el = document.createElement(src.slice(-3) === 'css' ? 'link' : 'script');
            Object.assign(el, attrs, src.slice(-3) === 'css' ? { rel: 'stylesheet', href: src } : { src: src });
            el.crossOrigin = 'anonymous'; el.onload = ok; el.onerror = fail; document.head.appendChild(el);
        });
    }
    function show(p) {
        mapEl.hidden = false;
        var ready = window.L ? Promise.resolve() : Promise.all([
            load('https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', { integrity: 'sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H' }),
            load('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', { integrity: 'sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH' }),
        ]);
        ready.then(function () {
            if (!map) {
                map = L.map(mapEl).setView([p.lat, p.lng], 16);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
                marker = L.marker([p.lat, p.lng], { draggable: true }).addTo(map);
                marker.on('dragend', function () { var q = marker.getLatLng(); set({ lat: q.lat, lng: q.lng }); });
                map.on('click', function (e) { marker.setLatLng(e.latlng); set({ lat: e.latlng.lat, lng: e.latlng.lng }); });
            } else { map.setView([p.lat, p.lng], 16); marker.setLatLng([p.lat, p.lng]); }
        }).catch(function () { mapEl.hidden = true; });   // pin still set without the map
    }
    box.querySelector('[data-rc-pin-locate]').addEventListener('click', function () {
        if (!navigator.geolocation) { status.textContent = text.denied; return; }
        status.textContent = text.finding;
        navigator.geolocation.getCurrentPosition(function (pos) {
            var p = { lat: pos.coords.latitude, lng: pos.coords.longitude }; set(p); show(p);
        }, function () { status.textContent = text.denied; }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });
    clearBtn.addEventListener('click', function () {
        lat.value = ''; lng.value = ''; clearBtn.hidden = true; mapEl.hidden = true; status.textContent = text.hint;
    });
})();
</script>
