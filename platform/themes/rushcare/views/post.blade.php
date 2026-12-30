@php Theme::layout('full-width'); @endphp
{!! Theme::partial('page-hero', [
    'title' => $post->name,
    'lede' => $post->description,
    'crumbs' => [
        ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
        ['label' => __('Health blog'), 'url' => route('public.rushcare.blog')],
        ['label' => $post->name, 'url' => $post->url],
    ],
]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl rc-article">
        <p class="rc-post__meta">{{ $post->created_at?->translatedFormat('d M Y') }}@if ($post->author?->name) · {{ $post->author->name }}@endif</p>
        @if ($post->image)
            <figure class="rc-article__hero">{!! RvMedia::image($post->image, $post->name, 'large') !!}</figure>
        @endif
        <div class="rc-prose ck-content">
            {!! BaseHelper::clean($post->content) !!}
        </div>
        <p class="rc-article__note">{{ __('This article is general information, not medical advice. Talk to a pharmacist or doctor about your own health.') }}</p>
        @if ($post->tags?->isNotEmpty())
            <p class="rc-article__tags">@foreach ($post->tags as $tag)<a class="rc-chip" href="{{ $tag->url }}">{{ $tag->name }}</a>@endforeach</p>
        @endif
    </div>
</section>
