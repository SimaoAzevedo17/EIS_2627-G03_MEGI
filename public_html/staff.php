<?php
// Presentation tier: only logged-in staff can open this page.
require __DIR__ . '/../app/bootstrap.php';
$user = Auth::requirePageRole('staff');
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Painel PandaExpress para aprovar estafetas e veículos.">
    <title>Painel da Equipa | PandaExpress</title>
    <link rel="stylesheet" href="style.css?v=13">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="index.html" aria-label="PandaExpress, página inicial">
            <img src="logo.svg" alt="">
            <span><strong>PandaExpress</strong><small>ENTREGAS · LOGÍSTICA</small></span>
        </a>
        <nav class="site-nav" aria-label="Navegação principal">
            <a href="index.html">Início</a>
            <a href="staff.php" aria-current="page">Painel da Equipa</a>
            <a href="team.html">Equipa</a>
            <a href="#" data-logout>Sair</a>
        </nav>
    </header>

    <main class="page-main">
        <div class="intro">
            <h2>Painel da Equipa</h2>
            <p>Olá, <?= htmlspecialchars($user['name']) ?>. Reveja os pedidos de adesão e os documentos dos veículos.</p>
            <div class="form-alert" id="staff-alerts" role="status" aria-live="polite"></div>
        </div>

        <div class="dashboard-tabs" role="tablist" aria-label="Secções do painel da equipa">
            <button class="dashboard-tab" id="staff-profile-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="staff-profile-panel" tabindex="-1">Dados pessoais</button>
            <button class="dashboard-tab" id="staff-couriers-tab" type="button" role="tab"
                    aria-selected="true" aria-controls="staff-couriers-panel">Estafetas</button>
            <button class="dashboard-tab" id="staff-vehicles-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="staff-vehicles-panel" tabindex="-1">Veículos</button>
        </div>

        <section class="dashboard-panel dashboard-tab-panel" id="staff-profile-panel" role="tabpanel"
                 aria-labelledby="staff-profile-tab" tabindex="0" hidden>
            <h3 class="section-heading" id="profile-heading">Os meus dados pessoais</h3>
            <p class="section-description">Consulte os seus dados e selecione Alterar para os editar.</p>
            <form class="dashboard-form profile-form" data-profile-form data-profile-role="staff" novalidate>
                <div class="form-alert" data-profile-alert role="alert" aria-live="polite"></div>
                <div class="form-grid">
                    <div class="field">
                        <label for="profile-name">Nome <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="profile-name" name="name" type="text" autocomplete="name" required readonly
                               aria-describedby="profile-name-error">
                        <p class="field-error" id="profile-name-error"></p>
                    </div>
                    <div class="field">
                        <label for="profile-email">Email <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="profile-email" name="email" type="email" autocomplete="email" required readonly
                               aria-describedby="profile-email-error">
                        <p class="field-error" id="profile-email-error"></p>
                    </div>
                    <div class="field">
                        <label for="profile-phone">Telefone <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="profile-phone" name="phone" type="tel" inputmode="numeric" pattern="[0-9]{9}"
                               autocomplete="tel" required readonly aria-describedby="profile-phone-error">
                        <p class="field-error" id="profile-phone-error"></p>
                    </div>
                    <div class="field">
                        <label for="profile-nif">NIF <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="profile-nif" name="nif" type="text" inputmode="numeric" pattern="[0-9]{9}" required readonly
                               aria-describedby="profile-nif-error">
                        <p class="field-error" id="profile-nif-error"></p>
                    </div>
                    <div class="field field-full profile-actions">
                        <button class="primary-button" type="button" data-profile-edit>Alterar</button>
                        <button class="primary-button" type="submit" data-profile-save hidden>Guardar</button>
                        <button class="secondary-button" type="button" data-profile-cancel hidden>Cancelar</button>
                    </div>
                </div>
            </form>
            <?php require __DIR__ . '/password-change-form.php'; ?>
        </section>

        <div class="dashboard-tab-panel" id="staff-couriers-panel" role="tabpanel"
             aria-labelledby="staff-couriers-tab" tabindex="0">
            <section class="dashboard-panel" aria-labelledby="courier-approvals-heading">
                <h3 class="section-heading" id="courier-approvals-heading">Pedidos de aprovação de estafetas</h3>
                <p class="section-description">Verifique a carta de condução e o cartão de cidadão (documentos e números) antes de aprovar.</p>
                <div class="form-alert" id="courier-approvals-alert" role="status" aria-live="polite"></div>
                <div class="data-table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Estafeta</th>
                                <th scope="col">Email</th>
                                <th scope="col">Data do pedido</th>
                                <th scope="col">Documentos</th>
                                <th scope="col">Ações</th>
                            </tr>
                        </thead>
                        <tbody id="courier-approvals-list"></tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="dashboard-tab-panel" id="staff-vehicles-panel" role="tabpanel"
             aria-labelledby="staff-vehicles-tab" tabindex="0" hidden>
            <section class="dashboard-panel" aria-labelledby="vehicle-approvals-heading">
                <h3 class="section-heading" id="vehicle-approvals-heading">Veículos e documentação</h3>
                <p class="section-description">Aprove veículos novos ou com documentos atualizados. Os alertas assinalam seguros e inspeções expirados ou a expirar em 30 dias.</p>
                <div class="vehicle-filter">
                    <label for="vehicle-document-filter">Filtrar</label>
                    <select class="vehicle-select" id="vehicle-document-filter">
                        <option value="all">Todos os veículos</option>
                        <option value="pending">Pendentes de aprovação</option>
                        <option value="expired">Documentação expirada</option>
                        <option value="expiring">A expirar em breve</option>
                    </select>
                    <p class="filter-result" id="vehicle-filter-result" aria-live="polite"></p>
                </div>
                <div class="form-alert" id="staff-vehicle-alert" role="status" aria-live="polite"></div>
                <div class="data-table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Veículo</th>
                                <th scope="col">Estafeta</th>
                                <th scope="col">Seguro</th>
                                <th scope="col">Inspeção</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Ação</th>
                            </tr>
                        </thead>
                        <tbody id="vehicle-approvals-list"></tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <footer class="site-footer">
        <p>&copy; 2026 PandaExpress · Entregas com espírito de Natal</p>
    </footer>
    <script src="js/api.js?v=8"></script>
    <script src="js/profile.js?v=12"></script>
    <script src="js/staff.js?v=8"></script>
</body>
</html>
