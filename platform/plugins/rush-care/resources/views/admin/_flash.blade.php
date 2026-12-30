@if (session('rc_ok'))<div class="alert alert-success" role="status">{{ session('rc_ok') }}</div>@endif
@if (session('rc_err'))<div class="alert alert-danger" role="alert">{{ session('rc_err') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
