<?php
ob_start();
require_once __DIR__ . '/../../private/config/generalCallings.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isPostRequest = ($_SERVER['REQUEST_METHOD'] === 'POST');

function sendJsonResponse(array $data, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

// Authentication & Session Guard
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

// =========================================================================
// HANDLE AJAX BATCH SAVE (POST JSON)
// =========================================================================
if ($isPostRequest) {
    $payload = json_decode(file_get_contents('php://input'), true);
    $items = $payload['items'] ?? null;

    if (!is_array($items) || count($items) === 0) {
        sendJsonResponse(['success' => false, 'message' => 'Nenhum item enviado para salvar.'], 400);
    }

    $conn->begin_transaction();

    try {
        // Prepared statements
        $stmtFindFlavorById = $conn->prepare("SELECT id FROM flavors WHERE id = ? AND company_id = ?");
        $stmtFindFlavorByName = $conn->prepare("SELECT id FROM flavors WHERE company_id = ? AND LOWER(TRIM(flavor_name)) = LOWER(TRIM(?)) LIMIT 1");
        $stmtInsertFlavor = $conn->prepare("INSERT INTO flavors (company_id, flavor_name) VALUES (?, ?)");

        $stmtFindContainerById = $conn->prepare("SELECT id, tare_weight_grams FROM containers WHERE id = ? AND company_id = ?");
        $stmtFindContainerByName = $conn->prepare("SELECT id, tare_weight_grams FROM containers WHERE company_id = ? AND LOWER(TRIM(container_name)) = LOWER(TRIM(?)) LIMIT 1");
        $stmtInsertContainer = $conn->prepare("INSERT INTO containers (company_id, container_name, container_code, tare_weight_grams) VALUES (?, ?, ?, ?)");

        $stmtInsertStock = $conn->prepare("
            INSERT INTO stock_items (
                company_id, flavor_id, container_id, arrival_date, best_before_date,
                status, current_gross_weight_grams, current_net_weight_grams
            ) VALUES (?, ?, ?, ?, ?, 'in_stock', ?, ?)
        ");

        $stmtInsertLog = $conn->prepare("
            INSERT INTO daily_stock_logs (
                stock_item_id, user_id, log_date, previous_status, new_status,
                gross_weight_grams, net_weight_grams
            ) VALUES (?, ?, ?, NULL, 'in_stock', ?, ?)
        ");

        foreach ($items as $index => $item) {
            $rowNum = $index + 1;
            $flavorId = !empty($item['flavor_id']) ? (int) $item['flavor_id'] : null;
            $flavorName = trim((string) ($item['flavor_name'] ?? ''));
            $containerId = !empty($item['container_id']) ? (int) $item['container_id'] : null;
            $containerName = trim((string) ($item['container_name'] ?? ''));
            $containerCode = trim((string) ($item['container_code'] ?? ''));
            $tareWeight = (int) ($item['tare_weight_grams'] ?? 0);
            $grossWeight = (int) ($item['gross_weight_grams'] ?? 0);
            $arrivalDate = trim((string) ($item['arrival_date'] ?? ''));

            // Validate arrival date
            $dtArrival = DateTime::createFromFormat('Y-m-d', $arrivalDate);
            if (!$dtArrival || $dtArrival->format('Y-m-d') !== $arrivalDate) {
                throw new Exception("Linha {$rowNum}: Data de chegada inválida.");
            }
            $bestBeforeDate = (clone $dtArrival)->modify('+30 days')->format('Y-m-d');

            // 1. Resolve or create Flavor
            if ($flavorId !== null) {
                $stmtFindFlavorById->bind_param('ii', $flavorId, $companyId);
                $stmtFindFlavorById->execute();
                $res = $stmtFindFlavorById->get_result()->fetch_assoc();
                if (!$res) {
                    throw new Exception("Linha {$rowNum}: Sabor selecionado não encontrado.");
                }
            } else {
                if ($flavorName === '') {
                    throw new Exception("Linha {$rowNum}: Nome do sabor é obrigatório.");
                }
                $stmtFindFlavorByName->bind_param('is', $companyId, $flavorName);
                $stmtFindFlavorByName->execute();
                $existingFlavor = $stmtFindFlavorByName->get_result()->fetch_assoc();

                if ($existingFlavor) {
                    $flavorId = (int) $existingFlavor['id'];
                } else {
                    $stmtInsertFlavor->bind_param('is', $companyId, $flavorName);
                    $stmtInsertFlavor->execute();
                    $flavorId = (int) $conn->insert_id;
                }
            }

            // 2. Resolve or create Container
            if ($containerId !== null) {
                $stmtFindContainerById->bind_param('ii', $containerId, $companyId);
                $stmtFindContainerById->execute();
                $res = $stmtFindContainerById->get_result()->fetch_assoc();
                if (!$res) {
                    throw new Exception("Linha {$rowNum}: Recipiente selecionado não encontrado.");
                }
                $tareWeight = (int) $res['tare_weight_grams'];
            } else {
                if ($containerName === '') {
                    throw new Exception("Linha {$rowNum}: Nome do recipiente é obrigatório.");
                }
                if ($containerCode === '') {
                    throw new Exception("Linha {$rowNum}: Código do novo recipiente é obrigatório.");
                }
                if ($tareWeight <= 0) {
                    throw new Exception("Linha {$rowNum}: O peso (tara) do novo recipiente deve ser maior que zero.");
                }

                $stmtFindContainerByName->bind_param('is', $companyId, $containerName);
                $stmtFindContainerByName->execute();
                $existingContainer = $stmtFindContainerByName->get_result()->fetch_assoc();

                if ($existingContainer) {
                    $containerId = (int) $existingContainer['id'];
                    $tareWeight = (int) $existingContainer['tare_weight_grams'];
                } else {
                    $codeParam = mb_substr($containerCode, 0, 10);
                    $stmtInsertContainer->bind_param('issi', $companyId, $containerName, $codeParam, $tareWeight);
                    try {
                        $stmtInsertContainer->execute();
                    } catch (mysqli_sql_exception $sqlEx) {
                        if ($sqlEx->getCode() === 1062) {
                            throw new Exception("Linha {$rowNum}: Já existe um recipiente com o código '{$codeParam}'.");
                        }
                        throw $sqlEx;
                    }
                    $containerId = (int) $conn->insert_id;
                }
            }

            // 3. Validate weights
            $netWeight = $grossWeight - $tareWeight;
            if ($grossWeight <= 0 || $netWeight <= 0) {
                throw new Exception("Linha {$rowNum}: O peso bruto ({$grossWeight}g) deve ser maior que a tara do recipiente ({$tareWeight}g).");
            }

            // 4. Insert into stock_items
            $stmtInsertStock->bind_param(
                'iiissii',
                $companyId,
                $flavorId,
                $containerId,
                $arrivalDate,
                $bestBeforeDate,
                $grossWeight,
                $netWeight
            );
            $stmtInsertStock->execute();
            $stockItemId = (int) $conn->insert_id;

            // 5. Record initial entry in daily_stock_logs
            $stmtInsertLog->bind_param(
                'iisii',
                $stockItemId,
                $userId,
                $arrivalDate,
                $grossWeight,
                $netWeight
            );
            $stmtInsertLog->execute();
        }

        $conn->commit();
        sendJsonResponse([
            'success' => true,
            'message' => count($items) . ' unidade(s) adicionada(s) ao estoque com sucesso!'
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        sendJsonResponse([
            'success' => false,
            'message' => $e->getMessage()
        ], 400);
    }
}

// =========================================================================
// FETCH FLAVORS & CONTAINERS FOR THIS COMPANY (GET)
// =========================================================================
$flavors = [];
$stmtFlavors = $conn->prepare("SELECT id, flavor_name FROM flavors WHERE company_id = ? ORDER BY flavor_name ASC");
$stmtFlavors->bind_param('i', $companyId);
$stmtFlavors->execute();
$resFlavors = $stmtFlavors->get_result();
while ($row = $resFlavors->fetch_assoc()) {
    $flavors[] = [
        'id' => (int) $row['id'],
        'name' => $row['flavor_name']
    ];
}

$containers = [];
$stmtContainers = $conn->prepare("SELECT id, container_name, container_code, tare_weight_grams FROM containers WHERE company_id = ? ORDER BY container_name ASC");
$stmtContainers->bind_param('i', $companyId);
$stmtContainers->execute();
$resContainers = $stmtContainers->get_result();
while ($row = $resContainers->fetch_assoc()) {
    $containers[] = [
        'id' => (int) $row['id'],
        'name' => $row['container_name'],
        'code' => $row['container_code'],
        'weight' => (int) $row['tare_weight_grams']
    ];
}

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

    <main class="main">
        <div class="hero">
            <h2 class="hero__title">Chegada de novo estoque</h2>
            <p class="hero__desc">Adicione novas unidades de produtos ao estoque da sua empresa</p>
        </div>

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

            <!-- Send staged data to the database -->
            <button class="staging-section__save-btn" type="button" id="btn-save-all">Salvar informações</button>
        </section>
    </main>

    <?php require_once BASE_PATH . 'public/pages/includes/footer.php'; ?>

    <script>
        const existingFlavors = <?= json_encode($flavors, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
        const existingContainers = <?= json_encode($containers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

        let stagedItems = [];
        let editingIndex = null;

        const form = document.getElementById('stock-entry-form');
        const feedbackBox = document.getElementById('feedback-box');

        const flavorInput = document.getElementById('flavour-search');
        const flavorIdInput = document.getElementById('flavor-id');
        const isNewFlavorInput = document.getElementById('is-new-flavor');
        const flavorDropdown = document.getElementById('flavour-dropdown');

        const containerInput = document.getElementById('container-search');
        const containerIdInput = document.getElementById('container-id');
        const isNewContainerInput = document.getElementById('is-new-container');
        const containerDropdown = document.getElementById('container-dropdown');
        const containerCodeGroup = document.getElementById('new-container-code-group');
        const containerCodeInput = document.getElementById('container-code');
        const containerWeightInput = document.getElementById('container-weight');

        const arrivalDateInput = document.getElementById('arrival-date');
        const bestBeforeInput = document.getElementById('best-before-date');
        const grossWeightInput = document.getElementById('gross-weight');
        const netWeightInput = document.getElementById('net-weight');

        const btnAddItem = document.getElementById('btn-add-item');
        const btnCancelEdit = document.getElementById('btn-cancel-edit');
        const stagingSection = document.getElementById('staging-section');
        const stagingCount = document.getElementById('staging-count');
        const stagingTbody = document.getElementById('staging-tbody');
        const btnSaveAll = document.getElementById('btn-save-all');

        function normalizeText(str) {
            return str
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .trim();
        }

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function showFeedback(message, type = 'error') {
            feedbackBox.textContent = message;
            feedbackBox.className = `feedback-msg feedback-msg--${type}`;
        }

        function clearFeedback() {
            feedbackBox.textContent = '';
            feedbackBox.className = 'feedback-msg is-hidden';
        }

        function addDaysToDate(dateStr, days) {
            if (!dateStr) return '';
            const [year, month, day] = dateStr.split('-').map(Number);
            const date = new Date(Date.UTC(year, month - 1, day));
            date.setUTCDate(date.getUTCDate() + days);
            return date.toISOString().split('T')[0];
        }

        function formatDateBR(dateStr) {
            if (!dateStr) return '';
            const [y, m, d] = dateStr.split('-');
            return `${d}/${m}/${y}`;
        }

        function updateBestBefore() {
            bestBeforeInput.value = addDaysToDate(arrivalDateInput.value, 30);
        }

        function updateNetWeight() {
            const gross = parseInt(grossWeightInput.value, 10);
            const tare = parseInt(containerWeightInput.value, 10);
            if (!isNaN(gross) && !isNaN(tare)) {
                netWeightInput.value = gross - tare;
            } else {
                netWeightInput.value = '';
            }
        }

        function setupSearchableSelect({
            inputEl,
            dropdownEl,
            getItems,
            createLabelPrefix,
            formatOptionLabel,
            onSelectExisting,
            onSelectNew,
            onClearSelection
        }) {
            function renderOptions() {
                const rawQuery = inputEl.value.trim();
                const normQuery = normalizeText(rawQuery);
                const items = getItems();

                const matches = items.filter(item =>
                    normalizeText(formatOptionLabel(item)).includes(normQuery)
                );

                dropdownEl.innerHTML = '';

                matches.forEach(item => {
                    const li = document.createElement('li');
                    li.className = 'searchable-select__option';
                    li.textContent = formatOptionLabel(item);
                    li.addEventListener('mousedown', (e) => {
                        e.preventDefault();
                        inputEl.value = item.name;
                        dropdownEl.classList.remove('is-open');
                        onSelectExisting(item);
                    });
                    dropdownEl.appendChild(li);
                });

                const exactMatch = items.some(item => normalizeText(item.name) === normQuery);
                if (rawQuery.length > 0 && !exactMatch) {
                    const createLi = document.createElement('li');
                    createLi.className = 'searchable-select__option searchable-select__option--create';
                    createLi.innerHTML = `<i class="fa-solid fa-plus"></i> ${escapeHtml(createLabelPrefix)}: "${escapeHtml(rawQuery)}"`;
                    createLi.addEventListener('mousedown', (e) => {
                        e.preventDefault();
                        inputEl.value = rawQuery;
                        dropdownEl.classList.remove('is-open');
                        onSelectNew(rawQuery);
                    });
                    dropdownEl.appendChild(createLi);
                }

                if (dropdownEl.children.length > 0) {
                    dropdownEl.classList.add('is-open');
                } else {
                    dropdownEl.classList.remove('is-open');
                }
            }

            inputEl.addEventListener('focus', renderOptions);

            inputEl.addEventListener('input', () => {
                onClearSelection();
                renderOptions();
            });

            inputEl.addEventListener('blur', () => {
                const rawQuery = inputEl.value.trim();
                const normQuery = normalizeText(rawQuery);
                const items = getItems();
                const exactItem = items.find(item => normalizeText(item.name) === normQuery);

                if (exactItem) {
                    inputEl.value = exactItem.name;
                    onSelectExisting(exactItem);
                } else if (rawQuery.length > 0) {
                    onSelectNew(rawQuery);
                }
                dropdownEl.classList.remove('is-open');
            });
        }

        function getAllAvailableFlavors() {
            const map = new Map();
            existingFlavors.forEach(f => map.set(normalizeText(f.name), f));
            stagedItems.forEach(item => {
                if (item.is_new_flavor && !map.has(normalizeText(item.flavor_name))) {
                    map.set(normalizeText(item.flavor_name), {
                        id: null,
                        name: item.flavor_name,
                        isStagedNew: true
                    });
                }
            });
            return Array.from(map.values());
        }

        function getAllAvailableContainers() {
            const map = new Map();
            existingContainers.forEach(c => map.set(normalizeText(c.name), c));
            stagedItems.forEach(item => {
                if (item.is_new_container && !map.has(normalizeText(item.container_name))) {
                    map.set(normalizeText(item.container_name), {
                        id: null,
                        name: item.container_name,
                        code: item.container_code,
                        weight: item.tare_weight_grams,
                        isStagedNew: true
                    });
                }
            });
            return Array.from(map.values());
        }

        setupSearchableSelect({
            inputEl: flavorInput,
            dropdownEl: flavorDropdown,
            getItems: getAllAvailableFlavors,
            createLabelPrefix: 'Adicionar novo sabor',
            formatOptionLabel: (item) => item.isStagedNew ? `${item.name} (novo no lote)` : item.name,
            onSelectExisting: (item) => {
                flavorIdInput.value = item.id ?? '';
                isNewFlavorInput.value = item.id ? '0' : '1';
            },
            onSelectNew: () => {
                flavorIdInput.value = '';
                isNewFlavorInput.value = '1';
            },
            onClearSelection: () => {
                flavorIdInput.value = '';
                isNewFlavorInput.value = '0';
            }
        });

        setupSearchableSelect({
            inputEl: containerInput,
            dropdownEl: containerDropdown,
            getItems: getAllAvailableContainers,
            createLabelPrefix: 'Adicionar novo recipiente',
            formatOptionLabel: (item) => {
                const codePart = item.code ? ` [${item.code}]` : '';
                return `${item.name}${codePart} (${item.weight}g)`;
            },
            onSelectExisting: (item) => {
                containerIdInput.value = item.id ?? '';
                isNewContainerInput.value = item.id ? '0' : '1';
                containerWeightInput.value = item.weight;
                containerWeightInput.readOnly = true;
                containerCodeGroup.classList.add('is-hidden');
                containerCodeInput.required = false;
                containerCodeInput.value = item.code || '';
                updateNetWeight();
            },
            onSelectNew: () => {
                containerIdInput.value = '';
                isNewContainerInput.value = '1';
                containerWeightInput.readOnly = false;
                if (!containerWeightInput.value) {
                    containerWeightInput.placeholder = 'Informe a tara em gramas';
                }
                containerCodeGroup.classList.remove('is-hidden');
                containerCodeInput.required = true;
                updateNetWeight();
            },
            onClearSelection: () => {
                containerIdInput.value = '';
                isNewContainerInput.value = '0';
                containerWeightInput.value = '';
                containerWeightInput.readOnly = true;
                containerCodeGroup.classList.add('is-hidden');
                containerCodeInput.required = false;
                containerCodeInput.value = '';
                updateNetWeight();
            }
        });

        arrivalDateInput.addEventListener('change', updateBestBefore);
        grossWeightInput.addEventListener('input', updateNetWeight);
        containerWeightInput.addEventListener('input', updateNetWeight);

        function resetFormFields() {
            const currentArrival = arrivalDateInput.value || '<?= $today ?>';
            form.reset();
            arrivalDateInput.value = currentArrival;
            updateBestBefore();

            flavorIdInput.value = '';
            isNewFlavorInput.value = '0';
            containerIdInput.value = '';
            isNewContainerInput.value = '0';
            containerWeightInput.readOnly = true;
            containerWeightInput.placeholder = 'Selecione um recipiente ou informe o peso';
            containerCodeGroup.classList.add('is-hidden');
            containerCodeInput.required = false;
            netWeightInput.value = '';

            editingIndex = null;
            btnAddItem.textContent = 'Adicionar gelato';
            btnCancelEdit.classList.add('is-hidden');
        }

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            clearFeedback();

            const flavorName = flavorInput.value.trim();
            const flavorId = flavorIdInput.value ? parseInt(flavorIdInput.value, 10) : null;
            const isNewFlavor = !flavorId;

            const containerName = containerInput.value.trim();
            const containerId = containerIdInput.value ? parseInt(containerIdInput.value, 10) : null;
            const isNewContainer = !containerId;
            const containerCode = containerCodeInput.value.trim();

            const tareWeight = parseInt(containerWeightInput.value, 10);
            const grossWeight = parseInt(grossWeightInput.value, 10);
            const arrivalDate = arrivalDateInput.value;
            const bestBeforeDate = addDaysToDate(arrivalDate, 30);

            if (!flavorName) {
                showFeedback('Por favor, selecione ou digite um sabor.');
                flavorInput.focus();
                return;
            }
            if (!containerName) {
                showFeedback('Por favor, selecione ou digite um recipiente.');
                containerInput.focus();
                return;
            }
            if (isNewContainer && !containerCode) {
                showFeedback('Informe o código do novo recipiente.');
                containerCodeInput.focus();
                return;
            }
            if (isNaN(tareWeight) || tareWeight <= 0) {
                showFeedback('Informe um peso válido (tara) maior que zero para o recipiente.');
                containerWeightInput.focus();
                return;
            }
            if (isNaN(grossWeight) || grossWeight <= tareWeight) {
                showFeedback(`O peso bruto deve ser maior que o peso do recipiente (${tareWeight}g).`);
                grossWeightInput.focus();
                return;
            }
            if (!arrivalDate) {
                showFeedback('Informe a data de chegada.');
                arrivalDateInput.focus();
                return;
            }

            const entry = {
                flavor_id: flavorId,
                flavor_name: flavorName,
                is_new_flavor: isNewFlavor,
                container_id: containerId,
                container_name: containerName,
                container_code: isNewContainer ? containerCode : '',
                is_new_container: isNewContainer,
                tare_weight_grams: tareWeight,
                gross_weight_grams: grossWeight,
                net_weight_grams: grossWeight - tareWeight,
                arrival_date: arrivalDate,
                best_before_date: bestBeforeDate
            };

            if (editingIndex !== null) {
                stagedItems[editingIndex] = entry;
            } else {
                stagedItems.push(entry);
            }

            renderStagingTable();
            resetFormFields();
        });

        btnCancelEdit.addEventListener('click', () => {
            clearFeedback();
            resetFormFields();
        });

        function renderStagingTable() {
            stagingCount.textContent = stagedItems.length;

            if (stagedItems.length === 0) {
                stagingSection.classList.add('is-hidden');
                stagingTbody.innerHTML = '';
                return;
            }

            stagingSection.classList.remove('is-hidden');
            stagingTbody.innerHTML = stagedItems.map((item, idx) => `
                <tr>
                    <td>
                        ${escapeHtml(item.flavor_name)}
                        ${item.is_new_flavor ? '<span class="badge-new">Novo</span>' : ''}
                    </td>
                    <td>
                        ${escapeHtml(item.container_name)}
                        ${item.is_new_container ? '<span class="badge-new">Novo</span>' : ''}
                    </td>
                    <td>${item.tare_weight_grams} g</td>
                    <td>${item.gross_weight_grams} g</td>
                    <td><strong>${item.net_weight_grams} g</strong></td>
                    <td>${formatDateBR(item.arrival_date)}</td>
                    <td>${formatDateBR(item.best_before_date)}</td>
                    <td>
                        <button type="button" onclick="editStagedItem(${idx})" title="Editar">
                            <i class="fa-solid fa-pen"></i> Editar
                        </button>
                        <button type="button" onclick="deleteStagedItem(${idx})" title="Excluir">
                            <i class="fa-solid fa-trash"></i> Excluir
                        </button>
                    </td>
                </tr>
            `).join('');
        }

        window.editStagedItem = function (index) {
            const item = stagedItems[index];
            if (!item) return;

            clearFeedback();
            editingIndex = index;

            flavorInput.value = item.flavor_name;
            flavorIdInput.value = item.flavor_id ?? '';
            isNewFlavorInput.value = item.is_new_flavor ? '1' : '0';

            containerInput.value = item.container_name;
            containerIdInput.value = item.container_id ?? '';
            isNewContainerInput.value = item.is_new_container ? '1' : '0';
            containerWeightInput.value = item.tare_weight_grams;

            if (item.is_new_container) {
                containerWeightInput.readOnly = false;
                containerCodeGroup.classList.remove('is-hidden');
                containerCodeInput.required = true;
                containerCodeInput.value = item.container_code || '';
            } else {
                containerWeightInput.readOnly = true;
                containerCodeGroup.classList.add('is-hidden');
                containerCodeInput.required = false;
                containerCodeInput.value = '';
            }

            arrivalDateInput.value = item.arrival_date;
            updateBestBefore();
            grossWeightInput.value = item.gross_weight_grams;
            updateNetWeight();

            btnAddItem.textContent = 'Atualizar item';
            btnCancelEdit.classList.remove('is-hidden');
            form.scrollIntoView({ behavior: 'smooth' });
        };

        window.deleteStagedItem = function (index) {
            if (editingIndex === index) {
                resetFormFields();
            } else if (editingIndex !== null && index < editingIndex) {
                editingIndex--;
            }
            stagedItems.splice(index, 1);
            renderStagingTable();
        };

        btnSaveAll.addEventListener('click', async () => {
            clearFeedback();

            if (stagedItems.length === 0) {
                showFeedback('Adicione pelo menos um gelato à tabela antes de salvar.');
                return;
            }

            btnSaveAll.disabled = true;
            btnSaveAll.textContent = 'Salvando...';

            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ items: stagedItems })
                });

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Erro ao salvar os dados.');
                }

                stagedItems = [];
                renderStagingTable();
                showFeedback(result.message, 'success');
                setTimeout(() => window.location.reload(), 1200);
            } catch (err) {
                showFeedback(err.message, 'error');
                btnSaveAll.disabled = false;
                btnSaveAll.textContent = 'Salvar informações';
            }
        });

        window.addEventListener('beforeunload', (e) => {
            if (stagedItems.length > 0) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    </script>
</body>

</html>