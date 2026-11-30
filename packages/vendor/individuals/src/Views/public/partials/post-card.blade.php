{{-- $post (IndividualPost), $author (IndividualProfile) --}}
<a class="gx-post-card" href="{{ route('individuals.post', [$author->username, $post->slug]) }}">
    <div class="img" @if($post->featured_image_url) style="background-image:url('{{ $post->featured_image_url }}')" @endif></div>
    <div class="body">
        @if ($post->category_label)<span class="gx-badge" style="align-self:flex-start">{{ $post->category_label }}</span>@endif
        <h3>{{ $post->title }}</h3>
        <p>{{ $post->summary }}</p>
        <div class="foot">
            <span>{{ $showAuthor ?? false ? $author->full_name : $post->published_at?->translatedFormat('d M Y') }}</span>
            <span><i class="far fa-clock"></i> {{ $post->reading_time }} min</span>
        </div>
    </div>
</a>
