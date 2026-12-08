<?php
// Разместить на сайте Битрикса: /api/export.php (UTF-8 без BOM).
// Публичное чтение: инфоблок 63 — сырьё, 64 — страны экспорта.

$exportBufferLevel = ob_get_level();
ob_start();

$sendExportJson = static function ($payload, $status = 200) use ($exportBufferLevel) {
    // Убираем случайный вывод пролога/обработчиков, чтобы ответ содержал только JSON.
    while (ob_get_level() > $exportBufferLevel) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        if (class_exists('\\Bitrix\\Main\\Web\\Json')) {
            echo \Bitrix\Main\Web\Json::encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }
    exit;
};

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        $sendExportJson(['error' => 'method_not_allowed'], 405);
    }

    foreach (['NO_KEEP_STATISTIC', 'NO_AGENT_STATISTIC', 'NO_AGENT_CHECK', 'PUBLIC_AJAX_MODE'] as $constant) {
        if (!defined($constant)) {
            define($constant, true);
        }
    }

    $prolog = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/bitrix/modules/main/include/prolog_before.php';
    if (!is_file($prolog)) {
        throw new \RuntimeException('Не найден пролог Битрикса');
    }
    require_once $prolog;

    if (!\Bitrix\Main\Loader::includeModule('iblock')) {
        throw new \RuntimeException('Не удалось подключить модуль iblock');
    }

    $productsIblockId = 63;
    $countriesIblockId = 64;

    foreach ([$productsIblockId, $countriesIblockId] as $iblockId) {
        $iblock = \CIBlock::GetByID($iblockId)->Fetch();
        if (!$iblock || $iblock['ACTIVE'] !== 'Y') {
            throw new \RuntimeException('Инфоблок не найден или неактивен: ' . $iblockId);
        }
    }

    $getProperty = static function ($iblockId, $code) {
        $result = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code, 'ACTIVE' => 'Y']);
        $matches = [];
        while ($property = $result->Fetch()) {
            if ($property['CODE'] === $code) {
                $matches[] = $property;
            }
        }
        if (count($matches) !== 1) {
            throw new \RuntimeException('Нужно одно активное свойство ' . $code . ' в инфоблоке ' . $iblockId);
        }
        return $matches[0];
    };

    $colorProperty = $getProperty($productsIblockId, 'COLOR');
    $productsProperty = $getProperty($countriesIblockId, 'PRODUCTS');
    if ($colorProperty['PROPERTY_TYPE'] !== 'S' || $colorProperty['MULTIPLE'] !== 'N') {
        throw new \RuntimeException('COLOR должно быть одиночной строкой');
    }
    if ($productsProperty['PROPERTY_TYPE'] !== 'E' || $productsProperty['MULTIPLE'] !== 'Y'
        || (int) $productsProperty['LINK_IBLOCK_ID'] !== $productsIblockId) {
        throw new \RuntimeException('PRODUCTS должно быть множественной привязкой к инфоблоку ' . $productsIblockId);
    }

    $loadElements = static function ($iblockId, $propertyCode) {
        $filter = [
            'IBLOCK_ID' => $iblockId,
            'ACTIVE' => 'Y',
            'ACTIVE_DATE' => 'Y',
            'CHECK_PERMISSIONS' => 'Y',
            'MIN_PERMISSION' => 'R',
        ];
        $result = \CIBlockElement::GetList(
            ['SORT' => 'ASC', 'ID' => 'ASC'],
            $filter,
            false,
            false,
            ['ID', 'IBLOCK_ID', 'CODE', 'NAME', 'SORT']
        );
        $elements = [];
        $values = [];
        while ($element = $result->Fetch()) {
            $id = (int) $element['ID'];
            $elements[$id] = $element;
            $values[$id] = [];
        }
        if ($elements) {
            // Пакетное чтение свойств вместо отдельного запроса для каждой страны.
            \CIBlockElement::GetPropertyValuesArray(
                $values,
                $iblockId,
                ['ID' => array_keys($elements)],
                ['CODE' => [$propertyCode]],
                ['GET_RAW_DATA' => 'Y']
            );
        }
        return [$elements, $values];
    };

    list($productElements, $productValues) = $loadElements($productsIblockId, 'COLOR');
    $products = [];
    $productCodesById = [];
    $seenProductCodes = [];
    foreach ($productElements as $id => $element) {
        $code = trim((string) $element['CODE']);
        $name = trim((string) $element['NAME']);
        $color = trim((string) ($productValues[$id]['COLOR']['VALUE'] ?? ''));
        if (!preg_match('/^[a-z][a-z0-9_-]*$/D', $code) || $name === '' || !preg_match('/^#[0-9a-f]{6}$/iD', $color)) {
            throw new \RuntimeException('Некорректные CODE, NAME или COLOR у сырья ID ' . $id);
        }
        if (isset($seenProductCodes[$code])) {
            throw new \RuntimeException('Повторяющийся код сырья: ' . $code);
        }
        $seenProductCodes[$code] = true;
        $productCodesById[$id] = $code;
        $products[] = ['code' => $code, 'name' => $name, 'color' => $color, 'sort' => (int) $element['SORT']];
    }

    list($countryElements, $countryValues) = $loadElements($countriesIblockId, 'PRODUCTS');
    $countries = [];
    $seenCountryCodes = [];
    foreach ($countryElements as $id => $element) {
        $code = strtoupper(trim((string) $element['CODE']));
        $name = trim((string) $element['NAME']);
        if (!preg_match('/^[A-Z]{2}$/D', $code) || $name === '') {
            throw new \RuntimeException('Некорректные CODE или NAME у страны ID ' . $id);
        }
        if (isset($seenCountryCodes[$code])) {
            throw new \RuntimeException('Повторяющийся код страны: ' . $code);
        }
        $seenCountryCodes[$code] = true;
        $linkedIds = (array) ($countryValues[$id]['PRODUCTS']['VALUE'] ?? []);
        $selectedIds = array_fill_keys(array_map('intval', $linkedIds), true);
        $codes = [];
        // Порядок меток соответствует SORT сырья. Неактивные/удалённые связи исключаются.
        foreach ($productCodesById as $productId => $productCode) {
            if (isset($selectedIds[$productId])) {
                $codes[] = $productCode;
            }
        }
        $countries[] = ['code' => $code, 'name' => $name, 'products' => $codes];
    }

    $sendExportJson(['products' => $products, 'countries' => $countries]);
} catch (\Throwable $error) {
    error_log('[export-map API] ' . $error->getMessage());
    $sendExportJson(['error' => 'export_data_unavailable', 'message' => 'Не удалось загрузить данные карты'], 500);
}
