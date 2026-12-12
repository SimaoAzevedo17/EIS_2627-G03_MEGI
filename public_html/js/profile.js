/**
 * Personal data and password forms shared by all account dashboards.
 * Sprint 2: reads GET auth/me and saves with PUT profile (was localStorage in Sprint 1).
 */
const profileForm = document.querySelector('[data-profile-form]');

if (profileForm) {
    const profileFields = Array.from(profileForm.querySelectorAll('input[required]'));
    const profileAlert = profileForm.querySelector('[data-profile-alert]');
    const editButton = profileForm.querySelector('[data-profile-edit]');
    const saveButton = profileForm.querySelector('[data-profile-save]');
    const cancelButton = profileForm.querySelector('[data-profile-cancel]');
    let originalValues = {};

    function setEditing(isEditing) {
        profileFields.forEach((field) => {
            field.readOnly = !isEditing;
        });
        editButton.hidden = isEditing;
        saveButton.hidden = !isEditing;
        cancelButton.hidden = !isEditing;
    }

    function clearProfileErrors() {
        profileFields.forEach((field) => {
            field.setAttribute('aria-invalid', 'false');
            document.getElementById(field.getAttribute('aria-describedby')).textContent = '';
        });
    }

    function validateProfileField(field) {
        const error = document.getElementById(field.getAttribute('aria-describedby'));
        let message = '';
        if (!field.value.trim()) {
            message = 'Este campo é obrigatório.';
        } else if (!field.checkValidity()) {
            message = field.type === 'email'
                ? 'Introduza um endereço de email válido.'
                : field.name === 'phone'
                    ? 'O número de telefone deve ter 9 dígitos.'
                    : field.name === 'nif'
                        ? 'O NIF deve ter 9 dígitos.'
                        : 'Introduza um valor válido.';
        }
        error.textContent = message;
        field.setAttribute('aria-invalid', String(Boolean(message)));
        return !message;
    }

    function fill(user) {
        profileFields.forEach((field) => {
            field.value = user[field.name] ?? '';
        });
    }

    Api.get('auth/me')
        .then(fill)
        .catch((error) => UI.message(profileAlert, error.message, 'error'));

    profileFields.forEach((field) => {
        field.addEventListener('input', () => {
            validateProfileField(field);
            UI.message(profileAlert, '');
        });
        field.addEventListener('blur', () => validateProfileField(field));
    });

    editButton.addEventListener('click', () => {
        originalValues = Object.fromEntries(profileFields.map((field) => [field.name, field.value]));
        clearProfileErrors();
        UI.message(profileAlert, '');
        setEditing(true);
        profileFields[0].focus();
    });

    cancelButton.addEventListener('click', () => {
        fill(originalValues);
        clearProfileErrors();
        UI.message(profileAlert, '');
        setEditing(false);
    });

    profileForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!profileFields.map(validateProfileField).every(Boolean)) {
            UI.message(profileAlert, 'Verifique os campos assinalados antes de guardar.', 'error');
            profileForm.querySelector('[aria-invalid="true"]').focus();
            return;
        }
        const profile = Object.fromEntries(profileFields.map((field) => [field.name, field.value.trim()]));
        try {
            fill(await Api.put('profile', profile));
            UI.message(profileAlert, 'Os seus dados pessoais foram guardados.', 'success');
            setEditing(false);
        } catch (error) {
            UI.message(profileAlert, error.message, 'error');
        }
    });
}

const changePasswordForm = document.querySelector('[data-change-password-form]');

