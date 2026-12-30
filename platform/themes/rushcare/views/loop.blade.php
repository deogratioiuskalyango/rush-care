<div class="rc-posts">
    @foreach ($posts as $post)
        {!! Theme::partial('post-card', ['post' => $post]) !!}
    @endforeach
</div>
