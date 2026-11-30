<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\MediaCollection;
use Vendor\Individuals\Support\MediaStorage;
use Vendor\Individuals\Support\VideoEmbed;

/** Vidéos : fichier envoyé (mp4/webm/mov) ou lien YouTube/Vimeo. */
class VideoController extends AppController
{
    public function index(Request $request)
    {
        $videos = IndividualMedia::ownedBy($request->user()->id)->videos()
            ->latest()->paginate(config('individuals.per_page.dashboard'));

        return $this->view($request, 'individuals::app.videos.index', ['videos' => $videos]);
    }

    public function create(Request $request)
    {
        return $this->view($request, 'individuals::app.videos.form', [
            'video' => new IndividualMedia(['status' => 'published', 'is_public' => true]),
            'collections' => MediaCollection::ownedBy($request->user()->id)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $uid = $request->user()->id;
        $data = $request->validate($this->rules($request, true), $this->messages());

        $video = new IndividualMedia();
        $video->forceFill([
            'etablissement_id' => null,
            'user_id' => $uid,
            'type' => 'video',
            'folder' => '/individuals',
            'size' => 0,
            'metadata' => [],
        ]);

        $this->applySource($video, $request, $uid);
        $this->applyFields($video, $data, $request, $uid);
        $video->save();

        return redirect()->route('app.videos.index')->with('status', 'Vidéo enregistrée.');
    }

    public function edit(Request $request, int $video)
    {
        $item = IndividualMedia::ownedBy($request->user()->id)->videos()->findOrFail($video);
        $this->authorize('update', $item);

        return $this->view($request, 'individuals::app.videos.form', [
            'video' => $item,
            'collections' => MediaCollection::ownedBy($request->user()->id)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, int $video)
    {
        $uid = $request->user()->id;
        $item = IndividualMedia::ownedBy($uid)->videos()->findOrFail($video);
        $this->authorize('update', $item);
        $data = $request->validate($this->rules($request, false), $this->messages());

        if ($request->hasFile('video_file') || ($request->input('source') === 'link' && $request->input('video_url') !== $item->video_url)) {
            MediaStorage::delete($item->path);
            $this->applySource($item, $request, $uid);
        }
        $this->applyFields($item, $data, $request, $uid);
        $item->save();

        return back()->with('status', 'Vidéo mise à jour.');
    }

    public function destroy(Request $request, int $video)
    {
        $item = IndividualMedia::ownedBy($request->user()->id)->videos()->findOrFail($video);
        $this->authorize('delete', $item);
        MediaStorage::delete($item->path);
        MediaStorage::delete($item->metadata['thumbnail'] ?? null);
        $item->forceDelete();

        return redirect()->route('app.videos.index')->with('status', 'Vidéo supprimée.');
    }

    /* ------------------------------------------------------------------ */

    private function rules(Request $request, bool $creating): array
    {
        $uid = $request->user()->id;

        return [
            'source' => ['required', Rule::in(['link', 'file'])],
            'video_url' => ['required_if:source,link', 'nullable', 'url:https', 'max:500', function ($attr, $value, $fail) use ($request) {
                if ($request->input('source') === 'link' && $value && ! VideoEmbed::parse($value)) {
                    $fail('Seuls les liens YouTube et Vimeo sont acceptés.');
                }
            }],
            'video_file' => [$creating ? 'required_if:source,file' : 'nullable', 'nullable', 'file',
                'mimetypes:video/mp4,video/webm,video/quicktime', 'max:' . config('individuals.limits.video_kb')],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . config('individuals.limits.image_kb')],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'is_public' => ['required', 'boolean'],
            'collection_id' => ['nullable', 'integer', Rule::exists('cms.cms_media_collections', 'id')->where('user_id', $uid)],
        ];
    }

    private function messages(): array
    {
        return [
            'video_url.required_if' => 'Collez le lien YouTube ou Vimeo.',
            'video_file.required_if' => 'Choisissez un fichier vidéo.',
            'video_file.mimetypes' => 'Formats acceptés : MP4, WebM, MOV.',
            'video_file.max' => 'La vidéo doit faire moins de ' . round(config('individuals.limits.video_kb') / 1024) . ' Mo.',
        ];
    }

    private function applySource(IndividualMedia $video, Request $request, int $uid): void
    {
        $meta = $video->metadata ?? [];

        if ($request->input('source') === 'file' && $request->hasFile('video_file')) {
            $file = $request->file('video_file');
            $stored = MediaStorage::storeVideo($file, $uid);
            $video->forceFill([
                'path' => $stored['path'],
                'filename' => basename($stored['path']),
                'original_name' => Str::limit($file->getClientOriginalName(), 180, ''),
                'name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 100, '') ?: 'video',
                'size' => $stored['size'],
                'mime_type' => $stored['mime'],
                'extension' => $stored['ext'],
                'video_url' => null,
            ]);
            unset($meta['provider'], $meta['provider_id']);
        } elseif ($request->input('source') === 'link') {
            $parsed = VideoEmbed::parse($request->input('video_url'));
            $video->forceFill([
                'path' => '',
                'filename' => '',
                'original_name' => $parsed['provider'] . ':' . $parsed['id'],
                'name' => $parsed['provider'] . '-' . $parsed['id'],
                'size' => 0,
                'mime_type' => 'video/external',
                'extension' => 'url',
                'video_url' => $request->input('video_url'),
            ]);
            $meta['provider'] = $parsed['provider'];
            $meta['provider_id'] = $parsed['id'];
        }

        $video->metadata = $meta;
    }

    private function applyFields(IndividualMedia $video, array $data, Request $request, int $uid): void
    {
        $video->title = $data['title'];
        $video->description = $data['description'] ?? null;
        $video->status = $data['status'];
        $video->is_public = (bool) $data['is_public'];
        $video->collection_id = $data['collection_id'] ?? null;

        if ($request->hasFile('thumbnail')) {
            $meta = $video->metadata ?? [];
            MediaStorage::delete($meta['thumbnail'] ?? null);
            $meta['thumbnail'] = MediaStorage::storeImage($request->file('thumbnail'), $uid, 'thumbnails', 1280)['path'];
            $video->metadata = $meta;
        }
    }
}
