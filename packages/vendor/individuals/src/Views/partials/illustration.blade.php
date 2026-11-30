{{-- Illustration originale légère (SVG) : globe, itinéraire, épingles, appareil photo, articles. --}}
<svg viewBox="0 0 520 380" role="img" aria-labelledby="gx-art-t" xmlns="http://www.w3.org/2000/svg">
    <title id="gx-art-t">Un globe relié par des itinéraires à des photos, des vidéos et des articles partagés</title>
    <defs>
        <radialGradient id="gxGlobe" cx="40%" cy="35%" r="70%">
            <stop offset="0" stop-color="#3d6aa8"/><stop offset=".7" stop-color="#22406b"/><stop offset="1" stop-color="#16294a"/>
        </radialGradient>
        <linearGradient id="gxGold" x1="0" x2="1"><stop offset="0" stop-color="#d4af37"/><stop offset="1" stop-color="#f0c14b"/></linearGradient>
    </defs>

    <!-- orbites -->
    <ellipse cx="250" cy="200" rx="225" ry="78" fill="none" stroke="#d4af37" stroke-opacity=".28" stroke-dasharray="4 7"/>
    <ellipse cx="250" cy="200" rx="190" ry="150" fill="none" stroke="#8fb3e6" stroke-opacity=".18"/>

    <!-- globe -->
    <circle cx="250" cy="200" r="118" fill="url(#gxGlobe)"/>
    <g fill="none" stroke="#8fb3e6" stroke-opacity=".35" stroke-width="1.2">
        <ellipse cx="250" cy="200" rx="118" ry="40"/><ellipse cx="250" cy="200" rx="118" ry="85"/>
        <ellipse cx="250" cy="200" rx="45" ry="118"/><ellipse cx="250" cy="200" rx="90" ry="118"/>
        <line x1="132" y1="200" x2="368" y2="200"/>
    </g>
    <!-- continents stylisés -->
    <g fill="#5f8fcf" fill-opacity=".55">
        <path d="M188 140c18-14 46-12 58 2 8 10-4 22-18 24-10 2-12 14-26 14-18 0-30-24-14-40z"/>
        <path d="M262 168c16-6 40 2 46 18 6 18-10 40-28 44-14 3-20-10-24-22-4-14-8-34 6-40z"/>
        <path d="M206 236c10-6 24 0 26 12 2 14-10 30-20 28-12-2-18-32-6-40z"/>
        <path d="M300 118c12-4 30 4 30 14 0 8-14 10-22 8-10-2-18-18-8-22z"/>
    </g>

    <!-- itinéraire -->
    <path d="M196 158 C 230 120, 300 120, 300 192 S 240 262, 214 250" fill="none" stroke="url(#gxGold)" stroke-width="3" stroke-dasharray="7 6" stroke-linecap="round"/>
    <g fill="url(#gxGold)">
        <path d="M196 140c-8 0-14 6-14 14 0 10 14 24 14 24s14-14 14-24c0-8-6-14-14-14z"/><circle cx="196" cy="154" r="5" fill="#16294a"/>
        <path d="M300 174c-8 0-14 6-14 14 0 10 14 24 14 24s14-14 14-24c0-8-6-14-14-14z"/><circle cx="300" cy="188" r="5" fill="#16294a"/>
        <path d="M214 232c-8 0-14 6-14 14 0 10 14 24 14 24s14-14 14-24c0-8-6-14-14-14z"/><circle cx="214" cy="246" r="5" fill="#16294a"/>
    </g>

    <!-- carte photo -->
    <g transform="translate(18 46) rotate(-8)">
        <rect width="116" height="96" rx="10" fill="#fff"/>
        <rect x="8" y="8" width="100" height="62" rx="6" fill="#cfe0f5"/>
        <path d="M8 62l28-26 22 18 16-12 34 28v0H8z" fill="#4f7fbf"/>
        <circle cx="86" cy="24" r="8" fill="#f0c14b"/>
        <rect x="8" y="78" width="60" height="6" rx="3" fill="#d9e1ec"/>
    </g>

    <!-- lecteur vidéo -->
    <g transform="translate(392 40) rotate(7)">
        <rect width="112" height="78" rx="10" fill="#fff"/>
        <rect x="8" y="8" width="96" height="50" rx="6" fill="#1a2942"/>
        <path d="M50 22l18 11-18 11z" fill="#f0c14b"/>
        <rect x="8" y="64" width="96" height="5" rx="2.5" fill="#d9e1ec"/><rect x="8" y="64" width="40" height="5" rx="2.5" fill="#d4af37"/>
    </g>

    <!-- article -->
    <g transform="translate(396 252) rotate(-5)">
        <rect width="104" height="100" rx="10" fill="#fff"/>
        <rect x="10" y="12" width="60" height="8" rx="4" fill="#1a2942"/>
        <rect x="10" y="28" width="84" height="5" rx="2.5" fill="#d9e1ec"/><rect x="10" y="40" width="78" height="5" rx="2.5" fill="#d9e1ec"/>
        <rect x="10" y="52" width="84" height="5" rx="2.5" fill="#d9e1ec"/><rect x="10" y="64" width="50" height="5" rx="2.5" fill="#d9e1ec"/>
        <rect x="10" y="80" width="34" height="10" rx="5" fill="#d4af37"/>
    </g>

    <!-- communauté -->
    <g transform="translate(30 286)">
        <rect width="128" height="56" rx="28" fill="#fff"/>
        <circle cx="30" cy="28" r="16" fill="#4f7fbf"/><circle cx="56" cy="28" r="16" fill="#d4af37"/><circle cx="82" cy="28" r="16" fill="#1a2942"/>
        <text x="104" y="34" font-family="Montserrat,sans-serif" font-size="16" font-weight="800" fill="#1a2942">+</text>
    </g>

    <!-- boussole -->
    <g transform="translate(250 200)">
        <circle r="20" fill="#fff" fill-opacity=".92"/>
        <path d="M0-14l5 14-5 14-5-14z" fill="#d4af37"/><path d="M0 0l5 0-5 14-5-14z" fill="#1a2942"/>
    </g>
</svg>
