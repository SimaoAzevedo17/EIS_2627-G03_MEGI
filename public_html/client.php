<?php
// Presentation tier: only logged-in clients can open this page.
require __DIR__ . '/../app/bootstrap.php';
$user = Auth::requirePageRole('client');
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Submeta e acompanhe encomendas na PandaExpress.">
    <title>Área de Cliente | PandaExpress</title>
    <link rel="stylesheet" href="style.css?v=13">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="index.html" aria-label="PandaExpress, página inicial">
            <img src="logo.svg" alt="">
            <span><strong>PandaExpress</strong><small>ENTREGAS · LOGÍSTICA</small></span>
        </a>
        <nav class="site-nav" aria-label="Navegação principal">
            <a href="index.html">Início</a>
            <a href="client.php" aria-current="page">Área de Cliente</a>
            <a href="team.html">Equipa</a>
            <a href="#" data-logout>Sair</a>
        </nav>
    </header>

    <main class="page-main">
        <div class="intro">
            <h2>Área de Cliente</h2>
            <p>Olá, <?= htmlspecialchars($user['name']) ?>. Crie uma encomenda com um ou mais produtos, veja o preço e pague online.</p>
        </div>

        <div class="dashboard-tabs" role="tablist" aria-label="Secções da área de cliente">
            <button class="dashboard-tab" id="client-profile-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="client-profile-panel" tabindex="-1">Dados pessoais</button>
            <button class="dashboard-tab" id="client-order-tab" type="button" role="tab"
                    aria-selected="true" aria-controls="client-order-panel">Nova encomenda</button>
            <button class="dashboard-tab" id="client-orders-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="client-orders-panel" tabindex="-1">Encomendas</button>
        </div>

        <section class="dashboard-panel dashboard-tab-panel" id="client-profile-panel" role="tabpanel"
                 aria-labelledby="client-profile-tab" tabindex="0" hidden>
            <h3 class="section-heading" id="profile-heading">Os meus dados pessoais</h3>
            <p class="section-description">Consulte os seus dados e selecione Alterar para os editar.</p>
            <form class="dashboard-form profile-form" data-profile-form data-profile-role="client" novalidate>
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

        <div class="dashboard-tab-panel" id="client-order-panel" role="tabpanel"
             aria-labelledby="client-order-tab" tabindex="0">
        <section class="dashboard-panel" aria-labelledby="submission-heading">
            <h3 class="section-heading" id="submission-heading">Criar uma encomenda</h3>
            <p class="section-description">Cada encomenda pode conter vários produtos. As coordenadas devem estar dentro dos limites GPS.</p>
            <form id="order-form" novalidate>
                <div class="form-alert" id="order-alert" role="alert" aria-live="polite"></div>
                <fieldset class="product-fieldset">
                    <legend>Produtos da encomenda</legend>
                    <div id="product-list"></div>
                    <button class="secondary-button" id="add-product" type="button">Adicionar produto</button>
                </fieldset>
                <div class="form-grid">
                    <div class="field">
                        <label for="origin-lat">Latitude de origem <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="origin-lat" name="origin_lat" type="text" inputmode="decimal" required
                               placeholder="Ex.: 41.1778" aria-describedby="origin-lat-error">
                        <p class="field-error" id="origin-lat-error"></p>
                    </div>
                    <div class="field">
                        <label for="origin-long">Longitude de origem <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="origin-long" name="origin_long" type="text" inputmode="decimal" required
                               placeholder="Ex.: -8.5980" aria-describedby="origin-long-error">
                        <p class="field-error" id="origin-long-error"></p>
                    </div>
                    <div class="field">
                        <label for="dest-lat">Latitude de destino <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="dest-lat" name="dest_lat" type="text" inputmode="decimal" required
                               placeholder="Ex.: 41.15" aria-describedby="dest-lat-error">
                        <p class="field-error" id="dest-lat-error"></p>
                    </div>
                    <div class="field">
                        <label for="dest-long">Longitude de destino <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="dest-long" name="dest_long" type="text" inputmode="decimal" required
                               placeholder="Ex.: -8.61" aria-describedby="dest-long-error">
                        <p class="field-error" id="dest-long-error"></p>
                    </div>
                    <div class="field field-full">
                        <button class="primary-button" type="submit">Calcular preço</button>
                    </div>
                </div>
            </form>
            <div class="quote-box" id="quote-box" hidden aria-live="polite">
                <h4 class="form-heading">Preço da encomenda</h4>
                <dl id="quote-details"></dl>
                <div class="approval-actions">
                    <button class="primary-button" id="confirm-order" type="button">Criar encomenda e pagar</button>
                    <button class="secondary-button" id="edit-order" type="button">Alterar dados</button>
                </div>
            </div>
        </section>

        <section class="map-section" aria-labelledby="map-heading">
            <h3 class="section-heading" id="map-heading">Mapa de origem e destino</h3>
            <p class="section-description">Clique no mapa para escolher a origem (O, verde) e depois o destino (D, vermelho), ou escreva as coordenadas. O trajeto por estrada é calculado pelo OSRM.</p>
            <div class="map-container" id="order-map" role="region" aria-label="Mapa OpenStreetMap da rota da encomenda"></div>
        </section>
        </div>

        <div class="dashboard-tab-panel" id="client-orders-panel" role="tabpanel"
             aria-labelledby="client-orders-tab" tabindex="0" hidden>
        <section class="courier-section" aria-labelledby="active-orders-heading">
            <h3 class="section-heading" id="active-orders-heading">Encomendas ativas</h3>
            <div class="form-alert" id="orders-alert" role="alert" aria-live="polite"></div>
            <p class="section-description">Pague as encomendas pendentes, acompanhe o estado e regularize retenções (RTO).</p>
            <div class="order-list" id="active-orders" aria-live="polite">
                <p>A carregar encomendas…</p>
            </div>
        </section>

        <section class="courier-section" aria-labelledby="history-heading">
            <h3 class="section-heading" id="history-heading">Histórico de encomendas</h3>
            <p class="section-description">Encomendas concluídas, devolvidas ou canceladas. Carregue em "Ver detalhes" para ver os produtos, as datas, o estafeta e o comprovativo de entrega.</p>
            <div class="table-wrapper">
                <table class="orders-table">
                    <thead>
                        <tr><th scope="col">Encomenda</th><th scope="col">Produtos</th><th scope="col">Data</th><th scope="col">Preço</th><th scope="col">Estado</th><th scope="col">Detalhes</th></tr>
                    </thead>
                    <tbody id="history-body"></tbody>
                </table>
            </div>
        </section>
        </div>
    </main>

    <footer class="site-footer">
        <p>&copy; 2026 PandaExpress · Entregas com espírito de Natal</p>
    </footer>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="js/api.js?v=8"></script>
    <script src="js/map.js?v=8"></script>
    <script src="js/profile.js?v=12"></script>
    <script src="js/client.js?v=8"></script>
</body>
</html>
