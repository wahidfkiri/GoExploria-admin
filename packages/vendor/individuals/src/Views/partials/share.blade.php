{{-- Partage : liens des réseaux (aucun script tiers chargé) + copie du lien. $shareUrl, $shareTitle --}}
@php $u = urlencode($shareUrl); $t = urlencode($shareTitle); @endphp
<div class="gx-share">
    <a href="https://www.facebook.com/sharer/sharer.php?u={{ $u }}" target="_blank" rel="noopener" aria-label="Partager sur Facebook"><i class="fab fa-facebook-f"></i></a>
    <a href="https://www.linkedin.com/sharing/share-offsite/?url={{ $u }}" target="_blank" rel="noopener" aria-label="Partager sur LinkedIn"><i class="fab fa-linkedin-in"></i></a>
    <a href="https://twitter.com/intent/tweet?url={{ $u }}&text={{ $t }}" target="_blank" rel="noopener" aria-label="Partager sur X"><i class="fab fa-x-twitter"></i></a>
    <a href="https://wa.me/?text={{ $t }}%20{{ $u }}" target="_blank" rel="noopener" aria-label="Partager sur WhatsApp"><i class="fab fa-whatsapp"></i></a>
    <a href="mailto:?subject={{ rawurlencode($shareTitle) }}&body={{ $u }}" aria-label="Partager par e-mail"><i class="fas fa-envelope"></i></a>
    <button type="button" aria-label="Copier le lien" onclick="(navigator.share ? navigator.share({title: this.dataset.t, url: this.dataset.u}) : navigator.clipboard.writeText(this.dataset.u).then(() => { this.innerHTML = '<i class=&quot;fas fa-check&quot;></i>'; })).catch(function(){})"
            data-u="{{ $shareUrl }}" data-t="{{ $shareTitle }}"><i class="fas fa-share-alt"></i></button>
</div>
