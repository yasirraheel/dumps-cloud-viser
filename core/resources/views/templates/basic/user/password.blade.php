@extends('Template::layouts.master')

@section('content')
    <div class="my-120">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card custom--card">
                        <div class="card-body">
                            <form method="post">
                                @csrf
                                <div class="form-group">
                                    <label class="form--label">@lang('Current Password')</label>
                                    <div class="password-field-wrap"><input type="password" class="form--control md-style" name="current_password" required autocomplete="current-password"><button type="button" class="password-view-btn" tabindex="-1" aria-label="Show password"><i class="las la-eye"></i></button></div>
                                </div>
                                <div class="form-group">
                                    <label class="form--label">@lang('Password')</label>
                                    <div class="password-field-wrap"><input type="password" class="form--control md-style @if (gs('secure_password')) secure-password @endif" name="password" required autocomplete="current-password"><button type="button" class="password-view-btn" tabindex="-1" aria-label="Show password"><i class="las la-eye"></i></button></div>
                                </div>
                                <div class="form-group">
                                    <label class="form--label">@lang('Confirm Password')</label>
                                    <div class="password-field-wrap"><input type="password" class="form--control md-style" name="password_confirmation" required autocomplete="current-password"><button type="button" class="password-view-btn" tabindex="-1" aria-label="Show password"><i class="las la-eye"></i></button></div>
                                </div>
                                <button type="submit" class="w-100 btn btn--base">@lang('Submit')</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
@if (gs('secure_password'))
    @push('script-lib')
        <script src="{{ asset('assets/global/js/secure_password.js') }}"></script>
    @endpush
@endif
@push('style')
    <style>
        .password-field-wrap{position:relative}
        .password-field-wrap input{padding-right:44px}
        .password-view-btn{position:absolute;right:6px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#6c757d;font-size:20px;line-height:1;padding:6px;cursor:pointer}
        .password-view-btn:hover{color:#333}
    </style>
    <style>
        .input-popup p.error {
            color: hsl(var(--white) / .75);
        }

        .input-popup p.success {
            color: hsl(var(--white));
        }

        .hover-input-popup .input-popup {
            bottom: 80%;
        }
    </style>
@endpush
@push('script')
    <script>
        document.querySelectorAll('.password-view-btn').forEach(function(btn){
            btn.addEventListener('click',function(){
                var input=btn.parentElement.querySelector('input');
                var show=input.type==='password';
                input.type=show?'text':'password';
                btn.innerHTML=show?'<i class="las la-eye-slash"></i>':'<i class="las la-eye"></i>';
                btn.setAttribute('aria-label',show?'Hide password':'Show password');
                input.focus();
            });
        });
    </script>
@endpush
