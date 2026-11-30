<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\MediaCollection;

/** Albums : regroupent photos et vidéos ; un album privé masque son contenu au public. */
class CollectionController extends AppController
{
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'visibility' => ['required', Rule::in(['public', 'private'])],
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $collection = new MediaCollection($data);
        $collection->user_id = $request->user()->id;
        $collection->slug = MediaCollection::uniqueSlugFor($collection->user_id, $data['name']);
        $collection->save();

        return redirect()->route('app.media.index', ['collection' => $collection->id])->with('status', 'Album créé.');
    }

    public function update(Request $request, int $collection)
    {
        $item = MediaCollection::ownedBy($request->user()->id)->findOrFail($collection);
        $this->authorize('update', $item);
        $data = $request->validate($this->rules());
        $item->fill($data);
        $item->slug = MediaCollection::uniqueSlugFor($item->user_id, $data['name'], $item->id);
        $item->save();

        return back()->with('status', 'Album mis à jour.');
    }

    public function destroy(Request $request, int $collection)
    {
        $item = MediaCollection::ownedBy($request->user()->id)->findOrFail($collection);
        $this->authorize('delete', $item);
        // Les médias sont conservés, simplement sortis de l'album.
        IndividualMedia::ownedBy($request->user()->id)->where('collection_id', $item->id)->update(['collection_id' => null]);
        $item->delete();

        return redirect()->route('app.media.index')->with('status', 'Album supprimé (les médias sont conservés).');
    }
}
