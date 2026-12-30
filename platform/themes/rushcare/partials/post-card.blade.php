<article class="rc-post" data-rc-reveal>
    <a class="rc-post__media" href="{{ $post->url }}" tabindex="-1" aria-hidden="true">
        @if ($post->image)
            {!! RvMedia::image($post->image, $post->name, 'medium', attributes: ['loading' => 'lazy']) !!}
        @else
            <span class="rc-post__placeholder">{!! Theme::partial('icon', ['name' => 'leaf', 'size' => 40]) !!}</span>
        @endif
    </a>
    <div class="rc-post__body">
        <p class="rc-post__meta">{{ $post->created_at?->translatedFormat('d M Y') }}@if ($post->categories?->first()) · {{ $post->categories->first()->name }}@endif</p>
        <h3 class="rc-post__title"><a href="{{ $post->url }}">{{ $post->name }}</a></h3>
        @if ($post->description)<p class="rc-post__excerpt">{{ \Illuminate\Support\Str::limit(strip_tags($post->description), 140) }}</p>@endif
    </div>
</article>