if (changePasswordForm) {
    const passwordAlert = changePasswordForm.querySelector('[data-password-alert]');
    const newPassword = changePasswordForm.elements.new_password;
    const confirmPassword = changePasswordForm.elements.confirm_password;
    const strengthMeter = changePasswordForm.querySelector('#password-strength-meter');
    const strengthLabel = changePasswordForm.querySelector('#password-strength-label');
    const matchMessage = changePasswordForm.querySelector('[data-password-match]');
    const passwordFields = {
        current: changePasswordForm.elements.current_password,
        new: newPassword,
        confirm: confirmPassword
    };
    const passwordFieldErrors = Object.fromEntries(
        Object.entries(passwordFields).map(([name]) => [
            name,
            changePasswordForm.querySelector(`[data-password-error="${name}"]`)
        ])
    );

    function setPasswordFieldError(name, message) {
        const field = passwordFields[name];
        const error = passwordFieldErrors[name];
        field.setAttribute('aria-invalid', String(Boolean(message)));
        error.textContent = message;
        error.hidden = !message;
    }

    function clearPasswordFieldErrors() {
        Object.keys(passwordFields).forEach((name) => setPasswordFieldError(name, ''));
    }

    function updateStrength() {
        const value = newPassword.value;
        const length = Array.from(value).length;
        const meetsMinimum = length >= 8;
        const optionalScore = [
            length >= 12,
            /\p{Ll}/u.test(value),
            /\p{Lu}/u.test(value),
            /\p{N}/u.test(value),
            /[\p{P}\p{S}]/u.test(value)
        ].filter(Boolean).length;
        const score = meetsMinimum ? 1 + optionalScore : Math.min(length / 8, 0.9);
        const strength = score === 0 ? 'empty'
            : !meetsMinimum ? 'weak'
            : score <= 2 ? 'weak'
                : score === 3 ? 'medium'
                    : score <= 5 ? 'good'
                        : 'strong';
        strengthMeter.dataset.strength = strength;
        strengthMeter.setAttribute('aria-valuenow', String(Math.round(score * 100) / 100));
        strengthMeter.setAttribute('aria-valuetext', score === 0
            ? 'Ainda não introduzida'
            : !meetsMinimum ? 'Abaixo do mínimo de 8 caracteres'
                : `${strengthLabelFor(score)}: ${score} de 6`);
        strengthMeter.querySelector('.password-strength-fill').style.width = `${score / 6 * 100}%`;
        strengthLabel.textContent = score === 0 ? '—' : strengthLabelFor(score);
        return meetsMinimum;
    }

    function strengthLabelFor(score) {
        if (score <= 2) {
            return 'Fraca';
        }
        if (score === 3) {
            return 'Razoável';
        }
        if (score <= 5) {
            return 'Boa';
        }
        return 'Forte';
    }

    function updatePasswordMatch() {
        const hasConfirmation = confirmPassword.value.length > 0;
        const matches = newPassword.value === confirmPassword.value;
        matchMessage.hidden = !hasConfirmation;
        matchMessage.textContent = hasConfirmation
            ? (matches ? 'As palavras-passe coincidem.' : 'As palavras-passe não coincidem.')
            : '';
        matchMessage.classList.toggle('password-match-valid', hasConfirmation && matches);
        matchMessage.classList.toggle('password-match-invalid', hasConfirmation && !matches);
    }

    passwordFields.current.addEventListener('input', () => {
        setPasswordFieldError('current', '');
        UI.message(passwordAlert, '');
    });
    newPassword.addEventListener('input', () => {
        setPasswordFieldError('new', '');
        setPasswordFieldError('confirm', '');
        updateStrength();
        updatePasswordMatch();
    });
    confirmPassword.addEventListener('input', () => {
        setPasswordFieldError('confirm', '');
        updatePasswordMatch();
    });

    changePasswordForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        UI.message(passwordAlert, '');
        clearPasswordFieldErrors();

        if (!passwordFields.current.value) {
            setPasswordFieldError('current', 'Introduza a palavra-passe atual.');
            passwordFields.current.focus();
            return;
        }
        if (!newPassword.value) {
            setPasswordFieldError('new', 'Introduza uma nova palavra-passe.');
            newPassword.focus();
            return;
        }
        if (!confirmPassword.value) {
            setPasswordFieldError('confirm', 'Confirme a nova palavra-passe.');
            confirmPassword.focus();
            return;
        }
        if (newPassword.value !== confirmPassword.value) {
            setPasswordFieldError('confirm', 'A confirmação não coincide com a nova palavra-passe.');
            matchMessage.hidden = true;
            confirmPassword.focus();
            return;
        }

        if (!updateStrength()) {
            setPasswordFieldError('new', 'A nova palavra-passe deve ter pelo menos 8 caracteres.');
            newPassword.focus();
            return;
        }

        const passwordData = Object.fromEntries(new FormData(changePasswordForm));
        try {
            const result = await Api.put('auth/password', passwordData);
            changePasswordForm.reset();
            clearPasswordFieldErrors();
            updateStrength();
            updatePasswordMatch();
            UI.message(passwordAlert, result.message, 'success');
        } catch (error) {
            if (error.message === 'A palavra-passe atual está incorreta.') {
                setPasswordFieldError('current', error.message);
                passwordFields.current.focus();
            } else {
                UI.message(passwordAlert, error.message, 'error');
            }
        }
    });
}

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    const password = document.getElementById(toggle.getAttribute('aria-controls'));
    const showIcon = toggle.querySelector('[data-password-show-icon]');
    const hideIcon = toggle.querySelector('[data-password-hide-icon]');

    toggle.addEventListener('click', () => {
        const isPasswordVisible = password.type === 'password';
        password.type = isPasswordVisible ? 'text' : 'password';
        toggle.setAttribute('aria-label', isPasswordVisible ? 'Ocultar palavra-passe' : 'Mostrar palavra-passe');
        showIcon.hidden = isPasswordVisible;
        hideIcon.hidden = !isPasswordVisible;
    });
});
