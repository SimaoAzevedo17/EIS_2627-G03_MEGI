const profileForm = document.querySelector('[data-profile-form]');

if (profileForm) {
    const profileFields = Array.from(profileForm.querySelectorAll('input[required]'));
    const profileAlert = profileForm.querySelector('[data-profile-alert]');
    const editButton = profileForm.querySelector('[data-profile-edit]');
    const saveButton = profileForm.querySelector('[data-profile-save]');
    const cancelButton = profileForm.querySelector('[data-profile-cancel]');
    const profileKey = `pandaexpress.profile.${profileForm.dataset.profileRole}`;
    const defaultProfiles = {
        client: {
            name: 'Cliente de demonstração',
            email: 'cliente@pandaexpress.example',
            phone: '900000001',
            nif: '000000001'
        },
        courier: {
            name: 'Courier de demonstração',
            email: 'courier@pandaexpress.example',
            phone: '900000002',
            nif: '000000002'
        },
        staff: {
            name: 'Staff de demonstração',
            email: 'staff@pandaexpress.example',
            phone: '900000003',
            nif: '000000003'
        }
    };
    let originalValues = {};

    function showProfileMessage(message, state) {
        profileAlert.textContent = message;
        profileAlert.dataset.state = state;
    }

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

    const defaultProfile = defaultProfiles[profileForm.dataset.profileRole];
    if (!defaultProfile) {
        throw new Error(`Perfil desconhecido: ${profileForm.dataset.profileRole}`);
    }
    profileFields.forEach((field) => {
        field.value = defaultProfile[field.name];
    });

    try {
        const storedProfile = localStorage.getItem(profileKey);
        if (storedProfile) {
            const profile = JSON.parse(storedProfile);
            if (!profile || typeof profile !== 'object' || Array.isArray(profile)) {
                throw new TypeError('Os dados do perfil guardados são inválidos.');
            }
            profileFields.forEach((field) => {
                if (typeof profile[field.name] === 'string') {
                    field.value = profile[field.name];
                }
            });
        }
    } catch (error) {
        showProfileMessage('Não foi possível carregar os dados guardados. Pode corrigir os campos e tentar guardar novamente.', 'error');
    }

    profileFields.forEach((field) => {
        field.addEventListener('input', () => {
            validateProfileField(field);
            profileAlert.textContent = '';
            profileAlert.removeAttribute('data-state');
        });
        field.addEventListener('blur', () => validateProfileField(field));
    });

    editButton.addEventListener('click', () => {
        originalValues = Object.fromEntries(profileFields.map((field) => [field.name, field.value]));
        clearProfileErrors();
        profileAlert.textContent = '';
        profileAlert.removeAttribute('data-state');
        setEditing(true);
        profileFields[0].focus();
    });

    cancelButton.addEventListener('click', () => {
        profileFields.forEach((field) => {
            field.value = originalValues[field.name];
        });
        clearProfileErrors();
        profileAlert.textContent = '';
        profileAlert.removeAttribute('data-state');
        setEditing(false);
    });

    profileForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const isValid = profileFields.map(validateProfileField).every(Boolean);

        if (!isValid) {
            showProfileMessage('Verifique os campos assinalados antes de guardar.', 'error');
            profileForm.querySelector('[aria-invalid="true"]').focus();
            return;
        }

        const profile = Object.fromEntries(profileFields.map((field) => [field.name, field.value.trim()]));
        try {
            localStorage.setItem(profileKey, JSON.stringify(profile));
            showProfileMessage('Os seus dados pessoais foram guardados neste navegador.', 'success');
            setEditing(false);
        } catch (error) {
            showProfileMessage('Não foi possível guardar os dados neste navegador. Tente novamente.', 'error');
        }
    });
}
