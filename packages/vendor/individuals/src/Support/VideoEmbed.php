<?php

namespace Vendor\Individuals\Support;

/**
 * Liens YouTube / Vimeo → identifiant, URL d'intégration et vignette.
 * Seuls ces deux fournisseurs sont acceptés : l'iframe affichée sur le profil
 * public pointe donc toujours vers un domaine connu.
 */
class VideoEmbed
{
    public static function parse(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '' || ! preg_match('#^https?://#i', $url)) {
            return null;
        }

        if (preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#i', $url, $m)) {
            return ['provider' => 'youtube', 'id' => $m[1]];
        }

        if (preg_match('#vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d{6,12})#i', $url, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1]];
        }

        return null;
    }

    public static function embedUrl(?string $url): ?string
    {
        $v = self::parse($url);
        if (! $v) {
            return null;
        }

        return $v['provider'] === 'youtube'
            ? 'https://www.youtube-nocookie.com/embed/' . $v['id'] . '?rel=0'
            : 'https://player.vimeo.com/video/' . $v['id'] . '?dnt=1';
    }

    public static function thumbnail(?string $url): ?string
    {
        $v = self::parse($url);

        // Vimeo n'offre pas de vignette sans appel d'API : l'interface affiche un visuel par défaut.
        return $v && $v['provider'] === 'youtube' ? 'https://i.ytimg.com/vi/' . $v['id'] . '/hqdefault.jpg' : null;
    }
}
