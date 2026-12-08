<?php
// Для PHP-консоли Битрикса скопируйте код БЕЗ первой строки <?php.
// Создаёт элементы; существующие элементы с тем же CODE не изменяет.

(function () {
    global $DB;
    $transactionStarted = false;

    try {
        if (!\Bitrix\Main\Loader::includeModule('iblock')) {
            throw new \RuntimeException('Не удалось подключить модуль iblock');
        }

        $productsIblockId = 99;
        $countriesIblockId = 100;

        $products = [
            'malt' => ['Солод', '#E9AE16', 100],
            'hops' => ['Хмель', '#609D38', 200],
            'barley' => ['Ячмень', '#EE7C24', 300],
            'wheat' => ['Пшеница', '#926039', 400],
            'chickpeas' => ['Нут', '#B79B77', 500],
        ];

        // Зачёркнутые Китай, Камерун, Колумбия и Мексика исключены.
        $countries = [
            'AB' => ['Абхазия', ['malt']],
            'AZ' => ['Азербайджан', ['malt', 'hops']],
            'AM' => ['Армения', ['malt', 'hops']],
            'BY' => ['Беларусь', ['malt', 'hops', 'barley']],
            'VN' => ['Вьетнам', ['malt']],
            'GE' => ['Грузия', ['malt', 'hops']],
            'KZ' => ['Казахстан', ['malt', 'hops']],
            'KG' => ['Кыргызстан', ['malt', 'hops']],
            'MD' => ['Молдова', ['malt']],
            'MN' => ['Монголия', ['malt']],
            'AE' => ['ОАЭ', ['malt', 'chickpeas']],
            'RS' => ['Сербия', ['malt']],
            'TJ' => ['Таджикистан', ['malt']],
            'TM' => ['Туркменистан', ['malt', 'hops']],
            'TR' => ['Турция', ['malt', 'hops']],
            'UZ' => ['Узбекистан', ['malt', 'hops']],
            'SA' => ['Саудовская Аравия', ['barley']],
            'DZ' => ['Алжир', ['wheat']],
            'EG' => ['Египет', ['wheat']],
            'IL' => ['Израиль', ['chickpeas']],
            'IN' => ['Индия', ['chickpeas']],
            'MM' => ['Мьянма', ['chickpeas']],
            'PK' => ['Пакистан', ['chickpeas']],
            'TT' => ['Тринидад и Тобаго', ['chickpeas']],
        ];

        $log = [];
        foreach ([$productsIblockId, $countriesIblockId] as $iblockId) {
            if (!\CIBlock::GetByID($iblockId)->Fetch()) {
                throw new \RuntimeException('Не найден инфоблок ' . $iblockId);
            }
        }

        $getProperty = function ($iblockId, $code) {
            $result = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code]);
            $matches = [];
            while ($property = $result->Fetch()) {
                if ($property['CODE'] === $code) {
                    $matches[] = $property;
                }
            }
            if (count($matches) !== 1 || $matches[0]['ACTIVE'] !== 'Y') {
                throw new \RuntimeException('Нужно одно активное свойство ' . $code . ' в инфоблоке ' . $iblockId);
            }
            return $matches[0];
        };

        $color = $getProperty($productsIblockId, 'COLOR');
        if ($color['PROPERTY_TYPE'] !== 'S' || $color['MULTIPLE'] !== 'N') {
            throw new \RuntimeException('COLOR должно быть одиночным свойством типа Строка');
        }
        $links = $getProperty($countriesIblockId, 'PRODUCTS');
        if ($links['PROPERTY_TYPE'] !== 'E' || $links['MULTIPLE'] !== 'Y'
            || (int) $links['LINK_IBLOCK_ID'] !== $productsIblockId) {
            throw new \RuntimeException('PRODUCTS должно быть множественной привязкой к инфоблоку ' . $productsIblockId);
        }

        // До записи проверяем существующие коды и отсутствие дублей.
        $findExisting = function ($iblockId, $codes) {
            $existing = [];
            $result = \CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId], false, false, ['ID', 'CODE', 'ACTIVE']);
            while ($element = $result->Fetch()) {
                $code = $element['CODE'];
                if (!in_array($code, $codes, true)) {
                    continue;
                }
                if (isset($existing[$code])) {
                    throw new \RuntimeException('Дублируется CODE ' . $code . ' в инфоблоке ' . $iblockId);
                }
                if ($element['ACTIVE'] !== 'Y') {
                    throw new \RuntimeException('Элемент ' . $code . ' неактивен: проверьте его перед импортом');
                }
                $existing[$code] = (int) $element['ID'];
            }
            return $existing;
        };

        $productIds = $findExisting($productsIblockId, array_keys($products));
        $countryIds = $findExisting($countriesIblockId, array_keys($countries));
        $createdProducts = 0;
        $createdCountries = 0;
        $element = new \CIBlockElement();

        $DB->StartTransaction();
        $transactionStarted = true;

        foreach ($products as $code => $data) {
            if (isset($productIds[$code])) {
                $log[] = 'Сырьё уже существует: ' . $data[0] . ' (ID ' . $productIds[$code] . ')';
                continue;
            }
            $id = $element->Add([
                'IBLOCK_ID' => $productsIblockId,
                'ACTIVE' => 'Y',
                'NAME' => $data[0],
                'CODE' => $code,
                'SORT' => $data[2],
                'PROPERTY_VALUES' => [(int) $color['ID'] => $data[1]],
            ]);
            if (!$id) {
                throw new \RuntimeException('Не удалось создать сырьё ' . $code . ': ' . $element->LAST_ERROR);
            }
            $productIds[$code] = (int) $id;
            $createdProducts++;
            $log[] = 'Создано сырьё: ' . $data[0] . ' (ID ' . $id . ')';
        }

        $sort = 100;
        foreach ($countries as $code => $data) {
            $sortValue = $sort;
            $sort += 100;
            if (isset($countryIds[$code])) {
                $log[] = 'Страна уже существует, без изменений: ' . $data[0] . ' (ID ' . $countryIds[$code] . ')';
                continue;
            }
            $linkedIds = [];
            foreach ($data[1] as $productCode) {
                if (!isset($productIds[$productCode])) {
                    throw new \RuntimeException('Неизвестный код сырья: ' . $productCode);
                }
                $linkedIds[] = $productIds[$productCode];
            }
            $id = $element->Add([
                'IBLOCK_ID' => $countriesIblockId,
                'ACTIVE' => 'Y',
                'NAME' => $data[0],
                'CODE' => $code,
                'SORT' => $sortValue,
                'PROPERTY_VALUES' => [(int) $links['ID'] => $linkedIds],
            ]);
            if (!$id) {
                throw new \RuntimeException('Не удалось создать страну ' . $code . ': ' . $element->LAST_ERROR);
            }
            $createdCountries++;
            $log[] = 'Создана страна: ' . $data[0] . ' [' . $code . '] — ' . implode(', ', $data[1]);
        }

        $DB->Commit();
        $transactionStarted = false;
        $log[] = 'Готово. Создано видов сырья: ' . $createdProducts . '; стран: ' . $createdCountries . '.';
        echo '<pre>' . htmlspecialchars(implode("\n", $log), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
    } catch (\Throwable $error) {
        if ($transactionStarted) {
            $DB->Rollback();
        }
        echo '<pre>' . htmlspecialchars('Ошибка импорта: ' . $error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
    }
})();
