@php Theme::layout('full-width'); @endphp
{!! Theme::partial('listing', ['title' => $tag->name, 'products' => $products]) !!}
