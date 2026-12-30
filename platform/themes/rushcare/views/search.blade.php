@include(Theme::getThemeNamespace('views.blog'), ['posts' => $posts, 'title' => __('Search: :q', ['q' => BaseHelper::stringify(request()->input('q'))]), 'lede' => null])
