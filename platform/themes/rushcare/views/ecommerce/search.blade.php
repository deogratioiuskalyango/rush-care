@php Theme::layout('full-width'); @endphp
@if ($rcSearchedFor = request()->attributes->get('rc_searched_for'))
    <p class="container-xl rc-search-note" role="status">{{ __('Showing results for :generic (you searched :term)', ['generic' => $query, 'term' => $rcSearchedFor]) }}</p>
@endif
{!! Theme::partial('listing', ['title' => __('Results for “:query”', ['query' => $query]), 'products' => $products]) !!}
