@if (session('status'))
    <div class="gx-alert gx-alert-ok" role="status"><i class="fas fa-check-circle"></i><span>{{ session('status') }}</span></div>
@endif
@if (session('error'))
    <div class="gx-alert gx-alert-err" role="alert"><i class="fas fa-exclamation-circle"></i><span>{{ session('error') }}</span></div>
@endif
@if ($errors->any())
    <div class="gx-alert gx-alert-err" role="alert">
        <i class="fas fa-exclamation-circle"></i>
        <span>{{ $errors->count() > 1 ? 'Merci de corriger les champs signalés.' : $errors->first() }}</span>
    </div>
@endif
