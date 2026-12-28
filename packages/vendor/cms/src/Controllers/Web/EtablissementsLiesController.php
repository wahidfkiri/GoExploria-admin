<?php

namespace Vendor\Cms\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Vendor\Cms\Support\EtablissementsLies;

/** Recherche, filtre et suite de la section « Établissements liés ». */
class EtablissementsLiesController extends Controller
{
    public function __invoke(Request $request, string $contexte, int $id): JsonResponse
    {
        $donnees = $request->validate([
            'page' => 'nullable|integer|min:1|max:500',
            'q' => 'nullable|string|max:80',
            'categorie' => 'nullable|integer|min:1',
        ]);

        $lies = EtablissementsLies::pour($contexte, $id);
        abort_if($lies === null, 404);

        $page = $lies->page((int) ($donnees['page'] ?? 1), (string) ($donnees['q'] ?? ''), (int) ($donnees['categorie'] ?? 0));

        return response()->json([
            'html' => view('cms::web.etablissements-lies.cartes', ['lignes' => $page['lignes']])->render(),
            'total' => $page['total'],
            'reste' => $page['reste'],
        ]);
    }
}
