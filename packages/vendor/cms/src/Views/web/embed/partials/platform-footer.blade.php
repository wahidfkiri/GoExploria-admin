{{-- ═══════════════════════════════════════════════════════════════════════
     Footer GoExploria Business — VERSION DÉDIÉE au shell plateforme.
     Point d'intégration stable et isolé (cf. platform-header). Rend le
     composant canonique (Footer home-v2) pour garder le même design et le
     même comportement que `/`.

     ⚠ PAS de `home-v2.components.ButtonTop` ici. Le shell pose déjà son
     bouton « retour en haut » (cms::web.fallback.partials.landing-back-to-top,
     quelques lignes plus haut dans platform-shell). Rendre les deux donnait
     DEUX boutons sur chaque site d'établissement — mesuré en ligne sur
     /company/16533 : l'un centré en bas, l'autre à droite à 110 px du bas.
     Et celui de ButtonTop était le mauvais des deux : son z-index (1 000)
     passe SOUS la barre de raccourcis latérale, qui recouvrait son centre —
     le clic n'atteignait donc pas toujours le bouton. Son icône dépend en
     outre de Font Awesome, absent de plusieurs pages du site.
     ═══════════════════════════════════════════════════════════════════════ --}}
@includeIf('home-v2.components.Footer')
