@php
    $posts = $posts ?? \Botble\Blog\Models\Post::query()->wherePublished()
        ->whereHas('categories', fn ($q) => $q->where('categories.id', $category->getKey()))
        ->with('slugable')->latest()->paginate(12);
@endphp
@include(Theme::getThemeNamespace('views.blog'), ['posts' => $posts, 'title' => $category->name, 'lede' => $category->description])
