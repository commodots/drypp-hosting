import './bootstrap';
import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.start();

// Numeric Formatter
window.formatNumber = function(n) {
    if (!n) return "";
    let value = n.toString().replace(/\D/g, "");
    if (value.length > 1) value = value.replace(/^0+/, '');
    return value.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
};

//  Global UI Initialization
window.initGlobalUI = function() {
    
    //  Handle Number Formatting
    document.querySelectorAll('.number-format').forEach(input => {
        input.value = window.formatNumber(input.value);
        input.addEventListener('focus', function() { if (this.value === '0') this.value = ''; });
        input.addEventListener('blur', function() { if (this.value === '') this.value = '0'; });
        input.addEventListener('input', (e) => {
            const pos = e.target.selectionStart;
            const oldLen = e.target.value.length;
            e.target.value = window.formatNumber(e.target.value);
            const newLen = e.target.value.length;
            e.target.setSelectionRange(pos + (newLen - oldLen), pos + (newLen - oldLen));
        });
    });

    //  Handle Form Submissions (Loading + Commas + Multiple Buttons)
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function(e) {
            
            //  Get the exact button that triggered the submit
            const submitBtn = e.submitter || this.querySelector('[data-loading-text]');

            //  Strip commas from numeric fields
            this.querySelectorAll('.number-format').forEach(input => {
                input.value = input.value.replace(/,/g, '') || 0;
            });

            //  Handle the Loading State
            if (submitBtn && submitBtn.hasAttribute('data-loading-text')) {
                
                
                if (submitBtn.name && submitBtn.value) {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = submitBtn.name;
                    hiddenInput.value = submitBtn.value;
                    this.appendChild(hiddenInput);
                }

                
                submitBtn.disabled = true;
                submitBtn.innerHTML = submitBtn.getAttribute('data-loading-text');
                submitBtn.classList.add('opacity-75', 'cursor-not-allowed');
                submitBtn.setAttribute('aria-busy', 'true');
                this.setAttribute('aria-busy', 'true');
            }
        });
    });

    const registrationForm = document.querySelector('[data-password-validation]');
    if (registrationForm) {
        const password = registrationForm.querySelector('#password');
        const confirmation = registrationForm.querySelector('#password_confirmation');
        const passwordStatus = registrationForm.querySelector('#password_status');
        const confirmationStatus = registrationForm.querySelector('#password_confirmation_status');

        const updatePasswordFeedback = () => {
            const rules = {
                length: password.value.length >= 8,
                lowercase: /[a-z]/.test(password.value),
                uppercase: /[A-Z]/.test(password.value),
                number: /\d/.test(password.value),
                symbol: /[^A-Za-z0-9]/.test(password.value),
            };

            Object.entries(rules).forEach(([rule, met]) => {
                const item = registrationForm.querySelector(`[data-password-rule="${rule}"]`);
                item.classList.toggle('text-emerald-300', met);
                item.classList.toggle('text-slate-400', !met);
                item.querySelector('[data-rule-status]').textContent = met ? 'Met' : 'Required';
            });

            const passwordValid = Object.values(rules).every(Boolean);
            password.setCustomValidity(
                password.value && !passwordValid
                    ? 'Password must meet all the listed requirements.'
                    : ''
            );
            password.setAttribute('aria-invalid', password.value && !passwordValid ? 'true' : 'false');
            passwordStatus.textContent = passwordValid
                ? 'Password meets all requirements.'
                : 'Password does not meet all requirements yet.';

            const confirmationMismatch = confirmation.value && confirmation.value !== password.value;
            confirmation.setCustomValidity(confirmationMismatch ? 'Passwords do not match.' : '');
            confirmation.setAttribute('aria-invalid', confirmationMismatch ? 'true' : 'false');
            confirmationStatus.textContent = !confirmation.value
                ? 'Enter the same password again to confirm.'
                : confirmationMismatch
                    ? 'Passwords do not match.'
                    : 'Passwords match.';
            confirmationStatus.classList.toggle('text-rose-300', Boolean(confirmationMismatch));
            confirmationStatus.classList.toggle('text-emerald-300', Boolean(confirmation.value) && !confirmationMismatch);
            confirmationStatus.classList.toggle('text-slate-400', !confirmation.value);
        };

        password.addEventListener('input', updatePasswordFeedback);
        confirmation.addEventListener('input', updatePasswordFeedback);
        updatePasswordFeedback();
    }

    // Auto-fade alerts
    document.querySelectorAll('.auto-fade').forEach(alert => {
        setTimeout(() => {
            alert.classList.add('opacity-0');
            setTimeout(() => alert.remove(), 500);
        }, 4000);
    });
};

document.addEventListener('DOMContentLoaded', window.initGlobalUI);