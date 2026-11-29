/**
 * Personal data form shared by the client, courier and staff pages.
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
