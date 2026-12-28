@foreach($lignes as $ligne)
<a class="gx-etl-carte" href="{{ $ligne['lien'] }}">
    <span class="gx-etl-photo">
        @if($ligne['image'])<img src="{{ $ligne['image'] }}" alt="" loading="lazy" onerror="this.remove()">@endif
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 21V9l8-5 8 5v12h-6v-6h-4v6z"/></svg>
    </span>
    <span class="gx-etl-corps">
        @if($ligne['categories'])<span class="gx-etl-categorie">{{ $ligne['categories'][0]['nom'] }}</span>@endif
        <strong>{{ $ligne['etablissement']->name }}</strong>
        @if($ligne['ville'] !== '')<span class="gx-etl-ville">{{ $ligne['ville'] }}</span>@endif
        <span class="gx-etl-lien">Voir le site <span aria-hidden="true">→</span></span>
    </span>
</a>
@endforeach
