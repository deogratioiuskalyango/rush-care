<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Domain\ZoneShape;
use Botble\RushCare\Models\DeliveryZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ZoneController extends BaseController
{
    public function index()
    {
        $this->pageTitle(trans('plugins/rush-care::delivery.delivery_zones'));

        $zones = DeliveryZone::query()->orderBy('order')->orderBy('name')->get();
        $mapZones = $zones->values()->map(fn (DeliveryZone $z, int $i) => [
            'id' => $z->getKey(), 'name' => $z->name, 'keywords' => (array) $z->keywords, 'eta' => $z->eta_text,
            'active' => $z->active, 'cold' => $z->cold_chain_ok, 'area' => $z->area, 'color' => $z->color ?: ZoneShape::COLORS[$i % count(ZoneShape::COLORS)],
            'update' => route('rush-care.zones.update', $z), 'toggle' => route('rush-care.zones.toggle', $z),
        ]);

        return view('plugins/rush-care::admin.zones.index', [
            'zones' => $zones, 'mapZones' => $mapZones, 'colors' => ZoneShape::COLORS,
            'selected' => (string) request()->query('zone', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $zone = DeliveryZone::query()->create([
            ...$this->validated($request),
            'order' => (int) DeliveryZone::query()->max('order') + 1,
        ]);

        return redirect()->route('rush-care.zones.index', ['zone' => $zone->getKey()])->with('rc_ok', trans('plugins/rush-care::delivery.zone_added'));
    }

    public function update(Request $request, DeliveryZone $zone): RedirectResponse
    {
        $zone->update($this->validated($request));

        return redirect()->route('rush-care.zones.index', ['zone' => $zone->getKey()])->with('rc_ok', trans('plugins/rush-care::delivery.zone_saved'));
    }

    /** @return array{name: string, keywords: list<string>, eta_text: ?string, color: ?string, area: ?array<string, mixed>, cold_chain_ok: bool} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'keywords' => ['required', 'string', 'max:1000'],
            'eta_text' => ['nullable', 'string', 'max:120'],
            'color' => ['nullable', Rule::in(ZoneShape::COLORS)],
            'area' => ['nullable', 'string', 'max:200000'],
            'cold_chain_ok' => ['nullable', 'boolean'],
        ]);

        try {
            $area = ZoneShape::normalize($data['area'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['area' => $e->getMessage()]);
        }

        return [
            'name' => $data['name'],
            'keywords' => $this->keywords($data['keywords']),
            'eta_text' => $data['eta_text'] ?? null,
            'color' => $data['color'] ?? null,
            'area' => $area,
            'cold_chain_ok' => (bool) ($data['cold_chain_ok'] ?? false),
        ];
    }

    /** Kampala divisions and nearby Wakiso areas as a starting point; edit them to match real rider routes. */
    public function defaults(): RedirectResponse
    {
        $zones = [
            'Kampala Central' => 'Kampala Central, Nakasero, Kololo, Old Kampala, Kamwokya, Wandegeya, Mulago',
            'Nakawa' => 'Nakawa, Ntinda, Bugolobi, Naguru, Kyambogo, Kiwatule, Kisaasi, Bukoto, Mutungo',
            'Makindye' => 'Makindye, Kansanga, Kabalagala, Muyenga, Nsambya, Ggaba, Kibuli, Lukuli',
            'Rubaga' => 'Rubaga, Lubaga, Mengo, Namirembe, Kasubi, Nateete, Mutundwe, Busega',
            'Kawempe' => 'Kawempe, Kalerwe, Bwaise, Mpererwe, Kanyanya, Kyebando',
            'Wakiso (near Kampala)' => 'Wakiso, Kira, Najjera, Namugongo, Bweyogerere, Kireka, Seeta, Nansana, Entebbe Road, Kajjansi, Bwebajja',
        ];
        $order = 0;
        foreach ($zones as $name => $keywords) {
            DeliveryZone::query()->firstOrCreate(['name' => $name], ['keywords' => $this->keywords($keywords), 'order' => $order++]);
        }

        return back()->with('rc_ok', trans('plugins/rush-care::delivery.kampala_and_wakiso_zones_added_check_the_area_na'));
    }

    public function toggle(DeliveryZone $zone): RedirectResponse
    {
        $zone->forceFill(['active' => ! $zone->active])->save();

        return redirect()->route('rush-care.zones.index', ['zone' => $zone->getKey()])->with('rc_ok', trans('plugins/rush-care::delivery.zone_updated'));
    }

    private function keywords(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $text)))));
    }
}
