@php Theme::layout('full-width'); @endphp
{{-- Replaces E-commerce's IRON-edited view, which calls iron_company(). --}}
{!! Theme::partial('page-hero', ['title' => __('Reset your password'), 'lede' => __('Enter the email on your account. We will send you a link to set a new password.')]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl">
        <div class="rc-authbox">{!! $form->renderForm() !!}</div>
    </div>
</section>
