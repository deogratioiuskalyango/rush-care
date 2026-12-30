@php
    $posts = $posts ?? \Botble\Blog\Models\Post::query()->wherePublished()
        ->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->getKey()))
        ->with('slugable')->latest()->paginate(12);
@endphp
@include(Theme::getThemeNamespace('views.blog'), ['posts' => $posts, 'title' => $tag->name, 'lede' => $tag->description])
