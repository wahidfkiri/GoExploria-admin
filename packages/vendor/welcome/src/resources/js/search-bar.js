/**
 * Search Bar V2
 * - Source: API destinations
 * - Rules:
 *   1) keep only active destinations
 *   2) show image only for continent/country
 */
(function () {
    window.__GOEXPLORIA_USE_NEW_SEARCH_BAR = true;
})();

class SearchBarV2 {
    constructor() {
        this.searchInput = document.getElementById('searchBarInput');
        this.searchBarResults = document.getElementById('searchBarResults');
        this.searchBarResultsList = document.getElementById('searchBarResultsList');
        this.clearBtn = document.getElementById('searchBarClearBtn');

        this.currentIndex = -1;
        this.searchTimeout = null;
        this.minQueryLength = 2;
        this.endpoint = '/api/v1/destinations/search';
        /* Les videos ont leur propre service : celui de « Go Exploria My
           Tube ». On ne les requete pas a part des destinations, on
           interroge la chaine, qui est la seule a savoir construire un
           lien vers la page d'une video. */
        this.videosEndpoint = '/go-my-tube/search';
        this.videosMax = 6;

        /* Les pages du site en tete : qui cherche « my tube » ou
           « panier » veut la page, pas son contenu. */
        this.typeOrder = ['page', 'continent', 'country', 'province', 'region', 'ville', 'arrondissement', 'quartier', 'etablissement', 'secteur', 'activity', 'category', 'video'];
        this.typeLabel = {
            continent: 'Continent',
            country: 'Pays',
            province: 'Province',
            region: 'Région',
            ville: 'Ville',
            etablissement: 'Établissement',
            secteur: 'Secteur',
            arrondissement: 'Arrondissement',
            quartier: 'Quartier',
            activity: 'Activité',
            category: 'Catégorie',
            video: 'Vidéo',
            page: 'Page'
        };

        this.init();
    }

    init() {
        if (!this.searchInput || !this.searchBarResults || !this.searchBarResultsList) return;

        this.searchInput.addEventListener('input', (e) => this.handleSearch(e.target.value));
        this.searchInput.addEventListener('focus', () => {
            if (this.searchInput.value.trim().length >= this.minQueryLength) this.showResults();
        });

        if (this.clearBtn) {
            this.clearBtn.addEventListener('click', () => this.clearSearch());
        }

        this.searchInput.addEventListener('keydown', (e) => this.handleKeyboard(e));

        document.addEventListener('click', (e) => {
            var searchBar = document.querySelector('.search-bar-v2-search');
            if (searchBar && !searchBar.contains(e.target)) this.hideResults();
        });
    }

    handleSearch(query) {
        var trimmed = (query || '').trim();

        if (this.clearBtn) {
            this.clearBtn.classList.toggle('visible', !!trimmed);
        }

        clearTimeout(this.searchTimeout);

        if (trimmed.length < this.minQueryLength) {
            this.hideResults();
            this.searchBarResultsList.innerHTML = '';
            return;
        }

        this.searchTimeout = setTimeout(() => this.performSearch(trimmed), 300);
    }

