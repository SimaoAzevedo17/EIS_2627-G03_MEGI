<?php
// Presentation tier: only the administrator can open this page.
require __DIR__ . '/../app/bootstrap.php';
$user = Auth::requirePageRole('admin');
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Painel de administração PandaExpress para gerir utilizadores e indicadores operacionais.">
    <title>Painel de Administração | PandaExpress</title>
    <link rel="stylesheet" href="style.css?v=15">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="index.html" aria-label="PandaExpress, página inicial">
            <img src="logo.svg" alt="">
            <span><strong>PandaExpress</strong><small>ENTREGAS · LOGÍSTICA</small></span>
        </a>
        <nav class="site-nav" aria-label="Navegação principal">
            <a href="index.html">Início</a>
            <a href="admin.php" aria-current="page">Administração</a>
            <a href="team.html">Equipa</a>
            <a href="#" data-logout>Sair</a>
        </nav>
    </header>

    <main class="page-main">
        <div class="intro">
            <h2>Painel de Administração</h2>
            <p>Olá, <?= htmlspecialchars($user['name']) ?>. Gira aprovações, preços e dados, e acompanhe a operação em tempo real.</p>
        </div>

        <div class="dashboard-tabs admin-dashboard-tabs" role="tablist" aria-label="Secções do painel de administração">
            <button class="dashboard-tab" id="admin-profile-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="admin-profile-panel" tabindex="-1">Dados pessoais</button>
            <button class="dashboard-tab" id="admin-dashboard-tab" type="button" role="tab"
                    aria-selected="true" aria-controls="admin-dashboard-panel">Indicadores operacionais</button>
            <button class="dashboard-tab" id="admin-approvals-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="admin-approvals-panel" tabindex="-1">Aprovações de staff</button>
            <button class="dashboard-tab" id="admin-pricing-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="admin-pricing-panel" tabindex="-1">Preçário</button>
            <button class="dashboard-tab" id="admin-csv-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="admin-csv-panel" tabindex="-1">Importar/exportar CSV</button>
        </div>

        <div class="dashboard-tab-panel" id="admin-dashboard-panel" role="tabpanel"
             aria-labelledby="admin-dashboard-tab" tabindex="0">
            <section class="dashboard-panel" aria-labelledby="kpi-heading">
                <h3 class="section-heading" id="kpi-heading">Indicadores operacionais</h3>
                <p class="section-description">Calculados em tempo real a partir da base de dados.</p>
                <div class="form-alert" id="kpi-alert" role="status" aria-live="polite"></div>
                <div class="kpi-grid" id="kpi-grid"></div>
                <div class="analytics-grid">
                    <figure class="chart-card" aria-labelledby="revenue-chart-title">
                        <figcaption>
                            <h4 id="revenue-chart-title">Receita por mês</h4>
                            <p>Pagamentos confirmados nos últimos 12 meses</p>
                        </figcaption>
                        <ol class="bar-chart" id="revenue-chart" aria-label="Receita por mês"></ol>
                    </figure>
                    <figure class="chart-card" aria-labelledby="status-chart-title">
                        <figcaption>
                            <h4 id="status-chart-title">Estado das encomendas</h4>
                            <p>Distribuição atual</p>
                        </figcaption>
                        <div class="status-chart" id="status-chart" role="img"></div>
                        <ul class="chart-legend" id="status-legend"></ul>
                    </figure>
                </div>
                <div class="analytics-grid">
                    <figure class="chart-card" aria-labelledby="orders-chart-title">
                        <figcaption>
                            <h4 id="orders-chart-title">Encomendas por mês</h4>
                            <p>Encomendas criadas nos últimos 12 meses</p>
                        </figcaption>
                        <ol class="bar-chart" id="orders-chart" aria-label="Encomendas por mês"></ol>
                    </figure>
                    <figure class="chart-card" aria-labelledby="vehicles-table-title">
                        <figcaption>
                            <h4 id="vehicles-table-title">Veículos aprovados por tipo e utilizadores ativos</h4>
                        </figcaption>
                        <table class="data-table">
                            <tbody id="vehicles-by-type"></tbody>
                        </table>
                    </figure>
                </div>
            </section>
        </div>

        <div class="dashboard-tab-panel" id="admin-approvals-panel" role="tabpanel"
             aria-labelledby="admin-approvals-tab" tabindex="0" hidden>
            <section class="dashboard-panel" aria-labelledby="staff-approvals-heading">
                <h3 class="section-heading" id="staff-approvals-heading">Acessos pendentes (staff)</h3>
                <p class="section-description">Novos membros do staff só entram após a sua aprovação.</p>
                <div class="form-alert" id="staff-approvals-alert" role="status" aria-live="polite"></div>
                <div class="data-table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr><th scope="col">Nome</th><th scope="col">Email</th><th scope="col">Pedido</th><th scope="col">Ações</th></tr>
                        </thead>
                        <tbody id="staff-approvals-list"></tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="dashboard-tab-panel" id="admin-pricing-panel" role="tabpanel"
             aria-labelledby="admin-pricing-tab" tabindex="0" hidden>
            <section class="dashboard-panel" aria-labelledby="pricing-heading">
                <h3 class="section-heading" id="pricing-heading">Preçário</h3>
                <p class="section-description">Preço = taxa base + km × preço/km + máx(peso real, volume × 200) × preço/kg. Aplica-se a novas encomendas.</p>
                <form class="dashboard-form" id="pricing-form" novalidate>
                    <div class="form-alert" role="alert" aria-live="polite"></div>
                    <div class="field">
                        <label for="pricing-base">Taxa base (€) <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="pricing-base" name="base_fee" type="number" min="0" step="0.01" required>
                    </div>
                    <div class="field">
                        <label for="pricing-km">Preço por km (€) <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="pricing-km" name="rate_km" type="number" min="0" step="0.01" required>
                    </div>
                    <div class="field">
                        <label for="pricing-kg">Preço por kg (€) <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="pricing-kg" name="rate_kg" type="number" min="0" step="0.01" required>
                    </div>
                    <p class="section-description" id="pricing-updated"></p>
                    <button class="primary-button" type="submit">Guardar preçário</button>
                </form>
            </section>
        </div>

        <div class="dashboard-tab-panel" id="admin-csv-panel" role="tabpanel"
             aria-labelledby="admin-csv-tab" tabindex="0" hidden>
            <section class="dashboard-panel" aria-labelledby="csv-heading">
                <h3 class="section-heading" id="csv-heading">Importar e exportar dados do sistema</h3>
                <section class="csv-operation" aria-labelledby="csv-export-heading">
                    <h4 class="form-heading" id="csv-export-heading">Exportar dados</h4>
                    <p class="section-description">Cada botão descarrega um ficheiro CSV com todos os registos desse tipo guardados no sistema. Por exemplo, “Veículos” exporta a lista de todos os veículos registados e não removidos — não um veículo específico.</p>
                    <div class="admin-panel-actions">
                        <a class="secondary-button" href="api/index.php/csv/export?entity=users">Utilizadores</a>
                        <a class="secondary-button" href="api/index.php/csv/export?entity=staff">Staff</a>
                        <a class="secondary-button" href="api/index.php/csv/export?entity=vehicles">Veículos</a>
                        <a class="secondary-button" href="api/index.php/csv/export?entity=orders">Encomendas</a>
                    </div>
                </section>
                <section class="csv-operation" aria-labelledby="csv-import-heading">
                    <h4 class="form-heading" id="csv-import-heading">Importar dados</h4>
                    <p class="section-description">Carregue registos em lote através de um ficheiro CSV. A importação acrescenta registos; não altera os já existentes. O ficheiro deve ter cabeçalho e usar “;” como separador. Exemplos em <code>database/csv-examples</code>.</p>
                    <form class="dashboard-form" id="csv-import-form" novalidate>
                        <div class="form-alert" role="alert" aria-live="polite"></div>
                        <div class="field">
                            <label for="csv-entity">Tipo de dados <span class="required-mark" aria-hidden="true">*</span></label>
                            <select id="csv-entity" name="entity" required>
                                <option value="users">Utilizadores</option>
                                <option value="staff">Staff</option>
                                <option value="vehicles">Veículos</option>
                                <option value="orders">Encomendas</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="csv-file">Ficheiro CSV <span class="required-mark" aria-hidden="true">*</span></label>
                            <input id="csv-file" name="file" type="file" accept=".csv,text/csv" required>
                        </div>
                        <button class="primary-button" type="submit">Importar</button>
                    </form>
                </section>
            </section>
        </div>

        <div class="dashboard-tab-panel" id="admin-profile-panel" role="tabpanel"
             aria-labelledby="admin-profile-tab" tabindex="0" hidden>
            <section class="dashboard-panel" aria-labelledby="profile-heading">
                <h3 class="section-heading" id="profile-heading">Os meus dados pessoais</h3>
            <form class="dashboard-form profile-form" data-profile-form data-profile-role="admin" novalidate>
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
        </div>
    </main>

    <footer class="site-footer">
        <p>&copy; 2026 PandaExpress · Entregas com espírito de Natal</p>
    </footer>
    <script src="js/api.js?v=8"></script>
    <script src="js/profile.js?v=12"></script>
    <script src="js/admin.js?v=9"></script>
</body>
</html>
