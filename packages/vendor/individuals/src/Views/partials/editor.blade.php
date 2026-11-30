{{--
    Éditeur riche minimal, sans dépendance : contenteditable + barre d'outils.
    Le HTML est recopié dans un champ caché à l'envoi, puis nettoyé côté serveur
    (HtmlSanitizer : liste blanche de balises).
--}}
<div class="gx-editor" data-gx-editor>
    <div class="gx-toolbar" role="toolbar" aria-label="Mise en forme">
        <button type="button" data-cmd="formatBlock" data-arg="h2" title="Titre">H2</button>
        <button type="button" data-cmd="formatBlock" data-arg="h3" title="Sous-titre">H3</button>
        <button type="button" data-cmd="formatBlock" data-arg="p" title="Paragraphe">¶</button>
        <span class="sep"></span>
        <button type="button" data-cmd="bold" title="Gras"><i class="fas fa-bold"></i></button>
        <button type="button" data-cmd="italic" title="Italique"><i class="fas fa-italic"></i></button>
        <button type="button" data-cmd="underline" title="Souligné"><i class="fas fa-underline"></i></button>
        <span class="sep"></span>
        <button type="button" data-cmd="insertUnorderedList" title="Liste"><i class="fas fa-list-ul"></i></button>
        <button type="button" data-cmd="insertOrderedList" title="Liste numérotée"><i class="fas fa-list-ol"></i></button>
        <button type="button" data-cmd="formatBlock" data-arg="blockquote" title="Citation"><i class="fas fa-quote-right"></i></button>
        <span class="sep"></span>
        <button type="button" data-cmd="link" title="Lien"><i class="fas fa-link"></i></button>
        <button type="button" data-cmd="unlink" title="Retirer le lien"><i class="fas fa-unlink"></i></button>
        <button type="button" data-cmd="image" title="Image (adresse https)"><i class="fas fa-image"></i></button>
        <span class="sep"></span>
        <button type="button" data-cmd="removeFormat" title="Effacer la mise en forme"><i class="fas fa-remove-format"></i></button>
        <button type="button" data-cmd="undo" title="Annuler"><i class="fas fa-undo"></i></button>
    </div>
    <div class="gx-editable gx-prose" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Contenu de l'article"
         data-placeholder="Racontez votre découverte…">{!! \Vendor\Individuals\Support\HtmlSanitizer::clean($value) !!}</div>
    <textarea name="{{ $name }}" hidden></textarea>
</div>

@once
@push('scripts')
<script>
document.querySelectorAll('[data-gx-editor]').forEach(function (wrap) {
    var zone = wrap.querySelector('.gx-editable'), champ = wrap.querySelector('textarea'), form = wrap.closest('form');
    var sync = function () { champ.value = zone.innerHTML.trim() === '<br>' ? '' : zone.innerHTML; };
    document.execCommand('defaultParagraphSeparator', false, 'p');

    wrap.querySelectorAll('[data-cmd]').forEach(function (b) {
        b.addEventListener('mousedown', function (e) { e.preventDefault(); });
        b.addEventListener('click', function () {
            var cmd = b.dataset.cmd;
            zone.focus();
            if (cmd === 'link') {
                var url = prompt('Adresse du lien (https://…)');
                if (url && /^(https?:\/\/|mailto:)/i.test(url.trim())) document.execCommand('createLink', false, url.trim());
            } else if (cmd === 'image') {
                var src = prompt('Adresse de l\'image (https://…)\nAstuce : ouvrez une de vos photos dans « Mes photos » et copiez son adresse.');
                if (src && /^https:\/\//i.test(src.trim())) document.execCommand('insertImage', false, src.trim());
            } else if (cmd === 'formatBlock') {
                document.execCommand('formatBlock', false, '<' + b.dataset.arg + '>');
            } else {
                document.execCommand(cmd, false, null);
            }
            sync();
        });
    });

    // Collage en texte brut : évite d'importer styles et balises de Word ou du web.
    zone.addEventListener('paste', function (e) {
        e.preventDefault();
        var texte = (e.clipboardData || window.clipboardData).getData('text/plain');
        document.execCommand('insertText', false, texte);
    });
    zone.addEventListener('input', sync);
    if (form) form.addEventListener('submit', sync);
    sync();
});
</script>
@endpush
@endonce
