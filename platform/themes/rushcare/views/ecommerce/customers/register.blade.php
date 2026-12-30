@php Theme::layout('full-width'); @endphp
{{-- Replaces E-commerce's IRON-edited register view, which calls iron_company(). --}}
{!! Theme::partial('page-hero', ['title' => __('Create your account'), 'lede' => __('Save delivery addresses and follow every order to your door.')]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl">
        <div class="rc-authbox">{!! $form->renderForm() !!}</div>
    </div>
</section>
