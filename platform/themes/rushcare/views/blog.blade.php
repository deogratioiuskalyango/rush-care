@php Theme::layout('full-width'); @endphp
{!! Theme::partial('page-hero', [
    'title' => $title ?? __('Health blog'),
    'lede' => $lede ?? __('Practical health tips from our pharmacists.'),
    'crumbs' => array_filter([
        ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
        ['label' => __('Health blog'), 'url' => route('public.rushcare.blog')],
        isset($title) ? ['label' => $title, 'url' => request()->url()] : null,
    ]),
]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl">
        @if ($posts->isNotEmpty())
            <div class="rc-posts">
                @foreach ($posts as $post)
                    {!! Theme::partial('post-card', ['post' => $post]) !!}
                @endforeach
            </div>
            <div class="rc-pagination">{!! $posts->withQueryString()->links() !!}</div>
        @else
            <div class="rc-empty"><p>{{ rc_setup_hint(__('No articles yet. Write one in Admin → Blog → Posts.'), __('No articles yet. Check back soon for health tips from our pharmacists.')) }}</p></div>
        @endif
    </div>
</section>