    async performSearch(query) {
        /* Les deux services sont interroges en parallele. La chaine video
           est le service secondaire : s'il echoue, les destinations
           s'affichent quand meme — d'ou le .catch() qui rend une liste
           vide plutot que de faire tomber la recherche entiere. */
        var attentes = [
            fetch(this.endpoint + '?query=' + encodeURIComponent(query), { headers: { Accept: 'application/json' } })
                .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); }),
            fetch(this.videosEndpoint + '?q=' + encodeURIComponent(query) + '&limit=' + this.videosMax, { headers: { Accept: 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .catch(function () { return null; })
        ];

        try {
            var reponses = await Promise.all(attentes);
            /* Une reponse lente ne doit pas recouvrir une saisie plus recente. */
            if (this.searchInput.value.trim() !== query) return;
            var payload = reponses[0];
            /* Ecritures a surligner, choisies par le serveur : « resto »
               ramene « Restaurant ». */
            this.mots = (payload && Array.isArray(payload.mots)) ? payload.mots : [];
            this.correction = (payload && payload.correction) || '';
            var resultats = this.flattenApiResults(payload && payload.data ? payload.data : {});
            this.displayResults(resultats.concat(this.videosEnResultats(reponses[1])), query);
        } catch (error) {
            if (this.searchInput.value.trim() !== query) return;
            this.showNoResults(query);
            this.showResults();
        }
    }

    /**
     * Une video de la chaine devient une ligne de resultat.
     *
     * L'adresse vient de l'identifiant que la chaine a attribue, jamais
     * d'un calcul local : cet identifiant est positionnel pour les
     * sources qui n'en portent pas, et le recalculer ici donnerait des
     * liens vers la mauvaise video.
     */
    videosEnResultats(payload) {
        var videos = (payload && Array.isArray(payload.videos)) ? payload.videos : [];

        return videos.slice(0, this.videosMax).map(function (video) {
            var identifiant = video.slug || video.id || video.display_id || '';
            /* Le propietaire de la video sert de sous-titre : la
               destination pour une video de destination, le nom de la
               chaine sinon. */
            var proprietaire = (video.owner_kind === 'destination')
                ? [video.destination_level_label, video.destination_name].filter(Boolean).join(' · ')
                : (video.establishment_name || video.channel || '');

            return {
                id: identifiant,
                type: 'video',
                name: video.title || 'Video',
                siteName: '',
                slug: '',
                path: '',
                url: identifiant ? ('/go-my-tube/' + encodeURIComponent(identifiant)) : '',
                description: proprietaire,
                showImage: !!video.thumbnail,
                image: video.thumbnail || null,
                pertinence: video.pertinence || 0
            };
        }, this);
    }

    flattenApiResults(data) {
        var mapping = {
            continents: 'continent',
            countries: 'country',
            provinces: 'province',
            regions: 'region',
            villes: 'ville',
            etablissements: 'etablissement',
            secteurs: 'secteur',
            activities: 'activity',
            categories: 'category',
            arrondissements: 'arrondissement',
            quartiers: 'quartier',
            /* Les pages du site, servies par le meme appel. */
            pages: 'page'
        };

        var results = [];

        Object.keys(mapping).forEach((groupKey) => {
            var type = mapping[groupKey];
            var items = Array.isArray(data[groupKey]) ? data[groupKey] : [];

            items.forEach((item) => {
                // Explicit safety: only active destinations
                if (item.is_active !== true) return;

                var normalizedImage = this.normalizeImageUrl(
                    item.logo_url || item.image || item.image_url || item.thumbnail || item.thumbnail_url || null
                );
                var showImage = !!normalizedImage;
                var computedName = item.name || '';
                var computedSiteName = item.site_name || '';
                if (type === 'etablissement' && item.lname) {
                    computedName = (computedName + ' ' + item.lname).trim();
                }

                var computedDescription = item.description || '';
                if (type === 'etablissement') {
                    computedDescription = item.ville || item.adresse || '';
                }

                results.push({
                    id: item.id,
                    type: type,
                    name: computedName,
                    siteName: computedSiteName,
                    slug: item.slug || '',
                    path: item.path || '',
                    url: item.url || '',
                    description: computedDescription,
                    showImage: showImage,
                    image: normalizedImage,
                    pertinence: Number(item.pertinence) || 0
                });
            });
        });

        return results;
    }

    normalizeImageUrl(raw) {
        if (!raw) return null;
        var value = String(raw).trim();
        if (!value) return null;
        if (/^https?:\/\//i.test(value)) {
            try {
                var url = new URL(value);
                if (url.hostname === 'localhost' || url.hostname === '127.0.0.1') {
                    return url.pathname + url.search;
                }
            } catch (e) {
                return value;
            }

            return value;
        }
        if (/^\/\//i.test(value)) return value;
        if (value.startsWith('/')) return value;
        return '/' + value.replace(/^\/+/, '');
    }

    displayResults(results, query) {
        this.searchBarResultsList.innerHTML = '';
        var ancienne = this.searchBarResultsList.parentNode.querySelector('.search-bar-v2-correction');
        if (ancienne) ancienne.remove();

        if (!results.length) {
            this.showNoResults(query);
            this.showResults();
            return;
        }

        var maxResults = 21;
        var displayed = this.repartirParType(results, maxResults);

        /* « restorant » : on dit ce qui a ete cherche a la place. */
        if (this.correction) {
            var note = document.createElement('p');
            note.className = 'search-bar-v2-correction';
            note.style.cssText = 'margin:0;padding:12px 28px 0;font-size:14px;color:#5b6472';
            note.innerHTML = 'Résultats pour « <strong>' + this.escapeHtml(this.correction) + '</strong> »';
            /* Avant la liste : dans sa grille, la ligne prendrait la hauteur d'une carte. */
            this.searchBarResultsList.before(note);
        }

        displayed.forEach((dest, index) => {
            var li = document.createElement('li');
            li.className = 'search-bar-v2-result-item';
            li.dataset.index = String(index);

            var mediaHtml = '';
            if (dest.showImage && dest.image) {
                mediaHtml = '<div class="search-bar-v2-result-image"><img src="' + this.escapeHtml(dest.image) + '" alt="' + this.escapeHtml(dest.name) + '"></div>';
            } else {
                mediaHtml = '<div class="search-bar-v2-result-image search-bar-v2-result-image--icon"><i class="' + this.getIconClass(dest.type) + '"></i></div>';
            }

            /* Le type n'apparait qu'une fois, dans la pastille placee sur la
               ligne du nom. Il etait auparavant repete juste en dessous, en
               dore : la meme information deux fois, et une ligne de hauteur
               perdue sur chaque carte. */
            var libelleType = this.typeLabel[dest.type] || dest.type;

            li.innerHTML =
                mediaHtml +
                '<div class="search-bar-v2-result-content">' +
                    '<div class="search-bar-v2-result-head">' +
                        '<h5 class="search-bar-v2-result-name">' + this.highlightMatch(dest.name, query) + '</h5>' +
                        '<span class="search-bar-v2-result-badge">' + this.escapeHtml(libelleType) + '</span>' +
                    '</div>' +
                    ((dest.type === 'etablissement' && dest.siteName)
                        ? ('<div class="search-bar-v2-result-site">' + this.highlightMatch(dest.siteName, query) + '</div>')
                        : '') +
                    (dest.description
                        ? ('<div class="search-bar-v2-result-description">' + this.escapeHtml(dest.description) + '</div>')
                        : '') +
                '</div>';

            li.addEventListener('click', () => this.selectDestination(dest));
            li.addEventListener('mouseenter', () => this.highlightItem(index));
            this.searchBarResultsList.appendChild(li);
        });

        this.currentIndex = -1;
        this.showResults();
    }

    /**
     * Les resultats arrivent groupes par type, dans l'ordre de `typeOrder` :
     * sans garde-fou, une requete large (beaucoup de villes) remplirait les
     * 21 places avant d'atteindre les derniers groupes — les activites et les
     * categories ne s'afficheraient jamais. Chaque type presente garde donc
     * une part minimale, et les places restantes sont redistribuees a ceux qui
     * ont encore des resultats.
     *
     * Le groupe qui contient la meilleure reponse passe devant : « panier »
     * montre la page Panier, « montreal » la ville. `typeOrder` departage.
     */
    repartirParType(results, max) {
        var parType = {};
        results.forEach(function (item) {
            (parType[item.type] = parType[item.type] || []).push(item);
        });

        var ordre = this.typeOrder.filter(function (type) {
            return parType[type] && parType[type].length;
        });
        if (ordre.length <= 1) return results.slice(0, max);

        var rang = this.typeOrder;
        var note = function (type) {
            return Math.max.apply(null, parType[type].map(function (item) { return item.pertinence || 0; }));
        };
        ordre.sort(function (a, b) { return note(b) - note(a) || rang.indexOf(a) - rang.indexOf(b); });

        var part = {};
        var restant = max;
        var quota = Math.max(1, Math.floor(max / ordre.length));

        ordre.forEach(function (type) {
            part[type] = Math.min(quota, parType[type].length);
            restant -= part[type];
        });

        var distribue = true;
        while (restant > 0 && distribue) {
            distribue = false;
            for (var i = 0; i < ordre.length && restant > 0; i++) {
                var type = ordre[i];
                if (part[type] < parType[type].length) {
                    part[type]++;
                    restant--;
                    distribue = true;
                }
            }
        }

        var sortie = [];
        ordre.forEach(function (type) {
            sortie = sortie.concat(parType[type].slice(0, part[type]));
        });

        return sortie;
    }

    showNoResults(query) {
        this.searchBarResultsList.innerHTML =
            '<div class="search-bar-v2-no-results">' +
                '<svg class="search-bar-v2-no-results-icon" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
                    '<circle cx="11" cy="11" r="8"></circle>' +
                    '<path d="m21 21-4.35-4.35"></path>' +
                '</svg>' +
                '<p class="search-bar-v2-no-results-text">Aucun résultat pour "' + this.escapeHtml(query) + '"</p>' +
                '<p class="search-bar-v2-no-results-suggestion">Essayez avec d\'autres mots-clés</p>' +
            '</div>';
    }

    getIconClass(type) {
        switch (type) {
            case 'continent': return 'fas fa-earth-americas';
            case 'country': return 'fas fa-flag';
            case 'province': return 'fas fa-map';
            case 'region': return 'fas fa-mountain';
            case 'ville': return 'fas fa-city';
            case 'etablissement': return 'fas fa-store';
            case 'secteur': return 'fas fa-location-dot';
            case 'activity': return 'fas fa-running';
            case 'category': return 'fas fa-tags';
            case 'video': return 'fas fa-circle-play';
            case 'page': return 'fas fa-file-lines';
            default: return 'fas fa-location-dot';
        }
    }

    getDestinationUrl(dest) {
        /* Une video porte deja son adresse, calculee par la chaine.
           Rien a deduire ici. */
        if (dest.type === 'video' || dest.type === 'page') return dest.url || '#';

        var slug = dest.slug || this.slugify(dest.name || '');
        // Pages de destination : /travel-destination/{type}/{id}/{slug}
        // (l'ancien format sans identifiant est redirigé en 301 par le site).
        var destination = function (type) {
            var lisible = this.slugify(dest.slug || dest.name || '') || 'destination';
            return dest.id
                ? '/travel-destination/' + type + '/' + encodeURIComponent(dest.id) + '/' + lisible
                : '/travel-destination/' + type + '/' + slug;
        }.bind(this);
        switch (dest.type) {
            case 'continent': return destination('continent');
            case 'country': return destination('country');
            case 'province': return destination('province');
            case 'region': return destination('region');
            case 'ville': return destination('city');
            case 'etablissement': return '/company/' + dest.id + '/' + (slug || ('etablissement-' + dest.id));
            case 'secteur': return destination('secteur');
            case 'arrondissement': return destination('arrondissement');
            case 'quartier': return destination('quartier');
            case 'activity': return '/activity/' + slug;
            // Page d'une categorie (route `category.show`).
            case 'category': return '/categories/' + slug;
            default: return '#';
        }
    }

    slugify(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }

    selectDestination(dest) {
        this.searchInput.value = dest.name || '';
        this.hideResults();

        var url = this.getDestinationUrl(dest);
        if (url && url !== '#') window.location.href = url;
    }

    /**
     * Met en gras les mots trouves, sans tenir compte des accents ni des
     * tirets. Rend du HTML deja echappe.
     */
    highlightMatch(text, query) {
        var source = Array.from(String(text || ''));
        /* Une lettre donne une lettre : les positions restent alignees. */
        var plat = source.map(function (c) {
            var simple = c.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            return /^[a-z0-9]$/.test(simple) ? simple : ' ';
        }).join('');
        var mots = (this.mots && this.mots.length) ? this.mots : [this.slugify(query).replace(/-/g, ' ')];
        var saisie = this.slugify(this.correction || query).replace(/-/g, ' ');
        var gras = new Array(source.length).fill(false);

        mots.forEach(function (mot) {
            if (!mot) return;
            for (var i = plat.indexOf(mot); i !== -1; i = plat.indexOf(mot, i + 1)) {
                /* Au milieu d'un mot, seulement ce qui a ete tape : le
                   synonyme « lodge » n'a rien a faire dans « Travelodge ». */
                if (i > 0 && plat[i - 1] !== ' ' && (mot.length < 4 || !saisie.includes(mot))) continue;
                gras.fill(true, i, i + mot.length);
            }
        });

        var html = '';
        for (var i = 0; i < source.length; i++) {
            if (gras[i] && !gras[i - 1]) html += '<strong>';
            html += this.escapeHtml(source[i]);
            if (gras[i] && !gras[i + 1]) html += '</strong>';
        }
        return html;
    }

    escapeRegExp(value) {
        return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    escapeHtml(text) {
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    showResults() {
        this.searchBarResults.classList.add('visible');
    }

    hideResults() {
        this.searchBarResults.classList.remove('visible');
        this.currentIndex = -1;
    }

    clearSearch() {
        this.searchInput.value = '';
        if (this.clearBtn) this.clearBtn.classList.remove('visible');
        this.hideResults();
        this.searchInput.focus();
    }

    handleKeyboard(e) {
        var items = this.searchBarResultsList.querySelectorAll('.search-bar-v2-result-item');
        if (!items.length) return;

        switch (e.key) {
            case 'ArrowDown':
                e.preventDefault();
                this.currentIndex = Math.min(this.currentIndex + 1, items.length - 1);
                this.highlightItem(this.currentIndex);
                this.scrollToItem(this.currentIndex);
                break;
            case 'ArrowUp':
                e.preventDefault();
                this.currentIndex = Math.max(this.currentIndex - 1, 0);
                this.highlightItem(this.currentIndex);
                this.scrollToItem(this.currentIndex);
                break;
            case 'Enter':
                e.preventDefault();
                if (this.currentIndex >= 0 && items[this.currentIndex]) items[this.currentIndex].click();
                break;
            case 'Escape':
                this.hideResults();
                break;
        }
    }

    highlightItem(index) {
        var items = this.searchBarResultsList.querySelectorAll('.search-bar-v2-result-item');
        items.forEach((item, i) => {
            item.classList.toggle('highlighted', i === index);
        });
        this.currentIndex = index;
    }

    scrollToItem(index) {
        var items = this.searchBarResultsList.querySelectorAll('.search-bar-v2-result-item');
        if (items[index]) items[index].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

document.addEventListener('DOMContentLoaded', function () {
    new SearchBarV2();
});

