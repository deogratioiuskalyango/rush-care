@php Theme::layout('full-width'); @endphp
{!! Theme::partial('page-hero', [
    'title' => __('Careers'),
    'lede' => __('Join the team that keeps our community healthy: pharmacists, dispensers, riders and customer care.'),
    'crumbs' => [
        ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
        ['label' => __('Careers'), 'url' => route('public.careers')],
    ],
]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl">
        @if ($careers->isNotEmpty())
            <ul class="rc-jobs">
                @foreach ($careers as $career)
                    <li class="rc-job" data-rc-reveal>
                        <div>
                            <h2 class="rc-job__title"><a href="{{ $career->url }}">{{ $career->name }}</a></h2>
                            <p class="rc-job__meta">
                                @if ($career->employment_type_label)<span class="rc-chip">{{ __($career->employment_type_label) }}</span>@endif
                                @if ($career->location)<span>{!! Theme::partial('icon', ['name' => 'pin', 'size' => 15]) !!} {{ $career->location }}</span>@endif
                                @if ($career->salary)<span>{{ $career->salary }}</span>@endif
                            </p>
                            @if ($career->description)<p class="rc-job__desc">{{ \Illuminate\Support\Str::limit($career->description, 180) }}</p>@endif
                        </div>
                        <a class="rc-btn rc-btn--primary" href="{{ $career->url }}">{{ __('View job') }}</a>
                    </li>
                @endforeach
            </ul>
            <div class="rc-pagination">{!! $careers->links() !!}</div>
        @else
            <div class="rc-empty"><p>{{ __('No open jobs right now. Check back soon, or send your CV to us through the contact page.') }}</p>
                <a class="rc-btn rc-btn--primary" href="{{ route('public.rushcare.contact') }}">{{ __('Contact us') }}</a></div>
        @endif
    </div>
</section>
