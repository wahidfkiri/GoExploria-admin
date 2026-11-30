<script>
// Validation côté navigateur avant envoi (le serveur revalide tout).
document.querySelectorAll('form[data-gx-validate]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
        var premier = null;
        form.querySelectorAll('.gx-error[data-js]').forEach(function (n) { n.remove(); });
        form.querySelectorAll('input,select,textarea').forEach(function (el) {
            el.classList.remove('is-invalid');
            if (el.type === 'hidden' || el.disabled) return;
            var msg = '';
            if (el.required && !String(el.value).trim() && el.type !== 'checkbox' && el.type !== 'radio') msg = 'Ce champ est obligatoire.';
            else if (el.type === 'email' && el.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value)) msg = 'Adresse e-mail invalide.';
            else if (el.type === 'url' && el.value && !/^https?:\/\//i.test(el.value)) msg = 'Le lien doit commencer par https://';
            else if (el.minLength > 0 && el.value && el.value.length < el.minLength) msg = el.minLength + ' caractères minimum.';
            else if (el.type === 'checkbox' && el.required && !el.checked) msg = 'Obligatoire.';
            if (el.id === 'password_confirmation') {
                var p = form.querySelector('#password');
                if (p && p.value && el.value !== p.value) msg = 'Les mots de passe ne correspondent pas.';
            }
            if (msg) {
                el.classList.add('is-invalid');
                var d = document.createElement('div');
                d.className = 'gx-error'; d.dataset.js = '1'; d.textContent = msg;
                (el.closest('.gx-check') || el).insertAdjacentElement('afterend', d);
                premier = premier || el;
            }
        });
        var groupes = {};
        form.querySelectorAll('input[type=radio][required]').forEach(function (r) { groupes[r.name] = groupes[r.name] || form.querySelector('input[name="' + r.name + '"]:checked'); });
        Object.keys(groupes).forEach(function (nom) {
            if (!groupes[nom]) {
                var zone = form.querySelector('[data-group="' + nom + '"]');
                if (zone) { var d = document.createElement('div'); d.className = 'gx-error'; d.dataset.js = '1'; d.textContent = 'Choisissez une option.'; zone.insertAdjacentElement('afterend', d); }
                premier = premier || form.querySelector('input[name="' + nom + '"]');
            }
        });
        if (premier) { e.preventDefault(); premier.focus(); return; }
        var b = form.querySelector('button[type=submit]');
        if (b) { b.disabled = true; b.insertAdjacentHTML('beforeend', ' <i class="fas fa-spinner fa-spin"></i>'); }
    });
});
</script>
