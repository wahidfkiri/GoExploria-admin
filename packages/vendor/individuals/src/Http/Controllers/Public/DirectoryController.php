<?php

namespace Vendor\Individuals\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Models\IndividualProfile;

/**
 * Annuaire des membres, découverte des contenus et plan du site.
 * Seuls les profils « découvrables » et les contenus publiés apparaissent ;
 * aucun e-mail n'est jamais exposé.
 */
class DirectoryController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $country = trim((string) $request->query('country'));
        $city = trim((string) $request->query('city'));
        $category = $request->query('category');
        $categories = config('individuals.categories');

        $query = IndividualProfile::discoverable()->with('user:id,avatar');

        if ($q !== '') {
            // Chaque mot doit apparaître quelque part (« marie dupont » trouve prénom + nom).
            foreach (array_slice(preg_split('/\s+/', $q), 0, 5) as $mot) {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $mot) . '%';
                $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhere('headline', 'like', $like)->orWhere('bio', 'like', $like)->orWhere('username', 'like', $like)
                    ->orWhere('city', 'like', $like));
            }
        }
        if ($country !== '') {
            $query->where('country_name', $country);
        }
        if ($city !== '') {
            $query->where('city', 'like', $city . '%');
        }
        if ($category && isset($categories[$category])) {
            $auteurs = IndividualPost::published()->where('category', $category)->distinct()->pluck('user_id');
            $query->whereIn('user_id', $auteurs);
        }

        $profiles = $query->orderByDesc('profile_views')->orderByDesc('id')
            ->paginate(config('individuals.per_page.directory'))->withQueryString();

        $postCounts = IndividualPost::published()->whereIn('user_id', $profiles->pluck('user_id'))
            ->selectRaw('user_id, COUNT(*) as total')->groupBy('user_id')->pluck('total', 'user_id');

        return view('individuals::public.directory', [
            'profiles' => $profiles,
            'postCounts' => $postCounts,
            'countries' => IndividualProfile::discoverable()->whereNotNull('country_name')->distinct()->orderBy('country_name')->pluck('country_name'),
            'categories' => $categories,
            'filters' => compact('q', 'country', 'city', 'category'),
        ]);
    }

    /** Découverte : articles, photos ou vidéos des membres visibles. */
    public function discover(Request $request)
    {
        $type = in_array($request->query('type'), ['posts', 'photos', 'videos'], true) ? $request->query('type') : 'posts';
        $q = trim((string) $request->query('q'));
        $category = $request->query('category');
        $tag = trim(mb_strtolower((string) $request->query('tag')));
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';

        // Les contenus sont en base `cms` : on filtre sur la liste des auteurs visibles.
        $authors = IndividualProfile::discoverable()->get(['user_id', 'username', 'first_name', 'last_name', 'avatar_path'])->keyBy('user_id');
        $ids = $authors->keys();

        if ($type === 'posts') {
            $items = IndividualPost::published()->whereIn('user_id', $ids)
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', $like)->orWhere('excerpt', 'like', $like)->orWhere('content', 'like', $like)))
                ->when($category && isset(config('individuals.categories')[$category]), fn ($w) => $w->where('category', $category))
                ->when($tag !== '', fn ($w) => $w->whereJsonContains('tags', $tag))
                ->latest('published_at');
        } else {
            $items = IndividualMedia::visibleToPublic()->whereIn('user_id', $ids)
                ->where('type', $type === 'photos' ? 'image' : 'video')
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', $like)->orWhere('description', 'like', $like)))
                ->latest();
        }

        return view('individuals::public.discover', [
            'type' => $type,
            'items' => $items->paginate($type === 'photos' ? 24 : config('individuals.per_page.directory'))->withQueryString(),
            'authors' => $authors,
            'categories' => config('individuals.categories'),
            'popularTags' => $this->popularTags($ids),
            'filters' => compact('q', 'category', 'tag'),
        ]);
    }

    public function sitemap(): Response
    {
        $profiles = IndividualProfile::discoverable()->get(['user_id', 'username', 'updated_at'])->keyBy('user_id');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $add = function (string $loc, $lastmod) use (&$xml) {
            $xml .= '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc>'
                . ($lastmod ? '<lastmod>' . $lastmod->toAtomString() . '</lastmod>' : '') . "</url>\n";
        };

        $add(route('individuals.index'), null);
        foreach ($profiles as $p) {
            $add(route('individuals.profile', $p->username), $p->updated_at);
        }
        IndividualPost::published()->whereIn('user_id', $profiles->keys())->get(['user_id', 'slug', 'updated_at'])
            ->each(function ($post) use ($profiles, $add) {
                $add(route('individuals.post', [$profiles[$post->user_id]->username, $post->slug]), $post->updated_at);
            });

        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    private function popularTags(Collection $authorIds): array
    {
        $counts = [];
        IndividualPost::published()->whereIn('user_id', $authorIds)->whereNotNull('tags')
            ->latest('published_at')->limit(200)->pluck('tags')
            ->each(function ($tags) use (&$counts) {
                foreach ((array) $tags as $t) {
                    $counts[$t] = ($counts[$t] ?? 0) + 1;
                }
            });
        arsort($counts);

        return array_slice(array_keys($counts), 0, 20);
    }
}
