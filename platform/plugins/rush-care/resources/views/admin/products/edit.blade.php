@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')
    @php($classes = ['UNCLASSIFIED' => __('Unclassified (blocked in drug shops)'), 'A' => 'A', 'B1' => 'B1', 'B2' => 'B2', 'C' => 'C', 'EXEMPT' => __('Exempt'), 'NON_MEDICINE' => __('Not a medicine')])
    <div class="row"><div class="col-lg-7">
    <x-core::card>
        <x-core::card.body>
            <form method="POST" action="{{ $product->exists ? route('rush-care.products.update', $product) : route('rush-care.products.store') }}">
                @csrf
                <div class="mb-3"><label class="form-label" for="p-name">{{ __('Name as on the pack') }}</label><input class="form-control" id="p-name" name="name" value="{{ old('name', $product->name) }}" required maxlength="200"></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="p-generic">{{ __('Generic name') }}</label><input class="form-control" id="p-generic" name="generic_name" value="{{ old('generic_name', $product->generic_name) }}" maxlength="200"></div>
                    <div class="col-md-3"><label class="form-label" for="p-strength">{{ __('Strength') }}</label><input class="form-control" id="p-strength" name="strength" value="{{ old('strength', $product->strength) }}" maxlength="60"></div>
                    <div class="col-md-3"><label class="form-label" for="p-form">{{ __('Form') }}</label><input class="form-control" id="p-form" name="form" value="{{ old('form', $product->form) }}" maxlength="60"></div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label" for="p-unit">{{ __('Smallest unit sold') }}</label><input class="form-control" id="p-unit" name="base_unit" value="{{ old('base_unit', $product->base_unit) }}" required maxlength="24" placeholder="tablet"></div>
                    <div class="col-md-8"><label class="form-label" for="p-packs">{{ __('Packs and how many units each holds') }}</label><input class="form-control" id="p-packs" name="packs" value="{{ old('packs', $packs) }}" maxlength="300" placeholder="strip=10, box=100" aria-describedby="p-packs-hint"><div class="form-hint" id="p-packs-hint">{{ __('Leave blank if it is only sold whole.') }}</div></div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="p-nda">{{ __('NDA registration number') }}</label><input class="form-control" id="p-nda" name="nda_reg_no" value="{{ old('nda_reg_no', $product->nda_reg_no) }}" maxlength="40" aria-describedby="p-nda-hint"><div class="form-hint" id="p-nda-hint">{{ __('As printed on the pack or in the NDA register. Shown on the website product page. Leave blank if you do not have it.') }}</div></div>
                </div>
                <fieldset class="border rounded p-3 mb-3">
                    <legend class="fs-5 px-1 w-auto">{{ __('Pharmacist check') }}</legend>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="p-class">{{ __('NDA class') }}</label>
                            <select class="form-select" id="p-class" name="drug_class">@foreach ($classes as $value => $label)<option value="{{ $value }}" @selected(old('drug_class', $product->drug_class) === $value)>{{ $label }}</option>@endforeach</select></div>
                        <div class="col-md-6 d-flex align-items-end"><label class="form-check"><input type="hidden" name="is_antimicrobial" value="0"><input class="form-check-input" type="checkbox" name="is_antimicrobial" value="1" @checked(old('is_antimicrobial', $product->is_antimicrobial))><span class="form-check-label">{{ __('Antimicrobial (antibiotic, antifungal, antimalarial…)') }}</span></label></div>
                        <div class="col-12"><label class="form-check"><input type="hidden" name="cold_chain" value="0"><input class="form-check-input" type="checkbox" name="cold_chain" value="1" @checked(old('cold_chain', $product->cold_chain))><span class="form-check-label">{{ __('Keep cold (2–8 °C): stored in the fridge, delivered only where cold delivery is possible') }}</span></label></div>
                    </div>
                    <label class="form-check mt-3"><input type="hidden" name="reviewed" value="0"><input class="form-check-input" type="checkbox" name="reviewed" value="1"><span class="form-check-label">{{ __('I am a pharmacist and I checked the class, antimicrobial and keep-cold flags against the current NDA list and the product label.') }}</span></label>
                    <p class="small text-muted mb-0 mt-2">@if ($product->reviewed_at){{ __('Last checked :date.', ['date' => $product->reviewed_at->format('j M Y')]) }} @endif{{ __('Changing the class or a flag without ticking this puts the product back on the "Needs check" list.') }}</p>
                </fieldset>
                <div class="d-flex gap-2"><button class="btn btn-primary">{{ __('Save') }}</button><a class="btn btn-outline-secondary" href="{{ route('rush-care.products.index') }}">{{ __('Back to list') }}</a></div>
            </form>
        </x-core::card.body>
    </x-core::card>
    </div></div>
@endsection
