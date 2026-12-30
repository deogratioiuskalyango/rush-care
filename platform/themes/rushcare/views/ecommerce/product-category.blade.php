@php Theme::layout('full-width'); @endphp
{!! Theme::partial('listing', ['title' => $category->name, 'lede' => \Illuminate\Support\Str::limit(strip_tags((string) $category->description), 120) ?: null, 'products' => $products, 'current' => $category->getKey()]) !!}
