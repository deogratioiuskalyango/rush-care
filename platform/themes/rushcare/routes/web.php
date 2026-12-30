<?php

use Botble\Ecommerce\Http\Controllers\Fronts\PublicAjaxController;
use Botble\Theme\Facades\Theme;
use Illuminate\Support\Facades\Route;

Theme::registerRoutes(function (): void {
    Route::get('upload-prescription', fn () => Theme::scope('upload-prescription')->render())
        ->name('public.rushcare.prescription');

    Route::get('delivery', fn () => Theme::scope('delivery')->render())
        ->name('public.rushcare.delivery');

    Route::get('contact', fn () => Theme::scope('contact')->render())
        ->name('public.rushcare.contact');

    // Blog index: the blog plugin only routes single posts, categories and tags.
    Route::get('health-blog', function () {
        abort_unless(is_plugin_active('blog'), 404);

        $posts = \Botble\Blog\Models\Post::query()
            ->wherePublished()
            ->with(['slugable', 'categories.slugable'])
            ->orderByDesc('created_at')
            ->paginate(12);

        Theme::setTitle(__('Health blog'));

        return Theme::scope('blog', compact('posts'))->render();
    })->name('public.rushcare.blog');

    // Live search under the header search box (results view: ecommerce includes.ajax-search-results).
    Route::get('ajax/search-products', [PublicAjaxController::class, 'ajaxSearchProducts'])
        ->middleware('throttle:60,1')
        ->name('public.rushcare.ajax-search');
});

Theme::routes();
