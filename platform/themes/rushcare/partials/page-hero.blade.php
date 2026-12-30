<section class="rc-pagehero">
    <div class="container-xl">
        @if (! empty($crumbs))
            <nav class="rc-crumbs" aria-label="{{ __('Breadcrumb') }}">
                <ol>
                    @foreach ($crumbs as $crumb)
                        <li>@if (! $loop->last)<a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>@else<span aria-current="page">{{ $crumb['label'] }}</span>@endif</li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <h1 class="rc-pagehero__title">{{ $title }}</h1>
        @if (! empty($lede))<p class="rc-pagehero__lede">{{ $lede }}</p>@endif
    </div>
</section>
