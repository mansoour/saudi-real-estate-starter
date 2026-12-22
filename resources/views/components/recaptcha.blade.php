{{-- reCAPTCHA v3 for the enclosing form: gets a token from Google just before sending. Only when switched on for this form.
     Google's script (several hundred KB) is fetched once someone starts on the form, not with the page. --}}
@props(['form'])
@php($recaptcha = app(\App\Security\Recaptcha::class))
@if ($recaptcha->enabledFor($form))
    <input type="hidden" name="recaptcha_token" value="" data-recaptcha="{{ $form }}" data-recaptcha-src="https://www.google.com/recaptcha/api.js?render={{ urlencode($recaptcha->siteKey()) }}">
    <p class="mt-3 text-xs leading-relaxed text-gray-500 [.site-footer_&]:text-white/60">{{ __('ui.recaptcha.notice') }}</p>
    @once
        <script>
            (function () {
                var siteKey = @js($recaptcha->siteKey()), loading = null;
                function load(src) {
                    loading = loading || new Promise(function (resolve, reject) {
                        var script = document.createElement('script');
                        script.src = src;
                        script.async = true;
                        script.onload = function () { grecaptcha.ready(resolve); };
                        script.onerror = reject;
                        document.head.appendChild(script);
                    });
                    return loading;
                }
                function fieldOf(target) {
                    var form = target instanceof Element ? target.closest('form') : null;
                    return form ? form.querySelector('[data-recaptcha]') : null;
                }
                ['focusin', 'pointerdown'].forEach(function (type) {
                    document.addEventListener(type, function (event) {
                        var field = fieldOf(event.target);
                        if (field) { load(field.dataset.recaptchaSrc).catch(function () {}); }
                    }, { capture: true, passive: true });
                });
                document.addEventListener('submit', function (event) {
                    var form = event.target, field = form.querySelector('[data-recaptcha]');
                    if (!field || form.dataset.recaptchaReady === '1') { return; }
                    event.preventDefault();
                    var send = function () { form.dataset.recaptchaReady = '1'; form.requestSubmit ? form.requestSubmit() : form.submit(); };
                    load(field.dataset.recaptchaSrc)
                        .then(function () { return grecaptcha.execute(siteKey, { action: field.dataset.recaptcha }); })
                        // Without Google (blocked or offline) the form is sent without a token, and the server decides.
                        .then(function (token) { field.value = token; send(); }, send);
                }, true);
            })();
        </script>
    @endonce
    <x-input-error :messages="$errors->get('recaptcha_token')" />
@endif
