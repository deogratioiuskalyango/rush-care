@php Theme::layout('full-width'); @endphp
{{-- Replaces E-commerce's IRON-edited view, which calls iron_company(). --}}
{!! Theme::partial('page-hero', ['title' => __('Choose a new password'), 'lede' => __('Use at least 8 characters. A short phrase is easier to remember than a jumble.')]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl">
        <div class="rc-authbox">{!! $form->renderForm() !!}</div>
    </div>
</section>
