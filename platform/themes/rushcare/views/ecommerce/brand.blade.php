@php Theme::layout('full-width'); @endphp
{!! Theme::partial('listing', ['title' => $brand->name, 'products' => $products]) !!}
