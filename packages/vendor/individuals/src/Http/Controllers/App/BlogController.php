<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Vendor\Individuals\Http\Requests\PostRequest;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Support\HtmlSanitizer;
use Vendor\Individuals\Support\MediaStorage;

class BlogController extends AppController
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $posts = IndividualPost::ownedBy($request->user()->id)
            ->when(in_array($status, ['draft', 'published'], true), fn ($q) => $q->where('status', $status))
            ->when($request->filled('q'), fn ($q) => $q->where('title', 'like', '%' . $request->query('q') . '%'))
            ->latest('updated_at')
            ->paginate(config('individuals.per_page.dashboard'))
            ->withQueryString();

        return $this->view($request, 'individuals::app.blogs.index', ['posts' => $posts, 'status' => $status]);
    }

    public function create(Request $request)
    {
        return $this->view($request, 'individuals::app.blogs.form', [
            'post' => new IndividualPost(['status' => 'draft']),
            'categories' => config('individuals.categories'),
        ]);
    }

    public function store(PostRequest $request)
    {
        $post = new IndividualPost();
        $post->user_id = $request->user()->id;
        $this->fill($post, $request);
        $post->save();

        return redirect()->route('app.blogs.edit', $post->id)
            ->with('status', $post->status === 'published' ? 'Article publié.' : 'Brouillon enregistré.');
    }

    public function edit(Request $request, int $post)
    {
        $item = $this->find($request, $post);
        $this->authorize('update', $item);

        return $this->view($request, 'individuals::app.blogs.form', [
            'post' => $item,
            'categories' => config('individuals.categories'),
        ]);
    }

    public function update(PostRequest $request, int $post)
    {
        $item = $this->find($request, $post);
        $this->authorize('update', $item);
        $this->fill($item, $request);
        $item->save();

        return back()->with('status', 'Article enregistré.');
    }

    public function preview(Request $request, int $post)
    {
        $item = $this->find($request, $post);
        $this->authorize('view', $item);

        return view('individuals::public.post', [
            'profile' => $this->profile($request),
            'post' => $item,
            'related' => collect(),
            'isPreview' => true,
        ]);
    }

    public function destroy(Request $request, int $post)
    {
        $item = $this->find($request, $post);
        $this->authorize('delete', $item);
        MediaStorage::delete($item->featured_image);
        $item->forceDelete();

        return redirect()->route('app.blogs.index')->with('status', 'Article supprimé.');
    }

    /* ------------------------------------------------------------------ */

    private function find(Request $request, int $id): IndividualPost
    {
        // Le filtre par propriétaire rend un 404 sur l'article d'autrui (pas de fuite d'existence).
        return IndividualPost::ownedBy($request->user()->id)->findOrFail($id);
    }

    private function fill(IndividualPost $post, PostRequest $request): void
    {
        $data = $request->validated();

        $post->title = $data['title'];
        $post->excerpt = $data['excerpt'] ?? null;
        $post->content = HtmlSanitizer::clean($data['content']);
        $post->category = $data['category'] ?? null;
        $post->tags = $data['tags'] ?? [];
        $post->seo_title = $data['seo_title'] ?? null;
        $post->seo_description = $data['seo_description'] ?? null;
        $post->status = $data['status'];
        $post->allow_comments = false;

        if ($post->status === 'published') {
            $post->published_at = ! empty($data['published_at'])
                ? Carbon::parse($data['published_at'])
                : ($post->published_at ?? now());
        } else {
            $post->published_at = ! empty($data['published_at']) ? Carbon::parse($data['published_at']) : null;
        }

        if (! $post->exists || $post->isDirty('title') || blank($post->slug)) {
            $post->slug = IndividualPost::uniqueSlugFor($post->user_id, $post->title, $post->id);
        }

        if ($request->boolean('remove_featured_image')) {
            MediaStorage::delete($post->featured_image);
            $post->featured_image = null;
        }
        if ($request->hasFile('featured_image')) {
            MediaStorage::delete($post->featured_image);
            $post->featured_image = MediaStorage::storeImage($request->file('featured_image'), $post->user_id, 'blog')['path'];
        }
        $post->og_image_url = $post->featured_image ? $post->featured_image_url : null;
    }
}
