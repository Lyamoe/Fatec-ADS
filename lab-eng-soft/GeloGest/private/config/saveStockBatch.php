<?php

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

function getStockFormOptions(mysqli $conn, int $companyId): array
{
    $flavors = [];
    $stmtFlavors = $conn->prepare("SELECT id, flavor_name FROM flavors WHERE company_id = ? ORDER BY flavor_name ASC");
    $stmtFlavors->bind_param('i', $companyId);
    $stmtFlavors->execute();
    $resFlavors = $stmtFlavors->get_result();
    while ($row = $resFlavors->fetch_assoc()) {
        $flavors[] = [
            'id' => (int) $row['id'],
            'name' => $row['flavor_name'],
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
            'weight' => (int) $row['tare_weight_grams'],
        ];
    }

    return [
        'flavors' => $flavors,
        'containers' => $containers,
    ];
}

function handleStockBatchSave(mysqli $conn, int $companyId, int $userId): void
{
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