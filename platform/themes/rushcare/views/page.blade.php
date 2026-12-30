@php
    $isHome = BaseHelper::isHomepage($page->getKey());
@endphp

@if ($isHome)
    @php Theme::layout('homepage'); @endphp
    {!! Theme::partial('home') !!}
@else
    @php Theme::layout('full-width'); @endphp
    {!! Theme::partial('page-hero', [
        'title' => $page->name,
        'lede' => $page->description,
        'crumbs' => [
            ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
            ['label' => $page->name, 'url' => $page->url],
        ],
    ]) !!}
    <section class="rc-section rc-section--tight">
        <div class="container-xl">
            <div class="rc-prose">
                {!! apply_filters(PAGE_FILTER_FRONT_PAGE_CONTENT, Html::tag('div', BaseHelper::clean($page->content), ['class' => 'ck-content'])->toHtml(), $page) !!}
            </div>
        </div>
    </section>
@endif
