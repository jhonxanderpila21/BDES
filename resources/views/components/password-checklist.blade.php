@props([
    'inputId' => 'password',
    'errors' => [],
])

@php
    $errorList = collect((array) $errors);
    $hasPasswordStrengthError = $errorList->contains(function ($msg) {
        $lower = strtolower((string) $msg);
        return str_contains($lower, 'at least 8 characters')
            || str_contains($lower, 'uppercase')
            || str_contains($lower, 'lowercase')
            || str_contains($lower, 'one number')
            || str_contains($lower, 'one letter');
    });
    $checklistId = 'password-checklist-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $inputId);
    $initialColor = $hasPasswordStrengthError ? '#dc2626' : '#475569';
@endphp

<ul
    id="{{ $checklistId }}"
    data-password-checklist-for="{{ $inputId }}"
    data-has-server-error="{{ $hasPasswordStrengthError ? 'true' : 'false' }}"
    class="mt-2.5 p-3 rounded-lg bg-slate-50 border border-slate-200 space-y-1.5"
    aria-live="polite"
>
    <li data-rule="length" class="flex items-center gap-2 text-xs transition-colors duration-150" style="color: {{ $initialColor }};">
        <span data-rule-icon class="w-4 inline-flex items-center justify-center shrink-0 font-bold leading-none">&bull;</span>
        <span>At least 8 characters</span>
    </li>
    <li data-rule="uppercase" class="flex items-center gap-2 text-xs transition-colors duration-150" style="color: {{ $initialColor }};">
        <span data-rule-icon class="w-4 inline-flex items-center justify-center shrink-0 font-bold leading-none">&bull;</span>
        <span>At least one uppercase letter</span>
    </li>
    <li data-rule="lowercase" class="flex items-center gap-2 text-xs transition-colors duration-150" style="color: {{ $initialColor }};">
        <span data-rule-icon class="w-4 inline-flex items-center justify-center shrink-0 font-bold leading-none">&bull;</span>
        <span>At least one lowercase letter</span>
    </li>
    <li data-rule="number" class="flex items-center gap-2 text-xs transition-colors duration-150" style="color: {{ $initialColor }};">
        <span data-rule-icon class="w-4 inline-flex items-center justify-center shrink-0 font-bold leading-none">&bull;</span>
        <span>At least one number</span>
    </li>
</ul>

<script>
    (function () {
        function bindChecklist() {
            const checklist = document.getElementById(@js($checklistId));
            const input = document.getElementById(@js($inputId));
            if (!checklist || !input || checklist.dataset.bound === 'true') return;
            checklist.dataset.bound = 'true';

            const hasServerError = checklist.dataset.hasServerError === 'true';
            const rules = {
                length: (v) => v.length >= 8,
                uppercase: (v) => /[A-Z]/.test(v),
                lowercase: (v) => /[a-z]/.test(v),
                number: (v) => /[0-9]/.test(v),
            };

            function update() {
                const val = input.value || '';
                const showUnmetAsRed = val.length > 0 || hasServerError;

                Object.entries(rules).forEach(([key, testFn]) => {
                    const item = checklist.querySelector(`[data-rule="${key}"]`);
                    if (!item) return;

                    const icon = item.querySelector('[data-rule-icon]');
                    const met = testFn(val);

                    item.classList.remove('text-emerald-600', 'text-red-600', 'font-medium');

                    if (met) {
                        item.classList.add('text-emerald-600', 'font-medium');
                        item.style.color = '#059669';
                        if (icon) icon.innerHTML = '<i class="fas fa-check text-xs" aria-hidden="true"></i>';
                    } else if (showUnmetAsRed) {
                        item.classList.add('text-red-600');
                        item.style.color = '#dc2626';
                        if (icon) icon.innerHTML = '&bull;';
                    } else {
                        item.style.color = '#475569';
                        if (icon) icon.innerHTML = '&bull;';
                    }
                });
            }

            input.addEventListener('input', update);
            input.addEventListener('keyup', update);
            input.addEventListener('change', update);
            update();
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bindChecklist);
        } else {
            bindChecklist();
        }
    })();
</script>
