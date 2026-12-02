<?php
require_once __DIR__ . '/../../private/config/generalCallings.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_name']) || !isset($_SESSION['company_id'])) {
    header("Location: login.php");
    exit();
}

$companyId = (int) $_SESSION['company_id'];
$selectedFlavorId = isset($_GET['flavor_id']) && $_GET['flavor_id'] !== ''
    ? (int) $_GET['flavor_id']
    : null;

// Default values so markup always renders cleanly even before wiring queries
$soldYesterdayGrams = 0;
$topFlavorsWeek = [];
$topFlavorsMonth = [];
$flavorOptions = [];
$selectedFlavorStats = null;
$stockForecasts = [];

if (isset($conn) && $conn instanceof mysqli) {
    $conn->set_charset('utf8mb4');

    // Load flavor list for the 2-month average expenditure filter
    $stmtFlavorList = $conn->prepare("
        SELECT id, flavor_name
        FROM flavors
        WHERE company_id = ?
        ORDER BY flavor_name ASC
    ");
    if ($stmtFlavorList) {
        $stmtFlavorList->bind_param('i', $companyId);
        $stmtFlavorList->execute();
        $resFlavorList = $stmtFlavorList->get_result();
        while ($row = $resFlavorList->fetch_assoc()) {
            $flavorOptions[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['flavor_name'],
            ];
        }
        $stmtFlavorList->close();
    }

    if ($selectedFlavorId === null && !empty($flavorOptions)) {
        $selectedFlavorId = (int) $flavorOptions[0]['id'];
    }

    // 1. Sold yesterday (grams)
    $sqlYesterday = "
        WITH ranked_logs AS (
            SELECT
                dsl.id,
                dsl.stock_item_id,
                dsl.log_date,
                dsl.new_status,
                dsl.net_weight_grams,
                LAG(dsl.net_weight_grams) OVER (
                    PARTITION BY dsl.stock_item_id
                    ORDER BY dsl.log_date ASC, dsl.created_at ASC, dsl.id ASC
                ) AS prev_net_weight_grams
            FROM daily_stock_logs dsl
            JOIN stock_items si ON si.id = dsl.stock_item_id
            WHERE si.company_id = ?
        )
        SELECT
            COALESCE(SUM(GREATEST(prev_net_weight_grams - net_weight_grams, 0)), 0) AS sold_yesterday_grams
        FROM ranked_logs
        WHERE log_date = CURDATE() - INTERVAL 1 DAY
          AND prev_net_weight_grams IS NOT NULL
          AND new_status <> 'discarded'
    ";
    $stmtYesterday = $conn->prepare($sqlYesterday);
    if ($stmtYesterday) {
        $stmtYesterday->bind_param('i', $companyId);
        $stmtYesterday->execute();
        $rowYesterday = $stmtYesterday->get_result()->fetch_assoc();
        $soldYesterdayGrams = (int) ($rowYesterday['sold_yesterday_grams'] ?? 0);
        $stmtYesterday->close();
    }

    // 2. Top 5 flavours of the week (last 7 days)
    $sqlTopWeek = "
        WITH item_movements AS (
            SELECT
                si.flavor_id,
                dsl.log_date,
                dsl.new_status,
                GREATEST(
                    COALESCE(
                        LAG(dsl.net_weight_grams) OVER (
                            PARTITION BY dsl.stock_item_id
                            ORDER BY dsl.log_date ASC, dsl.created_at ASC, dsl.id ASC
                        ) - dsl.net_weight_grams,
                        0
                    ),
                    0
                ) AS grams_used
            FROM daily_stock_logs dsl
            JOIN stock_items si ON si.id = dsl.stock_item_id
            WHERE si.company_id = ?
        )
        SELECT
            f.id AS flavor_id,
            f.flavor_name,
            SUM(im.grams_used) AS total_sold_grams
        FROM item_movements im
        JOIN flavors f ON f.id = im.flavor_id
        WHERE im.log_date >= CURDATE() - INTERVAL 7 DAY
          AND im.new_status <> 'discarded'
        GROUP BY f.id, f.flavor_name
        HAVING total_sold_grams > 0
        ORDER BY total_sold_grams DESC
        LIMIT 5
    ";
    $stmtTopWeek = $conn->prepare($sqlTopWeek);
    if ($stmtTopWeek) {
        $stmtTopWeek->bind_param('i', $companyId);
        $stmtTopWeek->execute();
        $resTopWeek = $stmtTopWeek->get_result();
        while ($row = $resTopWeek->fetch_assoc()) {
            $topFlavorsWeek[] = $row;
        }
        $stmtTopWeek->close();
    }

    // 3. Top 5 flavours of the month
    $sqlTopMonth = "
        WITH item_movements AS (
            SELECT
                si.flavor_id,
                dsl.log_date,
                dsl.new_status,
                GREATEST(
                    COALESCE(
                        LAG(dsl.net_weight_grams) OVER (
                            PARTITION BY dsl.stock_item_id
                            ORDER BY dsl.log_date ASC, dsl.created_at ASC, dsl.id ASC
                        ) - dsl.net_weight_grams,
                        0
                    ),
                    0
                ) AS grams_used
            FROM daily_stock_logs dsl
            JOIN stock_items si ON si.id = dsl.stock_item_id
            WHERE si.company_id = ?
        )
        SELECT
            f.id AS flavor_id,
            f.flavor_name,
            SUM(im.grams_used) AS total_sold_grams
        FROM item_movements im
        JOIN flavors f ON f.id = im.flavor_id
        WHERE im.log_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
          AND im.log_date <= CURDATE()
          AND im.new_status <> 'discarded'
        GROUP BY f.id, f.flavor_name
        HAVING total_sold_grams > 0
        ORDER BY total_sold_grams DESC
        LIMIT 5
    ";
    $stmtTopMonth = $conn->prepare($sqlTopMonth);
    if ($stmtTopMonth) {
        $stmtTopMonth->bind_param('i', $companyId);
        $stmtTopMonth->execute();
        $resTopMonth = $stmtTopMonth->get_result();
        while ($row = $resTopMonth->fetch_assoc()) {
            $topFlavorsMonth[] = $row;
        }
        $stmtTopMonth->close();
    }

    // 4. Average daily expenditure for selected flavour (past 2 months)
    if ($selectedFlavorId !== null) {
        $sqlFlavorAvg = "
            WITH item_movements AS (
                SELECT
                    si.flavor_id,
                    dsl.log_date,
                    dsl.new_status,
                    GREATEST(
                        COALESCE(
                            LAG(dsl.net_weight_grams) OVER (
                                PARTITION BY dsl.stock_item_id
                                ORDER BY dsl.log_date ASC, dsl.created_at ASC, dsl.id ASC
                            ) - dsl.net_weight_grams,
                            0
                        ),
                        0
                    ) AS grams_used
                FROM daily_stock_logs dsl
                JOIN stock_items si ON si.id = dsl.stock_item_id
                WHERE si.company_id = ?
                  AND si.flavor_id = ?
            )
            SELECT
                f.id AS flavor_id,
                f.flavor_name,
                COALESCE(SUM(CASE WHEN im.log_date >= CURDATE() - INTERVAL 2 MONTH AND im.new_status <> 'discarded' THEN im.grams_used ELSE 0 END), 0) AS total_grams_2m,
                ROUND(
                    COALESCE(SUM(CASE WHEN im.log_date >= CURDATE() - INTERVAL 2 MONTH AND im.new_status <> 'discarded' THEN im.grams_used ELSE 0 END), 0)
                    / NULLIF(DATEDIFF(CURDATE(), CURDATE() - INTERVAL 2 MONTH), 0),
                    2
                ) AS avg_daily_grams
            FROM flavors f
            LEFT JOIN item_movements im ON im.flavor_id = f.id
            WHERE f.id = ?
              AND f.company_id = ?
            GROUP BY f.id, f.flavor_name
        ";
        $stmtFlavorAvg = $conn->prepare($sqlFlavorAvg);
        if ($stmtFlavorAvg) {
            $stmtFlavorAvg->bind_param('iiii', $companyId, $selectedFlavorId, $selectedFlavorId, $companyId);
            $stmtFlavorAvg->execute();
            $selectedFlavorStats = $stmtFlavorAvg->get_result()->fetch_assoc();
            $stmtFlavorAvg->close();
        }
    }

    // 5. Estimated end date per flavour (sum of all active items of the same flavour)
    $sqlForecast = "
        WITH item_movements AS (
            SELECT
                si.id AS stock_item_id,
                si.flavor_id,
                dsl.log_date,
                dsl.new_status,
                GREATEST(
                    COALESCE(
                        LAG(dsl.net_weight_grams) OVER (
                            PARTITION BY dsl.stock_item_id
                            ORDER BY dsl.log_date ASC, dsl.created_at ASC, dsl.id ASC
                        ) - dsl.net_weight_grams,
                        0
                    ),
                    0
                ) AS grams_used
            FROM daily_stock_logs dsl
            JOIN stock_items si ON si.id = dsl.stock_item_id
            WHERE si.company_id = ?
        ),
        flavor_daily_rate AS (
            SELECT
                flavor_id,
                COALESCE(SUM(CASE WHEN log_date >= CURDATE() - INTERVAL 2 MONTH AND new_status <> 'discarded' THEN grams_used ELSE 0 END), 0)
                / NULLIF(DATEDIFF(CURDATE(), CURDATE() - INTERVAL 2 MONTH), 0) AS avg_daily_grams
            FROM item_movements
            GROUP BY flavor_id
        ),
        active_flavor_stock AS (
            SELECT
                si.flavor_id,
                COUNT(*) AS active_items_count,
                SUM(si.current_net_weight_grams) AS total_net_weight_grams
            FROM stock_items si
            WHERE si.company_id = ?
              AND si.status IN ('in_stock', 'display')
              AND si.current_net_weight_grams > 0
            GROUP BY si.flavor_id
        )
        SELECT
            f.id AS flavor_id,
            f.flavor_name,
            afs.active_items_count,
            afs.total_net_weight_grams,
            ROUND(COALESCE(fdr.avg_daily_grams, 0), 2) AS flavor_avg_daily_grams,
            CASE
                WHEN COALESCE(fdr.avg_daily_grams, 0) <= 0 THEN NULL
                ELSE CEIL(afs.total_net_weight_grams / fdr.avg_daily_grams)
            END AS estimated_days_left,
            CASE
                WHEN COALESCE(fdr.avg_daily_grams, 0) <= 0 THEN NULL
                ELSE DATE_ADD(CURDATE(), INTERVAL CEIL(afs.total_net_weight_grams / fdr.avg_daily_grams) DAY)
            END AS estimated_end_date
        FROM active_flavor_stock afs
        JOIN flavors f ON f.id = afs.flavor_id
        LEFT JOIN flavor_daily_rate fdr ON fdr.flavor_id = afs.flavor_id
        ORDER BY estimated_end_date ASC, f.flavor_name ASC
    ";
    $stmtForecast = $conn->prepare($sqlForecast);
    if ($stmtForecast) {
        $stmtForecast->bind_param('ii', $companyId, $companyId);
        $stmtForecast->execute();
        $resForecast = $stmtForecast->get_result();
        while ($row = $resForecast->fetch_assoc()) {
            $stockForecasts[] = $row;
        }
        $stmtForecast->close();
    }
}

function formatWeightGrams(float|int $grams, int $decimals = 0): string
{
    return number_format($grams, $decimals, ',', '.') . ' g';
}

function formatDatePtBr(?string $isoDate): string
{
    if (empty($isoDate)) {
        return 'Sem previsão';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $isoDate);
    return $dt ? $dt->format('d/m/Y') : htmlspecialchars($isoDate, ENT_QUOTES, 'UTF-8');
}

$pageTitle = "Dashboard | GeloGest";
$metaDescription = "Confira as métricas e informações mais recentes sobre o estoque da sua empresa.";
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <!-- //* Core SEO Meta Tags -->
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>" />
    <meta name="robots" content="index, follow" />
    <link rel="canonical" href="https://gelogest.infinityfreeapp.com" />

    <!-- //* Open Graph (Facebook / WhatsApp / LinkedIn preview) -->
    <meta property="og:type" content="website" />
    <meta property="og:title" content="<?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>" />
    <meta property="og:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>" />
    <meta property="og:image" content="https://gelogest.infinityfreeapp.com/img/og-preview.png" />
    <!-- // todo: update to actual picture -->

    <!-- //* Assets -->
    <link rel="icon" type="image/png" sizes="32x32" href="img/siteIcon.png" />
    <!-- // todo: update to actual picture -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Condensed:ital,wght@0,100;0,400;0,700;1,400&family=Lilita+One&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
        integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>public/styles/css/dashboard.css" />
</head>

<body class="body">
    <?php require_once BASE_PATH . 'public/pages/includes/header.php'; ?>

    <main class="main">
        <div id="dashboard-feedback" class="feedback-msg is-hidden" role="alert"></div>

        <!-- Top Summary Row: Sold Yesterday + 2-Month Flavour Average -->
        <section class="dashboard-overview" aria-label="Resumo e média diária por sabor">
            <article class="metric-card metric-card--highlight">
                <div class="metric-card__header">
                    <h2 class="metric-card__title">Vendido ontem</h2>
                    <i class="fa-solid fa-scale-balanced metric-card__icon" aria-hidden="true"></i>
                </div>
                <p class="metric-card__value" id="sold-yesterday-value">
                    <?= htmlspecialchars(formatWeightGrams($soldYesterdayGrams), ENT_QUOTES, 'UTF-8') ?>
                </p>
                <p class="metric-card__meta">
                    Diferença entre o peso líquido anterior e o peso líquido de ontem
                </p>
            </article>

            <article class="metric-card metric-card--filter">
                <div class="metric-card__header">
                    <h2 class="metric-card__title">Gasto diário médio (2 meses)</h2>
                    <i class="fa-solid fa-chart-line metric-card__icon" aria-hidden="true"></i>
                </div>

                <form class="flavor-filter" method="get" action="">
                    <label class="flavor-filter__label" for="flavor-average-select">Sabor</label>
                    <div class="flavor-filter__controls">
                        <select class="flavor-filter__select" id="flavor-average-select" name="flavor_id">
                            <?php if (!empty($flavorOptions)): ?>
                                <?php foreach ($flavorOptions as $flavor): ?>
                                    <option value="<?= (int) $flavor['id'] ?>"
                                        <?= ((int) $flavor['id'] === $selectedFlavorId) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($flavor['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">Nenhum sabor cadastrado</option>
                            <?php endif; ?>
                        </select>
                        <button class="flavor-filter__btn" type="submit">Consultar</button>
                    </div>
                </form>

                <?php if ($selectedFlavorStats): ?>
                    <div class="flavor-summary">
                        <p class="flavor-summary__value" id="flavor-avg-daily-value">
                            <?= htmlspecialchars(formatWeightGrams((float) ($selectedFlavorStats['avg_daily_grams'] ?? 0), 2), ENT_QUOTES, 'UTF-8') ?>
                            <span class="flavor-summary__unit">/ dia</span>
                        </p>
                        <p class="flavor-summary__meta">
                            Sabor:
                            <strong class="flavor-summary__name">
                                <?= htmlspecialchars((string) $selectedFlavorStats['flavor_name'], ENT_QUOTES, 'UTF-8') ?>
                            </strong>
                            &middot; Total nos últimos 2 meses:
                            <strong>
                                <?= htmlspecialchars(formatWeightGrams((int) ($selectedFlavorStats['total_grams_2m'] ?? 0)), ENT_QUOTES, 'UTF-8') ?>
                            </strong>
                        </p>
                    </div>
                <?php else: ?>
                    <p class="flavor-summary__empty">
                        Selecione um sabor para visualizar a média diária dos últimos 2 meses.
                    </p>
                <?php endif; ?>
            </article>
        </section>

        <!-- Best Seller Flavours: Top 5 Week & Top 5 Month -->
        <section class="rankings-grid" aria-label="Sabores mais vendidos">
            <article class="ranking-card">
                <div class="ranking-card__header">
                    <h2 class="ranking-card__title">Top 5 sabores da semana</h2>
                    <span class="ranking-card__badge ranking-card__badge--week">Últimos 7 dias</span>
                </div>

                <div class="staging-table-wrapper ranking-card__table-wrapper">
                    <table class="staging-table ranking-table" id="top-flavors-week-table">
                        <thead class="staging-table__head ranking-table__head">
                            <tr class="staging-table__row ranking-table__row">
                                <th class="staging-table__th ranking-table__th">#</th>
                                <th class="staging-table__th ranking-table__th">Sabor</th>
                                <th class="staging-table__th ranking-table__th">Total vendido</th>
                            </tr>
                        </thead>
                        <tbody class="staging-table__body ranking-table__body" id="top-flavors-week-tbody">
                            <?php if (!empty($topFlavorsWeek)): ?>
                                <?php foreach ($topFlavorsWeek as $index => $row): ?>
                                    <tr class="staging-table__row ranking-table__row">
                                        <td class="staging-table__td ranking-table__td ranking-table__td--rank">
                                            <?= $index + 1 ?>
                                        </td>
                                        <td class="staging-table__td ranking-table__td ranking-table__td--flavor">
                                            <?= htmlspecialchars((string) $row['flavor_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td class="staging-table__td ranking-table__td ranking-table__td--total">
                                            <strong>
                                                <?= htmlspecialchars(formatWeightGrams((int) $row['total_sold_grams']), ENT_QUOTES, 'UTF-8') ?>
                                            </strong>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="staging-table__row ranking-table__row--empty">
                                    <td class="staging-table__td ranking-table__td" colspan="3">
                                        Nenhuma movimentação de venda registrada na semana.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="ranking-card">
                <div class="ranking-card__header">
                    <h2 class="ranking-card__title">Top 5 sabores do mês</h2>
                    <span class="ranking-card__badge ranking-card__badge--month">Mês atual</span>
                </div>

                <div class="staging-table-wrapper ranking-card__table-wrapper">
                    <table class="staging-table ranking-table" id="top-flavors-month-table">
                        <thead class="staging-table__head ranking-table__head">
                            <tr class="staging-table__row ranking-table__row">
                                <th class="staging-table__th ranking-table__th">#</th>
                                <th class="staging-table__th ranking-table__th">Sabor</th>
                                <th class="staging-table__th ranking-table__th">Total vendido</th>
                            </tr>
                        </thead>
                        <tbody class="staging-table__body ranking-table__body" id="top-flavors-month-tbody">
                            <?php if (!empty($topFlavorsMonth)): ?>
                                <?php foreach ($topFlavorsMonth as $index => $row): ?>
                                    <tr class="staging-table__row ranking-table__row">
                                        <td class="staging-table__td ranking-table__td ranking-table__td--rank">
                                            <?= $index + 1 ?>
                                        </td>
                                        <td class="staging-table__td ranking-table__td ranking-table__td--flavor">
                                            <?= htmlspecialchars((string) $row['flavor_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td class="staging-table__td ranking-table__td ranking-table__td--total">
                                            <strong>
                                                <?= htmlspecialchars(formatWeightGrams((int) $row['total_sold_grams']), ENT_QUOTES, 'UTF-8') ?>
                                            </strong>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="staging-table__row ranking-table__row--empty">
                                    <td class="staging-table__td ranking-table__td" colspan="3">
                                        Nenhuma movimentação de venda registrada neste mês.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        </section>

        <!-- Estimated End Date per Flavour (All Active Items Combined) -->
        <section class="forecast-section" aria-label="Previsão de término por sabor">
            <div class="forecast-section__header">
                <h2 class="forecast-section__title">Previsão de término por sabor</h2>
                <p class="forecast-section__desc">
                    Estimativa somando todos os itens ativos do mesmo sabor e dividindo pela média diária dos últimos 2 meses
                </p>
            </div>

            <div class="staging-table-wrapper forecast-section__table-wrapper">
                <table class="staging-table forecast-table" id="stock-forecast-table">
                    <thead class="staging-table__head forecast-table__head">
                        <tr class="staging-table__row forecast-table__row">
                            <th class="staging-table__th forecast-table__th">Sabor</th>
                            <th class="staging-table__th forecast-table__th">Itens ativos</th>
                            <th class="staging-table__th forecast-table__th">Peso líquido total</th>
                            <th class="staging-table__th forecast-table__th">Média diária (2m)</th>
                            <th class="staging-table__th forecast-table__th">Dias restantes</th>
                            <th class="staging-table__th forecast-table__th">Término estimado</th>
                        </tr>
                    </thead>
                    <tbody class="staging-table__body forecast-table__body" id="stock-forecast-tbody">
                        <?php if (!empty($stockForecasts)): ?>
                            <?php foreach ($stockForecasts as $item): ?>
                                <?php
                                $daysLeft = isset($item['estimated_days_left']) && $item['estimated_days_left'] !== null
                                    ? (int) $item['estimated_days_left']
                                    : null;
                                $urgencyModifier = 'forecast-table__row--neutral';
                                if ($daysLeft !== null) {
                                    if ($daysLeft <= 3) {
                                        $urgencyModifier = 'forecast-table__row--critical';
                                    } elseif ($daysLeft <= 7) {
                                        $urgencyModifier = 'forecast-table__row--warning';
                                    } else {
                                        $urgencyModifier = 'forecast-table__row--healthy';
                                    }
                                }
                                $activeCount = (int) ($item['active_items_count'] ?? 0);
                                ?>
                                <tr class="staging-table__row forecast-table__row <?= $urgencyModifier ?>">
                                    <td class="staging-table__td forecast-table__td forecast-table__td--flavor">
                                        <?= htmlspecialchars((string) $item['flavor_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td class="staging-table__td forecast-table__td forecast-table__td--count">
                                        <?= $activeCount ?> <?= $activeCount === 1 ? 'item' : 'itens' ?>
                                    </td>
                                    <td class="staging-table__td forecast-table__td">
                                        <strong>
                                            <?= htmlspecialchars(formatWeightGrams((int) ($item['total_net_weight_grams'] ?? 0)), ENT_QUOTES, 'UTF-8') ?>
                                        </strong>
                                    </td>
                                    <td class="staging-table__td forecast-table__td">
                                        <?= htmlspecialchars(formatWeightGrams((float) ($item['flavor_avg_daily_grams'] ?? 0), 2), ENT_QUOTES, 'UTF-8') ?>/dia
                                    </td>
                                    <td class="staging-table__td forecast-table__td forecast-table__td--days">
                                        <?php if ($daysLeft !== null): ?>
                                            <span class="forecast-badge forecast-badge--days">
                                                <?= $daysLeft ?> <?= $daysLeft === 1 ? 'dia' : 'dias' ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="forecast-badge forecast-badge--unknown">Sem histórico</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="staging-table__td forecast-table__td forecast-table__td--date">
                                        <strong>
                                            <?= htmlspecialchars(formatDatePtBr($item['estimated_end_date'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                                        </strong>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr class="staging-table__row forecast-table__row--empty">
                                <td class="staging-table__td forecast-table__td" colspan="6">
                                    Nenhum sabor com itens ativos em estoque e peso líquido disponível.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <?php require_once BASE_PATH . 'public/pages/includes/footer.php'; ?>
</body>

</html>
```[cite: 12]