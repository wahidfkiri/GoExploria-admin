<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_active',
        'categorie_type_id',
    ];

    public function websites()
    {
        return $this->hasMany(Website::class, 'categorie_id');
    }

    public function templates()
    {
        return $this->hasMany(Template::class, 'categorie_id');
    }

     
    /**
     * Les activités de la catégorie — principale OU secondaire.
     *
     * ⚠ UNE ACTIVITÉ PEUT APPARTENIR À PLUSIEURS CATÉGORIES. La colonne
     * `activities.categorie_id` porte la PRINCIPALE (celle qui décide du
     * type et s'affiche en premier) ; la table `activity_category` porte la
     * liste entière, principale comprise. Cette relation passe donc par la
     * table, pour que « les activités de cette catégorie » n'en oublie
     * aucune — menus, compteurs et pages de catégorie compris.
     *
     * ⚠ REPLI SUR LA COLONNE tant que la table n'existe pas : le temps d'un
     * déploiement, la migration peut ne pas être passée, et une relation vers
     * une table absente ferait tomber l'accueil. La forme de la relation
     * change, pas son nom : tout ce qui l'utilise continue de fonctionner.
     */
    public function activities()
    {
        return Activity::liaisonDisponible()
            ? $this->belongsToMany(Activity::class, 'activity_category', 'category_id', 'activity_id')->withTimestamps()
            : $this->hasMany(Activity::class, 'categorie_id');
    }

    /**
     * Get the type that owns the category.
     */
    public function type()
    {
        return $this->belongsTo(CategorieType::class, 'categorie_type_id');
    }
}
