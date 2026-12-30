@php Theme::layout('full-width'); @endphp
{!! Theme::partial('listing', ['title' => __('All products'), 'products' => $products]) !!}
