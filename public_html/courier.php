<?php
// Presentation tier: only logged-in couriers can open this page.
require __DIR__ . '/../app/bootstrap.php';
$user = Auth::requirePageRole('courier');
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Painel de estafeta PandaExpress para gerir entregas, rotas e provas de entrega.">
    <title>Painel do Estafeta | PandaExpress</title>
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
            <a href="courier.php" aria-current="page">Painel do Estafeta</a>
            <a href="team.html">Equipa</a>
            <a href="#" data-logout>Sair</a>
        </nav>
    </header>

    <main class="page-main">
        <div class="intro">
            <h2>Painel do Estafeta</h2>
            <p>Olá, <?= htmlspecialchars($user['name']) ?>. Responda às propostas, junte encomendas numa rota e registe as entregas.</p>
        </div>

        <div class="courier-tabs" role="tablist" aria-label="Secções do painel do estafeta">
            <button class="courier-tab" id="courier-profile-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="courier-profile-panel" tabindex="-1">Dados pessoais</button>
            <button class="courier-tab" id="courier-vehicles-tab" type="button" role="tab"
                    aria-selected="false" aria-controls="courier-vehicles-panel" tabindex="-1">Veículos</button>
            <button class="courier-tab" id="courier-orders-tab" type="button" role="tab"
                    aria-selected="true" aria-controls="courier-orders-panel">Encomendas</button>
        </div>

        <section class="dashboard-panel courier-tab-panel" id="courier-profile-panel" role="tabpanel"
                 aria-labelledby="courier-profile-tab" tabindex="0" hidden>
            <h3 class="section-heading" id="profile-heading">Os meus dados pessoais</h3>
            <p class="section-description">Consulte os seus dados e selecione Alterar para os editar.</p>
            <form class="dashboard-form profile-form" data-profile-form data-profile-role="courier" novalidate>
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
                    <div class="field">
                        <label for="profile-cc-number">N.º do Cartão de Cidadão <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="profile-cc-number" name="citizen_card_number" type="text" maxlength="20"
                               placeholder="12345678 9 ZZ1" autocomplete="off" required readonly
                               aria-describedby="profile-cc-number-error">
                        <p class="field-error" id="profile-cc-number-error"></p>
                    </div>
                    <div class="field">
                        <label for="profile-cc-expiry">Validade do Cartão de Cidadão <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="profile-cc-expiry" name="citizen_card_expiry" type="date" required readonly
                               aria-describedby="profile-cc-expiry-error">
                        <p class="field-error" id="profile-cc-expiry-error"></p>
                    </div>
                    <div class="field">
                        <label for="profile-driving-license">N.º da carta de condução <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="profile-driving-license" name="driving_license_number" type="text" maxlength="20"
                               placeholder="P-1234567 8" autocomplete="off" required readonly
                               aria-describedby="profile-driving-license-error">
                        <p class="field-error" id="profile-driving-license-error"></p>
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

        <section class="dashboard-panel courier-tab-panel" id="courier-vehicles-panel" role="tabpanel"
                 aria-labelledby="courier-vehicles-tab" tabindex="0" hidden>
            <h3 class="section-heading" id="vehicle-management-heading">Gestão dos meus veículos</h3>
            <p class="section-description">Novos veículos e novos documentos ficam pendentes até serem verificados pelo staff. A capacidade depende do tipo de veículo. Documentos em PDF ou imagem, até 2 MB.</p>

            <h4 class="form-heading">Veículos registados</h4>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr><th scope="col">Matrícula</th><th scope="col">Veículo</th><th scope="col">Capacidade (kg / m³)</th><th scope="col">Seguro</th><th scope="col">Inspeção</th><th scope="col">Estado</th><th scope="col">Ações</th></tr>
                    </thead>
                    <tbody id="courier-vehicles-list"></tbody>
                </table>
            </div>

            <h4 class="form-heading">Adicionar veículo</h4>
            <form class="dashboard-form" id="new-vehicle-form" novalidate>
                <div class="form-alert" role="alert" aria-live="polite"></div>
                <div class="form-grid">
                    <div class="field">
                        <label for="new-vehicle-plate">Matrícula <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="new-vehicle-plate" name="license_plate" type="text" autocomplete="off" maxlength="20" required>
                    </div>
                    <div class="field">
                        <label for="new-vehicle-type">Tipo <span class="required-mark" aria-hidden="true">*</span></label>
                        <select id="new-vehicle-type" name="vehicle_type_id" data-vehicle-types required></select>
                    </div>
                    <div class="field field-full">
                        <label for="new-vehicle-model">Marca e modelo <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="new-vehicle-model" name="model" type="text" maxlength="80" required>
                    </div>
                    <div class="field">
                        <label for="new-vehicle-insurance-date">Validade do seguro <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="new-vehicle-insurance-date" name="insurance_expiry_date" type="date" required>
                    </div>
                    <div class="field">
                        <label for="new-vehicle-inspection-date">Validade da inspeção <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="new-vehicle-inspection-date" name="inspection_expiry_date" type="date" required>
                    </div>
                    <div class="field">
                        <label for="new-vehicle-insurance">Documento do seguro <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="new-vehicle-insurance" name="insurance_doc" type="file" accept="application/pdf,image/*" required>
                    </div>
                    <div class="field">
                        <label for="new-vehicle-inspection">Documento de inspeção <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="new-vehicle-inspection" name="inspection_doc" type="file" accept="application/pdf,image/*" required>
                    </div>
                    <div class="field field-full">
                        <button class="primary-button" type="submit">Enviar veículo para aprovação</button>
                    </div>
                </div>
            </form>

            <h4 class="form-heading">Atualizar seguro / inspeção</h4>
            <form class="dashboard-form" id="documents-update-form" novalidate>
                <div class="form-alert" role="alert" aria-live="polite"></div>
                <div class="form-grid">
                    <div class="field field-full">
                        <label for="documents-vehicle">Veículo <span class="required-mark" aria-hidden="true">*</span></label>
                        <select id="documents-vehicle" name="vehicle_id" required></select>
                    </div>
                    <div class="field">
                        <label for="documents-insurance-date">Validade do seguro <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="documents-insurance-date" name="insurance_expiry_date" type="date" required>
                    </div>
                    <div class="field">
                        <label for="documents-inspection-date">Validade da inspeção <span class="required-mark" aria-hidden="true">*</span></label>
                        <input id="documents-inspection-date" name="inspection_expiry_date" type="date" required>
                    </div>
                    <div class="field">
                        <label for="documents-insurance">Novo documento do seguro</label>
                        <input id="documents-insurance" name="insurance_doc" type="file" accept="application/pdf,image/*">
                    </div>
                    <div class="field">
                        <label for="documents-inspection">Novo documento de inspeção</label>
                        <input id="documents-inspection" name="inspection_doc" type="file" accept="application/pdf,image/*">
                    </div>
                    <div class="field field-full">
                        <button class="primary-button" type="submit">Enviar documentos para aprovação</button>
                    </div>
                </div>
            </form>
        </section>

        <div class="courier-tab-panel courier-orders-panel" id="courier-orders-panel" role="tabpanel"
             aria-labelledby="courier-orders-tab" tabindex="0">
        <div class="form-alert" id="courier-order-alert" role="status" aria-live="polite"></div>

        <section class="courier-section offer-card" id="offer-section" aria-labelledby="offer-heading" hidden>
            <h3 class="section-heading" id="offer-heading">Nova proposta de entrega</h3>
            <p class="section-description">É o estafeta mais próximo da recolha. Responda antes de o tempo acabar.</p>
            <p class="offer-countdown" id="offer-countdown" aria-live="off"></p>
            <div id="offer-details"></div>
            <div class="inline-form">
                <div class="field">
                    <label for="offer-vehicle">Veículo</label>
                    <select id="offer-vehicle" data-usable-vehicles></select>
                </div>
                <button class="primary-button" id="offer-accept" type="button">Aceitar</button>
                <button class="secondary-button" id="offer-decline" type="button">Recusar</button>
            </div>
        </section>

        <section class="courier-section" aria-labelledby="route-heading">
            <h3 class="section-heading" id="route-heading">A minha rota ativa</h3>
            <p class="section-description" id="route-summary">Sem rota ativa.</p>
            <div class="order-list" id="route-orders" aria-live="polite"></div>
        </section>

        <section class="courier-section" aria-labelledby="courier-map-heading">
            <h3 class="section-heading" id="courier-map-heading">Mapa da rota</h3>
            <p class="section-description" id="route-map-info">Paragens numeradas pela ordem sugerida (verde = recolha, vermelho = entrega, laranja = devolução à origem). Trajeto por estrada calculado pelo OSRM.</p>
            <div class="map-container" id="courier-map" role="region" aria-label="Mapa OpenStreetMap da rota do estafeta"></div>
        </section>

        <section class="courier-section" id="epod-section" aria-labelledby="epod-heading" hidden>
            <h3 class="section-heading" id="epod-heading">Comprovativo da encomenda <span id="delivery-proof-order"></span></h3>
            <p class="section-description">Para concluir esta encomenda, submeta uma assinatura digital ou uma fotografia da entrega.</p>
            <label class="field label" for="signature-canvas">Assinatura digital (opcional se anexar foto)</label>
            <canvas class="signature-canvas" id="signature-canvas" width="700" height="220"
                    tabindex="0" aria-label="Área para desenhar a assinatura">
                O seu navegador não suporta a área de assinatura.
            </canvas>
            <div class="epod-actions">
                <button class="secondary-button" id="clear-signature" type="button">Limpar assinatura</button>
            </div>
            <label class="photo-upload" for="delivery-photo">
                Fotografia da entrega (opcional se existir assinatura)
                <input id="delivery-photo" name="photo" type="file" accept="image/*">
            </label>
            <p class="signature-status" id="epod-feedback" role="status" aria-live="polite"></p>
            <button class="primary-button" id="submit-epod" type="button">Submeter prova e concluir</button>
        </section>

        <section class="courier-section" aria-labelledby="available-orders-heading">
            <h3 class="section-heading" id="available-orders-heading">Encomendas disponíveis (pagas)</h3>
            <p class="section-description">Selecione uma ou mais encomendas para as juntar à sua rota. O sistema confirma que o peso e o volume totais cabem no veículo.</p>
            <div class="inline-form">
                <div class="field">
                    <label for="pool-vehicle">Veículo da rota</label>
                    <select id="pool-vehicle" data-usable-vehicles></select>
                    <p class="field-hint" id="pool-vehicle-recommendation" role="status" aria-live="polite" hidden></p>
                </div>
                <button class="primary-button" id="pool-submit" type="button">Juntar selecionadas à rota</button>
            </div>
            <div class="capacity-meters" id="pool-capacity-meters" aria-label="Capacidade estimada da rota">
                <div class="capacity-meter" id="pool-weight-meter" data-state="normal">
                    <div class="capacity-meter-heading">
                        <span id="pool-weight-heading">Peso</span>
                        <span id="pool-weight-label">—</span>
                    </div>
                    <progress class="capacity-progress" id="pool-weight-progress" max="100" value="0"
                              aria-labelledby="pool-weight-heading"></progress>
                </div>
                <div class="capacity-meter" id="pool-volume-meter" data-state="normal">
                    <div class="capacity-meter-heading">
                        <span id="pool-volume-heading">Volume</span>
                        <span id="pool-volume-label">—</span>
                    </div>
                    <progress class="capacity-progress" id="pool-volume-progress" max="100" value="0"
                              aria-labelledby="pool-volume-heading"></progress>
                </div>
            </div>
            <p class="section-description" id="pool-total" role="status" aria-live="polite"></p>
            <div class="order-list" id="courier-available-orders" aria-live="polite"></div>
        </section>

        <section class="courier-section" aria-labelledby="completed-heading">
            <h3 class="section-heading" id="completed-heading">Encomendas concluídas</h3>
            <div class="table-wrapper">
                <table class="orders-table">
                    <thead><tr><th scope="col">Encomenda</th><th scope="col">Destino</th><th scope="col">Data</th><th scope="col">Estado</th></tr></thead>
                    <tbody id="completed-orders-body"></tbody>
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
    <script src="js/courier.js?v=10"></script>
</body>
</html>
