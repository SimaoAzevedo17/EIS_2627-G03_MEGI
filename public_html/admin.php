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

        <div class="dashboard-grid">
            <section class="dashboard-panel dashboard-panel-wide" aria-labelledby="kpi-heading">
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

            <section class="dashboard-panel" aria-labelledby="csv-heading">
                <h3 class="section-heading" id="csv-heading">Importar / exportar CSV</h3>
                <p class="section-description">Ficheiros separados por ";" com a primeira linha de cabeçalho. Exemplos em <code>database/csv-examples</code>.</p>
                <h4 class="form-heading">Exportar</h4>
                <div class="admin-panel-actions">
                    <a class="secondary-button" href="api/index.php/csv/export?entity=users">Utilizadores</a>
                    <a class="secondary-button" href="api/index.php/csv/export?entity=staff">Staff</a>
                    <a class="secondary-button" href="api/index.php/csv/export?entity=vehicles">Veículos</a>
                    <a class="secondary-button" href="api/index.php/csv/export?entity=orders">Encomendas</a>
                </div>
                <h4 class="form-heading">Importar</h4>
                <form class="dashboard-form" id="csv-import-form" novalidate>
                    <div class="form-alert" role="alert" aria-live="polite"></div>
                    <div class="field">
                        <label for="csv-entity">Dados <span class="required-mark" aria-hidden="true">*</span></label>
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
    <script src="js/admin.js?v=8"></script>
</body>
</html>
