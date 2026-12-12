<h3 class="section-heading password-section-heading">Alterar palavra-passe</h3>
<form class="dashboard-form" data-change-password-form novalidate>
    <div class="form-alert" data-password-alert role="status" aria-live="polite"></div>
    <div class="form-grid">
        <div class="field">
            <label for="current-password">Palavra-passe atual <span class="required-mark" aria-hidden="true">*</span></label>
            <div class="password-input">
                <input id="current-password" name="current_password" type="password" autocomplete="current-password" required
                       aria-describedby="current-password-error">
                <button class="password-toggle" data-password-toggle type="button" aria-label="Mostrar palavra-passe"
                        aria-controls="current-password">
                    <svg data-password-show-icon viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <svg data-password-hide-icon viewBox="0 0 24 24" aria-hidden="true" focusable="false" hidden>
                        <path d="m3 3 18 18"></path>
                        <path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7s-3.6 7-10 7a10.8 10.8 0 0 1-4-.8"></path>
                        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path>
                    </svg>
                </button>
            </div>
            <p class="field-error" id="current-password-error" data-password-error="current" role="alert" hidden></p>
        </div>
        <div class="field">
            <label for="new-password">Nova palavra-passe <span class="required-mark" aria-hidden="true">*</span></label>
            <div class="password-input">
                <input id="new-password" name="new_password" type="password" autocomplete="new-password" minlength="8" required
                       aria-describedby="password-strength-label password-minimum-hint new-password-error">
                <button class="password-toggle" data-password-toggle type="button" aria-label="Mostrar palavra-passe"
                        aria-controls="new-password">
                    <svg data-password-show-icon viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <svg data-password-hide-icon viewBox="0 0 24 24" aria-hidden="true" focusable="false" hidden>
                        <path d="m3 3 18 18"></path>
                        <path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7s-3.6 7-10 7a10.8 10.8 0 0 1-4-.8"></path>
                        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path>
                    </svg>
                </button>
            </div>
            <div class="password-strength" id="password-strength">
                <div class="password-strength-heading">
                    <span>Força</span>
                    <strong id="password-strength-label" aria-live="polite">—</strong>
                </div>
                <div class="password-strength-track" id="password-strength-meter" role="progressbar"
                     aria-label="Força da nova palavra-passe" aria-valuemin="0" aria-valuemax="6" aria-valuenow="0"
                     data-strength="empty">
                    <span class="password-strength-fill"></span>
                </div>
                <span class="field-hint password-minimum-hint" id="password-minimum-hint">Obrigatório: pelo menos 8 caracteres.</span>
            </div>
            <p class="field-error" id="new-password-error" data-password-error="new" role="alert" hidden></p>
        </div>
        <div class="field">
            <label for="confirm-password">Confirmar nova palavra-passe <span class="required-mark" aria-hidden="true">*</span></label>
            <div class="password-input">
                <input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" minlength="8" required
                       aria-describedby="confirm-password-error">
                <button class="password-toggle" data-password-toggle type="button" aria-label="Mostrar palavra-passe"
                        aria-controls="confirm-password">
                    <svg data-password-show-icon viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <svg data-password-hide-icon viewBox="0 0 24 24" aria-hidden="true" focusable="false" hidden>
                        <path d="m3 3 18 18"></path>
                        <path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7s-3.6 7-10 7a10.8 10.8 0 0 1-4-.8"></path>
                        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path>
                    </svg>
                </button>
            </div>
            <p class="field-error" id="confirm-password-error" data-password-error="confirm" role="alert" hidden></p>
            <p class="field-hint" data-password-match hidden></p>
        </div>
        <div class="field field-full">
            <button class="primary-button" type="submit">Guardar nova palavra-passe</button>
        </div>
    </div>
</form>
