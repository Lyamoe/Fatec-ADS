<?php
ob_start();
require_once __DIR__ . '/../../private/config/generalCallings.php';
require_once BASE_PATH . 'private/config/saveStockBatch.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isPostRequest = ($_SERVER['REQUEST_METHOD'] === 'POST');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['company_id'])) {
    if ($isPostRequest) {
        sendJsonResponse(['success' => false, 'message' => 'Sessão expirada. Faça login novamente.'], 401);
    }
    header("Location: login.php");
    exit();
}

$companyId = (int) $_SESSION['company_id'];
$userId = (int) $_SESSION['user_id'];
$conn->set_charset('utf8mb4');

if ($isPostRequest) {
    handleStockBatchSave($conn, $companyId, $userId);
}

$stockOptions = getStockFormOptions($conn, $companyId);
$flavors = $stockOptions['flavors'];
$containers = $stockOptions['containers'];

// Set metadata
$pageTitle = "Chegada de novo estoque | GeloGest";
$metaDescription = "Adicione novas unidades de produtos ao estoque da sua empresa.";
$today = date('Y-m-d');
$defaultBestBefore = date('Y-m-d', strtotime('+30 days'));
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>" />
    <meta name="robots" content="index, follow" />
    <link rel="canonical" href="https://gelogest.infinityfreeapp.com" />

    <meta property="og:type" content="website" />
    <meta property="og:title" content="<?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>" />
    <meta property="og:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>" />
    <meta property="og:image" content="https://gelogest.infinityfreeapp.com/img/og-preview.png" />

    <link rel="icon" type="image/png" sizes="32x32" href="img/siteIcon.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Condensed:ital,wght@0,100;0,400;0,700;1,400&family=Lilita+One&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
        integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>public/styles/css/new-stock.css" />

    <style>

    </style>
</head>

<body class="body">
    <?php require_once BASE_PATH . 'public/pages/includes/header.php'; ?>

    <div class="hero">
        <h2 class="hero__title">Chegada de novo estoque</h2>
        <p class="hero__desc">Adicione novas unidades de produtos ao estoque da sua empresa</p>
    </div>

    <main id="new-stock-app" class="main"
        data-flavors="<?= htmlspecialchars(json_encode($flavors, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
        data-containers="<?= htmlspecialchars(json_encode($containers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
        <div id="feedback-box" class="feedback-msg is-hidden" role="alert"></div>

        <form id="stock-entry-form" class="stock-form" autocomplete="off">
            <!-- Searchable Flavour Combobox -->
            <div class="stock-form__group">
                <label class="stock-form__label" for="flavour-search">Sabor</label>
                <div class="searchable-select" id="flavour-combobox">
                    <input class="stock-form__input searchable-select__input" type="text" id="flavour-search"
                        placeholder="Digite ou selecione um sabor..." required />
                    <input type="hidden" name="flavor_id" id="flavor-id" />
                    <input type="hidden" name="is_new_flavor" id="is-new-flavor" value="0" />
                    <ul class="searchable-select__dropdown" id="flavour-dropdown"></ul>
                </div>
            </div>

            <!-- Searchable Container Combobox -->
            <div class="stock-form__group">
                <label class="stock-form__label" for="container-search">Recipiente / Cuba</label>
                <div class="searchable-select" id="container-combobox">
                    <input class="stock-form__input searchable-select__input" type="text" id="container-search"
                        placeholder="Digite ou selecione um recipiente..." required />
                    <input type="hidden" name="container_id" id="container-id" />
                    <input type="hidden" name="is_new_container" id="is-new-container" value="0" />
                    <ul class="searchable-select__dropdown" id="container-dropdown"></ul>
                </div>
            </div>

            <!-- Container Code (shown & required only when creating a new container) -->
            <div class="stock-form__group is-hidden" id="new-container-code-group">
                <label class="stock-form__label" for="container-code">Código do novo recipiente</label>
                <input class="stock-form__input" type="text" name="container-code" id="container-code" maxlength="10"
                    placeholder="Ex: g-r" />
            </div>

            <!-- Container Weight (Tare) -->
            <div class="stock-form__group">
                <label class="stock-form__label" for="container-weight">Peso do recipiente / Tara (g)</label>
                <input class="stock-form__input" type="number" name="container-weight" id="container-weight" min="1"
                    step="1" placeholder="Selecione um recipiente ou informe o peso" readonly required />
            </div>

            <!-- Arrival Date & Calculated Best Before (+30 days) -->
            <div class="stock-form__group">
                <label class="stock-form__label" for="arrival-date">Data de chegada</label>
                <input class="stock-form__input" type="date" name="arrival-date" id="arrival-date" value="<?= $today ?>"
                    required />
            </div>

            <div class="stock-form__group">
                <label class="stock-form__label" for="best-before-date">Validade (30 dias após chegada)</label>
                <input class="stock-form__input" type="date" name="best-before-date" id="best-before-date"
                    value="<?= $defaultBestBefore ?>" readonly />
            </div>

            <!-- Gross Weight & Calculated Net Weight -->
            <div class="stock-form__group">
                <label class="stock-form__label" for="gross-weight">Peso bruto (g)</label>
                <input class="stock-form__input" type="number" name="gross-weight" id="gross-weight" min="1" step="1"
                    placeholder="Peso total com recipiente" required />
            </div>

            <div class="stock-form__group">
                <label class="stock-form__label" for="net-weight">Peso líquido calculado (g)</label>
                <input class="stock-form__input" type="number" name="net-weight" id="net-weight" placeholder="0"
                    readonly />
            </div>

            <div class="stock-form__actions">
                <button class="stock-form__btn stock-form__btn--submit" type="submit" id="btn-add-item">Adicionar
                    gelato</button>
                <button class="stock-form__btn stock-form__btn--cancel is-hidden" type="button"
                    id="btn-cancel-edit">Cancelar edição</button>
            </div>
        </form>

        <!-- Staging Table -->
        <section id="staging-section" class="staging-section is-hidden">
            <h3 class="staging-section__title">Itens prontos para salvar (<span class="staging-section__count"
                    id="staging-count">0</span>)</h3>
            <div class="staging-table-wrapper">
                <table class="staging-table" id="staging-table">
                    <thead class="staging-table__head">
                        <tr class="staging-table__row">
                            <th class="staging-table__th">Sabor</th>
                            <th class="staging-table__th">Recipiente</th>
                            <th class="staging-table__th">Tara (g)</th>
                            <th class="staging-table__th">Peso Bruto (g)</th>
                            <th class="staging-table__th">Peso Líquido (g)</th>
                            <th class="staging-table__th">Chegada</th>
                            <th class="staging-table__th">Validade</th>
                            <th class="staging-table__th">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="staging-table__body" id="staging-tbody"></tbody>
                </table>
            </div>

            <!-- Send staged data to the database -->
            <button class="staging-section__save-btn" type="button" id="btn-save-all">Salvar informações</button>
        </section>
    </main>

    <?php require_once BASE_PATH . 'public/pages/includes/footer.php'; ?>

    <script src="<?= BASE_URL ?>public/js/newStock.js" defer></script>
</body>

</html>