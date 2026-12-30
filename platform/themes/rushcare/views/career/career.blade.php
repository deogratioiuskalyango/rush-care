@php
    Theme::layout('full-width');
    $open = $career->is_open;
    $subject = __('Application: :job', ['job' => $career->name]);
    $email = rc_store('email');
    $wa = rc_whatsapp_url(__('Hello, I would like to apply for the job: :job', ['job' => $career->name]));
@endphp
{!! Theme::partial('page-hero', [
    'title' => $career->name,
    'crumbs' => [
        ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
        ['label' => __('Careers'), 'url' => route('public.careers')],
        ['label' => $career->name, 'url' => $career->url],
    ],
]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl rc-jobpage">
        <article class="rc-jobpage__main">
            <p class="rc-job__meta">
                @if ($career->employment_type_label)<span class="rc-chip">{{ __($career->employment_type_label) }}</span>@endif
                @if ($career->location)<span>{!! Theme::partial('icon', ['name' => 'pin', 'size' => 15]) !!} {{ $career->location }}</span>@endif
                @if ($career->salary)<span>{{ $career->salary }}</span>@endif
            </p>
            @if ($career->description)<p class="rc-lede">{{ $career->description }}</p>@endif
            <div class="rc-prose ck-content">{!! BaseHelper::clean($career->content) !!}</div>
            @if ($reqs = $career->requirement_list)
                <h2 class="rc-h3">{{ __('What you need') }}</h2>
                <ul class="rc-ticks">@foreach ($reqs as $r)<li>{{ $r }}</li>@endforeach</ul>
            @endif
        </article>
        <aside class="rc-jobpage__apply">
            @if ($open)
                <h2 class="rc-h3">{{ __('Apply for this job') }}</h2>
                <p>{{ __('Send your CV and a short note about yourself. We reply to every applicant.') }}</p>
                @if ($email)
                    <a class="rc-btn rc-btn--primary rc-btn--block" href="mailto:{{ $email }}?subject={{ rawurlencode($subject) }}">{{ __('Apply by email') }}</a>
                @endif
                @if ($wa)
                    <a class="rc-btn rc-btn--ghost rc-btn--block" href="{{ $wa }}" target="_blank" rel="noopener">{!! Theme::partial('icon', ['name' => 'chat', 'size' => 18]) !!} {{ __('Apply on WhatsApp') }}</a>
                @endif
                @if (! $email && ! $wa)
                    <a class="rc-btn rc-btn--primary rc-btn--block" href="{{ route('public.rushcare.contact') }}">{{ __('Contact us to apply') }}</a>
                @endif
            @else
                <h2 class="rc-h3">{{ __('This job is closed') }}</h2>
                <a class="rc-btn rc-btn--ghost rc-btn--block" href="{{ route('public.careers') }}">{{ __('See open jobs') }}</a>
            @endif
        </aside>
    </div>
</section>
