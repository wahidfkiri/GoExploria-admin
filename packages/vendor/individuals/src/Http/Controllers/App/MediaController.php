<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\MediaCollection;
use Vendor\Individuals\Support\MediaStorage;

/** Photos et albums. */
class MediaController extends AppController
{
    public function index(Request $request)
    {
        $uid = $request->user()->id;
        $collections = MediaCollection::ownedBy($uid)->withCount('media')->orderBy('name')->get();
        $current = $request->integer('collection') ?: null;

        $media = IndividualMedia::ownedBy($uid)->images()
            ->when($current, fn ($q) => $q->where('collection_id', $current))
            ->when($request->query('collection') === 'none', fn ($q) => $q->whereNull('collection_id'))
            ->latest()
            ->paginate(24)
            ->withQueryString();

        return $this->view($request, 'individuals::app.media', [
            'media' => $media,
            'collections' => $collections,
            'current' => $current,
        ]);
    }

    public function store(Request $request)
    {
        $uid = $request->user()->id;
        $max = config('individuals.limits.images_per_upload', 20);

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:' . $max],
            'files.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:' . config('individuals.limits.image_kb'), 'dimensions:max_width=12000,max_height=12000'],
            'collection_id' => ['nullable', 'integer', Rule::exists('cms.cms_media_collections', 'id')->where('user_id', $uid)],
            'is_public' => ['nullable', 'boolean'],
        ], [
            'files.required' => 'Choisissez au moins une image.',
            'files.max' => 'Au plus :max images à la fois.',
            'files.*.image' => 'Seules les images sont acceptées.',
            'files.*.max' => 'Chaque image doit faire moins de ' . round(config('individuals.limits.image_kb') / 1024) . ' Mo.',
        ]);

        $count = 0;
        foreach ($request->file('files') as $file) {
            $stored = MediaStorage::storeImage($file, $uid, 'photos');
            $nom = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 100, '');

            $media = new IndividualMedia();
            $media->forceFill([
                'etablissement_id' => null,
                'user_id' => $uid,
                'name' => $nom ?: 'photo',
                'original_name' => Str::limit($file->getClientOriginalName(), 180, ''),
                'filename' => basename($stored['path']),
                'path' => $stored['path'],
                'size' => $stored['size'],
                'mime_type' => $stored['mime'],
                'extension' => $stored['ext'],
                'type' => 'image',
                'title' => $nom ?: null,
                'alt' => $nom ?: null,
                'width' => $stored['width'],
                'height' => $stored['height'],
                'folder' => '/individuals',
                'is_public' => $request->boolean('is_public', true),
                'status' => 'published',
                'collection_id' => $request->input('collection_id') ?: null,
            ])->save();
            $count++;
        }

        return back()->with('status', $count . ' photo(s) ajoutée(s).');
    }

    public function update(Request $request, int $media)
    {
        $item = IndividualMedia::ownedBy($request->user()->id)->findOrFail($media);
        $this->authorize('update', $item);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'alt' => ['nullable', 'string', 'max:160'],
            'is_public' => ['required', 'boolean'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'collection_id' => ['nullable', 'integer', Rule::exists('cms.cms_media_collections', 'id')->where('user_id', $request->user()->id)],
        ]);

        $item->fill($data);
        $item->collection_id = $data['collection_id'] ?? null;
        $item->save();

        return back()->with('status', 'Média mis à jour.');
    }

    public function destroy(Request $request, int $media)
    {
        $item = IndividualMedia::ownedBy($request->user()->id)->findOrFail($media);
        $this->authorize('delete', $item);
        MediaStorage::delete($item->path);
        MediaStorage::delete($item->metadata['thumbnail'] ?? null);
        $item->forceDelete();

        return back()->with('status', 'Média supprimé.');
    }
}
