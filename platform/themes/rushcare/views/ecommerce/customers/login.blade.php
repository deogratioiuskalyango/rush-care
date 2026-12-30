@php Theme::layout('full-width'); @endphp
{{-- Replaces E-commerce's IRON-edited login view, which calls iron_company(). --}}
{!! Theme::partial('page-hero', ['title' => __('Sign in'), 'lede' => __('Check out faster, see your orders and track deliveries.')]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl">
        <div class="rc-authbox">{!! $form->renderForm() !!}</div>
    </div>
</section>
